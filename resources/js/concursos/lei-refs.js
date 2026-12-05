// Referências cruzadas interativas na lei seca:
// - envolve referências a artigos, parágrafos, incisos, alíneas e outras leis em <a class="ref-lei">
//   sem alterar um único caractere de textContent (mantendo grifos e notas-ponto 100% íntegros);
// - hover: popover imediato com o trecho exato referenciado;
// - clique: modal com o trecho exato, opção "Ver artigo completo", navegação aninhada e "Ir para o artigo".
import './lei-refs.css';
import {
    classificarTextoParagrafo,
    encontrarReferencias,
    localizarDispositivoIndices,
    rotuloAlvos,
} from './lei-refs-parser.js';

const refsPorLink = new WeakMap();
const cacheExterno = new Map(); // "lei#art" → Promise<dadosArtigo | null>

/** Extrai número do artigo a partir do id da section ("art-75" → "75", "art-3-a" → "3-A"). */
function numeroArtigoDaSecao(secao, prefixo = '') {
    const id = secao.id || '';
    const pref = prefixo + 'art-';
    if (!id.startsWith(pref)) return null;
    const raw = id.slice(pref.length);
    return raw.replace(/-([a-z])$/i, (_, l) => '-' + l.toUpperCase());
}

/** Limpa o HTML de um <p> da página (remove ícones de nota-ponto e desfaz links internos) para exibir no popover/modal. */
function htmlLimpoDoParagrafo(p) {
    const clone = p.cloneNode(true);
    clone.querySelectorAll('.nota-ponto').forEach(el => el.remove());
    clone.querySelectorAll('a.ref-lei').forEach(a => {
        const pai = a.parentNode;
        while (a.firstChild) pai.insertBefore(a.firstChild, a);
        a.remove();
    });
    return clone.innerHTML;
}

/**
 * Envolve os intervalos [{ inicio, fim, alvos }] em <a class="ref-lei"> dentro de `p`
 * sem mexer em textContent nem quebrar <mark class="grifo"> ou <button class="nota-ponto">.
 */
function envolverReferenciasNoParagrafo(p, refs, cfg) {
    if (!refs.length) return;

    // Coleta nós de texto fora de .nota-ponto e fora de links existentes
    const w = document.createTreeWalker(p, NodeFilter.SHOW_TEXT, {
        acceptNode(node) {
            if (node.parentElement?.closest('.nota-ponto, a')) return NodeFilter.FILTER_REJECT;
            return NodeFilter.FILTER_ACCEPT;
        },
    });
    const nos = [];
    for (let n = w.nextNode(); n; n = w.nextNode()) nos.push(n);

    // Mapeia cada nó de texto para seu intervalo [ini, fim) em UTF-16 dentro de p.textContent
    // (usamos a soma dos nós coletados; como .nota-ponto não tem texto, coincide com p.textContent).
    const mapa = [];
    let pos = 0;
    for (const no of nos) {
        const tam = no.data.length;
        mapa.push({ no, ini: pos, fim: pos + tam });
        pos += tam;
    }

    // Aplica de trás para frente para não invalidar offsets de nós anteriores
    for (let rIdx = refs.length - 1; rIdx >= 0; rIdx--) {
        const ref = refs[rIdx];
        const primeiro = ref.alvos[0];
        const href = primeiro.lei === cfg.chave
            ? `#${cfg.prefixo}art-${primeiro.art.toLowerCase()}`
            : cfg.urlLei.replace('__L__', primeiro.lei) + '#art-' + primeiro.art.toLowerCase();

        // Encontra todos os nós que intersectam [ref.inicio, ref.fim)
        for (let i = mapa.length - 1; i >= 0; i--) {
            const item = mapa[i];
            const de = Math.max(ref.inicio, item.ini);
            const ate = Math.min(ref.fim, item.fim);
            if (de >= ate) continue;

            let alvoNo = item.no;
            const offIni = de - item.ini;
            const offFim = ate - item.ini;
            if (offFim < alvoNo.data.length) alvoNo.splitText(offFim);
            if (offIni > 0) alvoNo = alvoNo.splitText(offIni);

            const a = document.createElement('a');
            a.className = 'ref-lei';
            a.href = href;
            a.setAttribute('aria-haspopup', 'dialog');
            refsPorLink.set(a, { alvos: ref.alvos, texto: ref.texto });

            alvoNo.parentNode.insertBefore(a, alvoNo);
            a.appendChild(alvoNo);
        }
    }
}

/** Verifica se os alvos locais (da mesma lei) existem de fato na página antes de virar link. */
function alvoLocalValido(alvo, cfg, cacheTextos) {
    if (alvo.lei !== cfg.chave) return true; // externo: resolve sob demanda via API
    const id = `${cfg.prefixo}art-${alvo.art.toLowerCase()}`;
    let textos = cacheTextos?.get(id);
    if (textos === undefined) {
        const sec = document.getElementById(id);
        textos = sec ? [...sec.querySelectorAll('.corpo > p')].map(p => p.textContent) : null;
        cacheTextos?.set(id, textos);
    }
    if (!textos || !textos.length) return false;
    const { indices } = localizarDispositivoIndices(textos, alvo);
    return indices.length > 0;
}

/** Processa todos os <p> de um container de artigo e cria os links de referência. */
function ligarReferenciasNoArtigo(corpo, ctxArt, cfg, validarLocais = true, cacheTextos = null) {
    const ps = [...corpo.querySelectorAll(':scope > p')];
    let parAtual = null;
    let incAtual = null;
    let alAtual = null;

    for (const p of ps) {
        const cls = classificarTextoParagrafo(p.textContent);
        if (cls.nivel === 1) {
            parAtual = cls.num;
            incAtual = null;
            alAtual = null;
        } else if (cls.nivel === 2) {
            incAtual = cls.num;
            alAtual = null;
        } else if (cls.nivel === 3) {
            alAtual = cls.num;
        }

        const encontradas = encontrarReferencias(p.textContent, {
            lei: ctxArt.lei,
            art: ctxArt.art,
            artAnterior: ctxArt.artAnterior ?? null,
            par: parAtual,
            inc: incAtual,
            al: alAtual,
        });

        const validas = validarLocais
            ? encontradas.filter(r => r.alvos.some(a => alvoLocalValido(a, cfg, cacheTextos)))
            : encontradas;

        if (validas.length) {
            envolverReferenciasNoParagrafo(p, validas, cfg);
        }
    }
}

/** Carrega dados de um artigo (local do DOM ou remoto via JSON da API). */
async function obterArtigo(lei, art, cfg) {
    if (lei === cfg.chave) {
        const sec = document.getElementById(`${cfg.prefixo}art-${art.toLowerCase()}`);
        if (!sec) return null;
        const ps = [...sec.querySelectorAll('.corpo > p')];
        return {
            lei,
            art,
            sigla: cfg.sigla,
            rotulo: sec.dataset.rotulo || `Art. ${art}`,
            url: `#${sec.id}`,
            local: true,
            ancoraId: sec.id,
            paragrafos: ps.map(p => ({ texto: p.textContent, html: htmlLimpoDoParagrafo(p) })),
        };
    }

    const key = `${lei}#${art.toUpperCase()}`;
    if (!cacheExterno.has(key)) {
        const url = cfg.urlArtigo.replace('__L__', lei).replace('__A__', art);
        cacheExterno.set(key, fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(async r => {
                if (!r.ok) return null;
                const j = await r.json();
                const tmp = document.createElement('div');
                tmp.innerHTML = j.html || '';
                const ps = [...tmp.querySelectorAll(':scope > p')];
                return {
                    lei,
                    art,
                    sigla: j.lei || lei.toUpperCase(),
                    rotulo: j.rotulo || `Art. ${art}`,
                    url: j.url || cfg.urlLei.replace('__L__', lei) + '#art-' + art.toLowerCase(),
                    local: false,
                    ancoraId: null,
                    paragrafos: ps.map(p => ({ texto: p.textContent, html: p.innerHTML })),
                };
            })
            .catch(() => null));
    }
    return cacheExterno.get(key);
}

/** Resolve um conjunto de alvos em blocos prontos para renderização no popover e no modal. */
async function resolverAlvos(alvos, cfg) {
    // Agrupa alvos por (lei, art) mantendo ordem
    const grupos = [];
    const mapa = new Map();
    for (const a of alvos) {
        const k = `${a.lei}#${a.art}`;
        if (!mapa.has(k)) {
            const g = { lei: a.lei, art: a.art, alvos: [] };
            mapa.set(k, g);
            grupos.push(g);
        }
        mapa.get(k).alvos.push(a);
    }

    const artigos = await Promise.all(grupos.map(g => obterArtigo(g.lei, g.art, cfg)));
    const blocos = [];

    for (let i = 0; i < grupos.length; i++) {
        const g = grupos[i];
        const dados = artigos[i];
        if (!dados) continue;

        const textos = dados.paragrafos.map(p => p.texto);
        const setAlvo = new Set();
        const setCtx = new Set();

        for (const a of g.alvos) {
            const { indices, contexto = [] } = localizarDispositivoIndices(textos, a);
            for (const idx of indices) setAlvo.add(idx);
            for (const idx of contexto) setCtx.add(idx);
        }

        // Se algum índice está tanto em contexto quanto em alvo, prevalece como alvo
        for (const idx of setAlvo) setCtx.delete(idx);

        const ehParcial = setAlvo.size > 0 && setAlvo.size < dados.paragrafos.length;
        const ordenados = [...new Set([...setCtx, ...setAlvo])].sort((a, b) => a - b);

        // Fallback: se não achou subdispositivo específico em norma externa, mostra o artigo todo
        const itens = ordenados.length
            ? ordenados.map(idx => ({ html: dados.paragrafos[idx].html, ctx: setCtx.has(idx) }))
            : dados.paragrafos.map(p => ({ html: p.html, ctx: false }));

        blocos.push({
            dados,
            ehParcial,
            itens,
            setAlvo,
        });
    }

    if (!blocos.length) return null;

    const primeiro = blocos[0].dados;
    const siglaTitulo = primeiro.local ? '' : primeiro.sigla;
    const titulo = rotuloAlvos(alvos, siglaTitulo);
    return { titulo, blocos, primeiro };
}

/** Preenche um container com os blocos resolvidos (modo 'trecho' ou 'completo'). */
function renderizarBlocos(container, res, modo, cfg) {
    container.innerHTML = '';
    const varios = res.blocos.length > 1;
    let primeiroDestaque = null;

    for (const bloco of res.blocos) {
        if (varios) {
            const sep = document.createElement('div');
            sep.className = 'ref-sep';
            sep.textContent = bloco.dados.local
                ? bloco.dados.rotulo
                : `${bloco.dados.sigla} · ${bloco.dados.rotulo}`;
            container.appendChild(sep);
        }

        const lista = modo === 'completo'
            ? bloco.dados.paragrafos.map((p, idx) => ({
                html: p.html,
                ctx: false,
                destaque: bloco.ehParcial && bloco.setAlvo.has(idx),
            }))
            : bloco.itens.map(it => ({ ...it, destaque: false }));

        for (const item of lista) {
            const p = document.createElement('p');
            p.innerHTML = item.html;
            if (item.ctx) p.className = 'ref-ctx';
            if (item.destaque) {
                p.classList.add('ref-destaque');
                if (!primeiroDestaque) primeiroDestaque = p;
            }
            container.appendChild(p);
        }
    }

    // No modal, torna referências dentro do texto exibido clicáveis também (se for um artigo único)
    if (res.blocos.length === 1 && cfg) {
        const d = res.blocos[0].dados;
        ligarReferenciasNoArtigo(container, { lei: d.lei, art: d.art }, cfg, false);
    }

    return primeiroDestaque;
}

/** Inicializa referências cruzadas (links, hover popover e modal) na página da lei. */
export function iniciarReferenciasLei(cfg) {
    const leiEl = cfg.leiEl;
    if (!leiEl) return;

    // 1) Marca as referências sob demanda (conforme o artigo se aproxima da tela) com cache local,
    // mantendo leis extensas como a Constituição Federal instantâneas na abertura.
    const cacheTextos = new Map();
    const metaSecao = new WeakMap();
    const secoes = [...leiEl.querySelectorAll('section.art')];
    let artAnterior = null;
    for (const sec of secoes) {
        const artNum = numeroArtigoDaSecao(sec, cfg.prefixo);
        if (!artNum) continue;
        metaSecao.set(sec, { art: artNum, artAnterior, ligado: false });
        artAnterior = artNum;
    }

    const ligarSecao = (sec) => {
        const info = metaSecao.get(sec);
        if (!info || info.ligado) return;
        info.ligado = true;
        const corpo = sec.querySelector('.corpo');
        if (!corpo) return;
        ligarReferenciasNoArtigo(corpo, { lei: cfg.chave, art: info.art, artAnterior: info.artAnterior }, cfg, true, cacheTextos);
    };

    if ('IntersectionObserver' in window) {
        const obs = new IntersectionObserver((entradas) => {
            for (const ent of entradas) {
                if (!ent.isIntersecting) continue;
                ligarSecao(ent.target);
                obs.unobserve(ent.target);
            }
        }, { rootMargin: '600px 0px' });
        for (const sec of secoes) {
            if (metaSecao.has(sec)) obs.observe(sec);
        }
    } else {
        for (const sec of secoes) ligarSecao(sec);
    }

    // 2) Popover de hover (desktop / ponteiro fino)
    const pop = document.createElement('div');
    pop.className = 'ref-pop';
    pop.setAttribute('role', 'tooltip');
    pop.hidden = true;
    pop.innerHTML = '<div class="ref-pop-cab"><strong></strong><span>Clique para abrir</span></div><div class="ref-pop-corpo"></div>';
    document.body.appendChild(pop);

    const popTitulo = pop.querySelector('.ref-pop-cab strong');
    const popCorpo = pop.querySelector('.ref-pop-corpo');

    let timerAbrir = null;
    let timerFechar = null;
    let linkAtivo = null;
    let tokenHover = 0;

    const esconderPopover = () => {
        clearTimeout(timerAbrir);
        clearTimeout(timerFechar);
        pop.hidden = true;
        linkAtivo = null;
    };

    const posicionarPopover = (link) => {
        const r = link.getBoundingClientRect();
        const margem = 12;
        const larg = pop.offsetWidth;
        const alt = pop.offsetHeight;

        let left = r.left + r.width / 2 - larg / 2;
        left = Math.max(margem, Math.min(left, window.innerWidth - larg - margem));

        const espacoAbaixo = window.innerHeight - r.bottom - margem;
        const espacoAcima = r.top - margem;
        let top;
        if (espacoAbaixo >= alt || espacoAbaixo >= espacoAcima) {
            top = Math.min(r.bottom + 8, window.innerHeight - alt - margem);
        } else {
            top = Math.max(margem, r.top - alt - 8);
        }

        pop.style.left = `${Math.round(left)}px`;
        pop.style.top = `${Math.round(top)}px`;
    };

    const mostrarPopover = async (link) => {
        const info = refsPorLink.get(link);
        if (!info) return;
        const meuToken = ++tokenHover;
        linkAtivo = link;

        const ehExterno = info.alvos.some(a => a.lei !== cfg.chave);
        if (ehExterno) {
            popTitulo.textContent = rotuloAlvos(info.alvos);
            popCorpo.innerHTML = '<p class="ref-pop-erro">Carregando dispositivo…</p>';
            pop.hidden = false;
            posicionarPopover(link);
        }

        const res = await resolverAlvos(info.alvos, cfg);
        if (meuToken !== tokenHover || linkAtivo !== link) return;

        if (!res) {
            popTitulo.textContent = info.texto;
            popCorpo.innerHTML = '<p class="ref-pop-erro">Dispositivo não encontrado no acervo local.</p>';
        } else {
            popTitulo.textContent = res.titulo;
            renderizarBlocos(popCorpo, res, 'trecho', null);
        }
        pop.hidden = false;
        posicionarPopover(link);
    };

    const toque = matchMedia('(pointer: coarse)').matches;
    if (!toque) {
        leiEl.addEventListener('mouseover', ev => {
            const a = ev.target.closest('a.ref-lei');
            if (!a || !refsPorLink.has(a)) return;
            clearTimeout(timerFechar);
            if (linkAtivo === a && !pop.hidden) return;
            clearTimeout(timerAbrir);
            timerAbrir = setTimeout(() => mostrarPopover(a), 150);
        });

        leiEl.addEventListener('mouseout', ev => {
            const a = ev.target.closest('a.ref-lei');
            if (!a) return;
            clearTimeout(timerAbrir);
            timerFechar = setTimeout(esconderPopover, 180);
        });

        pop.addEventListener('mouseenter', () => clearTimeout(timerFechar));
        pop.addEventListener('mouseleave', () => {
            timerFechar = setTimeout(esconderPopover, 160);
        });

        window.addEventListener('scroll', () => {
            if (!pop.hidden) esconderPopover();
        }, { passive: true });
    }

    // 3) Modal de clique (<dialog>)
    const dlg = document.createElement('dialog');
    dlg.className = 'ref-modal';
    dlg.setAttribute('aria-label', 'Referência legislativa');
    dlg.innerHTML = `
        <div class="ref-modal-cab">
            <button type="button" class="ref-modal-btn-ico js-voltar" hidden>← Voltar</button>
            <h2 class="js-titulo"></h2>
            <button type="button" class="ref-modal-btn-ico js-fechar" aria-label="Fechar">✕</button>
        </div>
        <div class="ref-modal-corpo"></div>
        <div class="ref-modal-rodape">
            <button type="button" class="btn js-alternar" hidden>Ver artigo completo</button>
            <a class="btn main js-ir" href="#">Ir para o artigo →</a>
        </div>
    `;
    document.body.appendChild(dlg);

    const mTitulo = dlg.querySelector('.js-titulo');
    const mCorpo = dlg.querySelector('.ref-modal-corpo');
    const mVoltar = dlg.querySelector('.js-voltar');
    const mAlternar = dlg.querySelector('.js-alternar');
    const mIr = dlg.querySelector('.js-ir');

    let pilha = []; // [{ info, modo }]
    let estadoAtual = null; // { res, modo }

    const pintarModal = async (entrada) => {
        mVoltar.hidden = pilha.length <= 1;
        mAlternar.hidden = true;
        mTitulo.textContent = rotuloAlvos(entrada.info.alvos);
        mCorpo.innerHTML = '<p class="ref-modal-erro">Carregando…</p>';

        const res = await resolverAlvos(entrada.info.alvos, cfg);
        if (!res) {
            mCorpo.innerHTML = '<p class="ref-modal-erro">Não encontrei esse dispositivo no acervo local.</p>';
            mIr.hidden = true;
            return;
        }

        estadoAtual = { res, modo: entrada.modo };
        mTitulo.textContent = res.titulo;

        const podeExpandir = res.blocos.length === 1 && res.blocos[0].ehParcial;
        mAlternar.hidden = !podeExpandir;
        mAlternar.textContent = entrada.modo === 'completo' ? 'Ver só o trecho citado' : 'Ver artigo completo';

        const destaque = renderizarBlocos(mCorpo, res, entrada.modo, cfg);
        if (entrada.modo === 'completo' && destaque) {
            requestAnimationFrame(() => destaque.scrollIntoView({ block: 'center', behavior: 'smooth' }));
        } else {
            mCorpo.scrollTop = 0;
        }

        mIr.hidden = false;
        mIr.href = res.primeiro.url;
        if (res.primeiro.local) {
            mIr.removeAttribute('target');
            mIr.removeAttribute('rel');
            mIr.textContent = `Ir para ${res.primeiro.rotulo} →`;
        } else {
            mIr.target = '_blank';
            mIr.rel = 'noopener';
            mIr.textContent = `Abrir ${res.primeiro.sigla} ↗`;
        }
    };

    const abrirModal = (info, empilhar = false) => {
        esconderPopover();
        if (!empilhar) pilha = [];
        const entrada = { info, modo: 'trecho' };
        pilha.push(entrada);
        if (!dlg.open) dlg.showModal();
        pintarModal(entrada);
    };

    dlg.querySelector('.js-fechar').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', ev => { if (ev.target === dlg) dlg.close(); });
    dlg.addEventListener('close', () => { pilha = []; estadoAtual = null; });

    mVoltar.addEventListener('click', () => {
        if (pilha.length <= 1) return;
        pilha.pop();
        pintarModal(pilha[pilha.length - 1]);
    });

    mAlternar.addEventListener('click', () => {
        if (!estadoAtual || !pilha.length) return;
        const atual = pilha[pilha.length - 1];
        atual.modo = atual.modo === 'completo' ? 'trecho' : 'completo';
        pintarModal(atual);
    });

    mIr.addEventListener('click', ev => {
        if (!estadoAtual?.res?.primeiro?.local) return;
        ev.preventDefault();
        const ancoraId = estadoAtual.res.primeiro.ancoraId;
        dlg.close();
        const alvoSec = document.getElementById(ancoraId);
        if (alvoSec) {
            window.__leiRegistrarSalto?.();
            alvoSec.scrollIntoView({ block: 'start', behavior: 'smooth' });
            alvoSec.classList.remove('ref-pulso');
            void alvoSec.offsetWidth;
            alvoSec.classList.add('ref-pulso');
        }
    });

    // Cliques em referências na página da lei
    leiEl.addEventListener('click', ev => {
        const a = ev.target.closest('a.ref-lei');
        if (!a || !refsPorLink.has(a)) return;
        if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return;
        if (!getSelection().isCollapsed) return; // usuário selecionou texto para grifar
        ev.preventDefault();
        ev.stopPropagation();
        abrirModal(refsPorLink.get(a), false);
    });

    // Cliques em referências aninhadas dentro do modal
    mCorpo.addEventListener('click', ev => {
        const a = ev.target.closest('a.ref-lei');
        if (!a || !refsPorLink.has(a)) return;
        if (ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return;
        ev.preventDefault();
        abrirModal(refsPorLink.get(a), true);
    });

    document.addEventListener('keydown', ev => {
        if (ev.key === 'Escape' && !pop.hidden) esconderPopover();
    });
}
