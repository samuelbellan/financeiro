// Camada de caneta por cima de uma área da tela de refazer questões (usada por questao-tinta.js):
// a própria questão e a página de "Meus comentários". Com a caneta ligada, caneta e mouse desenham;
// o dedo continua rolando e tocando. Com penSempre, a caneta desenha mesmo desligada (o mouse e o
// dedo ficam para o texto). Toque sem arrastar vale como clique. Os traços são salvos por questão,
// em unidades da largura da área (1000), no mesmo formato da tinta do livro (Documento::limparTinta).
import { segurarCaneta } from './segurar.js';
import { LARGURA, caminho, svgEl, tamanho } from './tinta.js';
import { montarEstojo, pintarPath, raioBorracha, seguirReta, tracoDa } from './pena.js';

const MOVER = 5; // px: menos que isso é toque
const CRU = { cru: true }; // sem pressão e sem suavização: o traço segue a caneta à risca (o livro não muda)

const ler = (k, padrao) => { try { return localStorage.getItem(k) ?? padrao; } catch (e) { return padrao; } };
const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* sem armazenamento */ } };

/**
 * cfg: area, extraEl, paleta, botao?, campo ('tinta'), campoUrl ('tinta_url'), chave (localStorage),
 * maxExtra, passo (espaço acrescentado), penSempre, ativo() (área visível), editando() (tinta oculta),
 * base() (px mínimos do espaço em branco), aoMudar(dados), largura (px: diagrama a área sempre nesta
 * largura e amplia/reduz com zoom para caber; assim as linhas quebram nas mesmas palavras em qualquer
 * aparelho e a tinta feita no tablet cai no mesmo lugar no PC), zoomMax.
 */
export function montarTinta(cfg) {
    const { area, extraEl, paleta, botao, campo, campoUrl, chave } = cfg;
    const maxExtra = cfg.maxExtra ?? 4000;
    const passo = cfg.passo ?? 300;
    const ativo = cfg.ativo ?? (() => true);
    const editando = cfg.editando ?? (() => false);
    const base = cfg.base ?? (() => 0);
    const token = document.querySelector('input[name=_token]')?.value;

    let ligado = ler(chave, '0') === '1';
    // Ferramenta desta área (caneta, marca-texto ou borracha); espessura e cor vêm do estojo comum (pena.js).
    let ferramenta = ['caneta', 'marca'].includes(ler(`${chave}-pena`)) ? ler(`${chave}-pena`) : 'caneta';
    let borracha = false;
    let zoom = 1;             // da página de largura fixa
    let fluido = false;       // tela estreita: texto flui, sem tinta
    let q = null;             // questão atual (q[campo] = { tracos, extra })
    let historico = [];       // estados anteriores para desfazer
    let atual = null;         // gesto em andamento
    let timer = null, pendente = null, desdePrimeiro = 0, salvando = null;

    const svg = svgEl('svg', { class: 'q-tinta', 'aria-hidden': 'true' });
    const gTracos = svgEl('g');
    const vivo = svgEl('path');
    svg.append(gTracos, vivo);
    area.append(svg);

    // ---- paleta ----
    const estojo = montarEstojo({
        usar: f => {
            if (f === 'borracha') borracha = true;
            else { ferramenta = f; borracha = false; guardar(`${chave}-pena`, f); }
            if (!ligado && !cfg.penSempre) ligar(true);
            pintarBarra();
        },
        ativa: () => borracha ? 'borracha' : ferramenta,
        larguraPx: () => area.clientWidth,
    });
    paleta.querySelector('[data-estojo]').replaceWith(...estojo.botoes, estojo.borracha);
    const bDesfazer = paleta.querySelector('[data-desfazer]');
    bDesfazer.addEventListener('click', desfazer);
    paleta.querySelector('[data-espaco]').addEventListener('click', () => mudar({ extra: maisEspaco() }));
    paleta.querySelector('[data-menos-espaco]')?.addEventListener('click', () => {
        const extra = menosEspaco();
        if (extra !== dados().extra) mudar({ extra });
    });
    paleta.querySelector('[data-limpar]').addEventListener('click', () => {
        if ((dados().tracos.length || dados().extra) && confirm('Apagar todos os rabiscos desta questão?')) mudar({ tracos: [], extra: 0 });
    });
    botao?.addEventListener('click', () => ligar(!ligado));

    function ligar(v) { ligado = v; guardar(chave, ligado ? '1' : '0'); pintarBarra(); }
    function desfazer() { if (historico.length) definir(historico.pop(), false); }

    function pintarBarra() {
        if (cfg.paletaSempre) { paleta.classList.toggle('desligada', !ligado); paleta.hidden = fluido; }
        else paleta.hidden = !ligado || fluido;
        botao?.setAttribute('aria-pressed', String(ligado));
        area.classList.toggle('caneta-ligada', ligado);
        if (!ligado && !cfg.paletaSempre) estojo.fechar();
        estojo.pintar();
        bDesfazer.disabled = !historico.length;
    }

    // ---- estado ----
    const dados = () => ({ tracos: q?.[campo]?.tracos ?? [], extra: q?.[campo]?.extra ?? 0 });
    function mudar(parcial) { definir({ ...dados(), ...parcial }, true); }
    function definir(novo, guardarHistorico) {
        if (!q) return;
        if (guardarHistorico) { historico.push(dados()); if (historico.length > 60) historico.shift(); }
        q[campo] = novo;
        desenhar();
        pintarBarra();
        cfg.aoMudar?.(novo);
        agendar(q);
    }
    function agendar(questao) {
        pendente = questao;
        clearTimeout(timer);
        // Salva logo depois de levantar a caneta (o outro aparelho vê em ~1 s), e mesmo escrevendo
        // sem parar não passa de 1,5 s sem salvar.
        if (!desdePrimeiro) desdePrimeiro = Date.now();
        timer = setTimeout(salvar, Math.max(0, Math.min(300, desdePrimeiro + 1500 - Date.now())));
    }
    // keepalive só ao sair da página: o navegador recusa keepalive com corpo acima de 64 KB, e uma
    // página cheia de traços com pressão passa disso fácil (era o "não consegui salvar").
    async function salvar(saindo = false) {
        clearTimeout(timer);
        // Um salvamento por vez: com saves frequentes, um PUT mais novo não pode chegar antes do antigo.
        if (salvando && !saindo) { await salvando.catch(() => {}); if (!pendente) return; }
        desdePrimeiro = 0;
        const questao = pendente;
        pendente = null;
        if (!questao) return;
        const t = questao[campo] ?? { tracos: [], extra: 0 };
        const body = JSON.stringify({ tracos: t.tracos, extra: t.extra });
        try {
            salvando = fetch(questao[campoUrl], {
                method: 'PUT',
                // O aparelho que salvou: o outro (PC ou tablet acompanhando) redesenha (AcompanharController).
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Aparelho': ler('aparelho-id', '') },
                body,
                keepalive: saindo && body.length < 60000,
            });
            const resp = await salvando;
            if (!resp.ok) throw new Error(`HTTP ${resp.status}`);
        } catch (err) {
            if (saindo) return;
            if (!pendente) pendente = questao; // tenta de novo no próximo traço
            alert(`Não consegui salvar os rabiscos da questão (${err.message}).`);
        }
    }
    window.addEventListener('pagehide', () => { if (pendente) salvar(true); });

    function carregar(nova) {
        if (pendente && pendente !== nova) salvar();
        q = nova;
        historico = [];
        atual = null;
        vivo.removeAttribute('d');
        desenhar();
        pintarBarra();
    }

    // ---- desenho ----
    const escala = () => LARGURA / (area.clientWidth || LARGURA); // unidades por px
    // Espaço em branco atual em unidades (o salvo, ou o mínimo da área se for maior), mais um passo.
    const maisEspaco = () => Math.min(maxExtra, Math.round(Math.max(dados().extra, extraEl.offsetHeight * escala())) + passo);
    // Um passo a menos de espaço em branco, sem cortar rabisco que esteja nele (até zerar).
    function menosEspaco() {
        const k = escala();
        const conteudo = (area.clientHeight - extraEl.offsetHeight) * k; // altura da questão sem o espaço
        const fundo = dados().tracos.reduce((m, t) => { for (let i = 1; i < t.p.length; i += 3) m = Math.max(m, t.p[i]); return m; }, 0);
        const minimo = Math.max(0, Math.ceil(fundo - conteudo + 20));
        return Math.max(minimo, Math.min(dados().extra, Math.round(dados().extra - passo)));
    }
    function desenhar() {
        ajustar();
        gTracos.replaceChildren(...dados().tracos.map((t, i) => {
            const path = svgEl('path', { d: caminho(t, true, CRU), 'data-i': i });
            pintarPath(path, t);
            return path;
        }));
    }
    function ajustar() {
        const k = escala();
        const px = Math.max(dados().extra / k, base() / zoom); // base() vem em px da tela fora da área
        extraEl.style.height = `${px}px`;
        extraEl.classList.toggle('vazio', !px);
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${Math.max(1, area.clientHeight * k)}`);
    }
    new ResizeObserver(ajustar).observe(area);

    // ---- página de largura fixa (cfg.largura) ----
    // Em tela estreita (celular) a página fixa ficaria reduzida a letra miúda: aí o texto volta a fluir
    // na largura da tela e a tinta some (cairia fora das palavras); a caneta fica desligada ali.
    if (cfg.largura) {
        const pai = area.parentElement;
        const minimo = cfg.fluidoAbaixo ?? 560; // px livres abaixo dos quais o texto flui
        const encaixar = () => {
            const cs = getComputedStyle(pai);
            const livre = pai.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
            if (livre <= 0) return; // escondida (diálogo fechado)
            // No celular (marcado no layout pela tela física) a caneta nunca aparece, mesmo com a
            // página diagramada larga ("versão para computador", app instalado).
            const flui = livre < minimo || document.documentElement.classList.contains('celular');
            if (flui !== fluido || !area.classList.contains(flui ? 'tinta-fluida' : 'pagina-fixa')) {
                fluido = flui;
                area.classList.toggle('pagina-fixa', !fluido);
                area.classList.toggle('tinta-fluida', fluido);
                area.style.width = fluido ? '' : `${cfg.largura}px`;
                if (fluido) { zoom = 1; area.style.zoom = ''; if (botao) botao.hidden = true; pintarBarra(); ajustar(); return; }
                if (botao) botao.hidden = false;
                pintarBarra();
            }
            if (fluido) return;
            const z = Math.round(Math.max(0.3, Math.min(cfg.zoomMax ?? 4, livre / cfg.largura)) * 1000) / 1000;
            if (z === zoom && area.style.zoom) return;
            zoom = z;
            area.style.zoom = String(zoom);
            ajustar();
        };
        new ResizeObserver(encaixar).observe(pai);
        encaixar();
    }

    if (cfg.oculto) new MutationObserver(() => svg.classList.toggle('oculta', editando())).observe(cfg.oculto, { attributes: true, attributeFilter: ['hidden'] });

    const ponto = e => {
        const r = area.getBoundingClientRect();
        const k = LARGURA / (r.width || LARGURA); // unidades por px da tela (com o zoom da página fixa)
        return [Math.round((e.clientX - r.left) * k * 10) / 10, Math.round((e.clientY - r.top) * k * 10) / 10];
    };
    const pronto = () => ativo() && q && !editando() && !fluido;
    const podeDesenhar = e => pronto() && (
        (ligado && (e.pointerType === 'pen' || (e.pointerType === 'mouse' && e.button === 0)))
        || (cfg.penSempre && e.pointerType === 'pen'));
    const comCaneta = () => ligado || cfg.penSempre;

    segurarCaneta(e => ativo() && comCaneta() && area.contains(e.target));

    area.addEventListener('pointerdown', e => {
        if (!podeDesenhar(e) && !(pronto() && comCaneta() && e.pointerType === 'pen' && e.buttons & 34)) return;
        // Botão lateral (2) ou ponta de borracha (32) apagam, como no livro.
        atual = { id: e.pointerId, x0: e.clientX, y0: e.clientY, moveu: false, apagar: borracha || !!(e.buttons & 34), primeiro: e };
        e.preventDefault(); // sem seleção de texto ao arrastar (o clique de um toque continua)
    }, true);

    area.addEventListener('pointermove', e => {
        if (!atual || e.pointerId !== atual.id) return;
        if (!atual.moveu) {
            if (Math.hypot(e.clientX - atual.x0, e.clientY - atual.y0) < MOVER) return;
            atual.moveu = true;
            try { area.setPointerCapture(e.pointerId); } catch (err) { /* ponteiro já solto */ }
            window.getSelection()?.removeAllRanges();
            if (atual.apagar) { atual.apagando = new Set(); apagarEm(ponto(atual.primeiro)); }
            else {
                // Sem pressão: largura constante, a da pena do estojo (e, k).
                const [x, y] = ponto(atual.primeiro);
                const traco = { ...tracoDa(ferramenta), p: [x, y, 0.5] };
                atual.traco = traco;
                atual.reta = seguirReta(traco, () => vivo.setAttribute('d', caminho(traco, false, CRU)));
                pintarPath(vivo, traco);
            }
        }
        e.preventDefault();
        if (atual.apagando) { apagarEm(ponto(e)); return; }
        const juntos = e.getCoalescedEvents?.();
        for (const ev of juntos?.length ? juntos : [e]) {
            const [x, y] = ponto(ev);
            const p = atual.traco.p;
            if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
            if (!atual.reta.reta) p.push(x, y, 0.5);
            atual.reta.mover(x, y);
        }
        vivo.setAttribute('d', caminho(atual.traco, false, CRU));
    });

    const fim = e => {
        if (!atual || e.pointerId !== atual.id) return;
        const a = atual;
        atual = null;
        vivo.removeAttribute('d');
        a.reta?.fim();
        if (!a.moveu) {
            // Toque da caneta fora de botão/alternativa é um ponto (como o pingo do i); no resto,
            // e com mouse ou borracha, segue como clique normal.
            // Com a caneta ligada, a caneta escreve também por cima das alternativas (o dedo e o mouse
            // continuam escolhendo); o "cancelar" que o Android às vezes manda num toque rápido também vale.
            const interativo = a.primeiro.target.closest?.('a, button, input, select, textarea, label, summary, [role="button"]');
            const daQuestao = ligado && interativo?.matches('.opt');
            if (a.apagar || a.primeiro.pointerType !== 'pen' || (interativo && !daQuestao) || !podeDesenhar(a.primeiro)) return;
            const [x, y] = ponto(a.primeiro);
            a.traco = { ...tracoDa(ferramenta), p: [x, y, 0.5, x + 0.5, y + 0.5, 0.5] };
        }
        engolirClique();
        if (a.apagando) {
            if (a.apagando.size) mudar({ tracos: dados().tracos.filter((_, i) => !a.apagando.has(i)) });
            return;
        }
        // Mexeu um tiquinho (passou do limite de toque, mas sem segundo ponto): vira ponto, não some.
        if (a.traco.p.length < 6) { const [x, y] = a.traco.p; a.traco.p.push(x + 0.5, y + 0.5, 0.5); }
        // Escreveu perto do fim da área: abre mais espaço embaixo para continuar.
        const fundo = Math.max(...a.traco.p.filter((_, i) => i % 3 === 1));
        const altura = area.clientHeight * escala();
        const extra = fundo > altura - 30 ? maisEspaco() : dados().extra;
        mudar({ tracos: [...dados().tracos, a.traco], extra });
    };
    area.addEventListener('pointerup', fim);
    area.addEventListener('pointercancel', fim);

    // O clique que o navegador dispara ao fim de um traço não pode escolher a alternativa.
    function engolirClique() {
        const parar = ev => { ev.stopPropagation(); ev.preventDefault(); };
        document.addEventListener('click', parar, { capture: true, once: true });
        setTimeout(() => document.removeEventListener('click', parar, { capture: true }), 350);
    }

    function apagarEm([x, y]) {
        dados().tracos.forEach((t, i) => {
            if (atual.apagando.has(i)) return;
            for (let j = 0; j < t.p.length; j += 3) {
                if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= raioBorracha() + tamanho(t) / 2) {
                    atual.apagando.add(i);
                    gTracos.querySelector(`[data-i="${i}"]`)?.classList.add('apagando');
                    return;
                }
            }
        });
    }

    // Tinta salva em outro aparelho com a mesma rodada aberta (a página busca e avisa): redesenha, a não
    // ser no meio de um traço ou com traço daqui ainda sem salvar (esse vence; o outro recebe depois).
    window.addEventListener('tinta:externa', e => {
        const { q: alvo, campo: c, dados: novo } = e.detail;
        if (c !== campo) return;
        if (alvo !== q || atual || pendente === q) { if (alvo !== q) alvo[campo] = novo; return; }
        q[campo] = novo;
        historico = [];
        desenhar();
        pintarBarra();
        cfg.aoMudar?.(novo);
    });

    // A tela de refazer avisa quando troca de questão (script da página, que roda antes deste módulo).
    window.addEventListener('questao:mostrada', e => carregar(e.detail));
    if (window.questaoAtual) carregar(window.questaoAtual);
    pintarBarra();

    return { ajustar, desfazer, ligar, ligado: () => ligado, salvar: () => pendente && salvar() };
}
