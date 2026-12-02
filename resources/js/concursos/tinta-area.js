// Camada de caneta por cima de uma área da tela de refazer questões (usada por questao-tinta.js):
// a própria questão e a página de "Meus comentários". Com a caneta ligada, caneta e mouse desenham;
// o dedo continua rolando e tocando. Com penSempre, a caneta desenha mesmo desligada (o mouse e o
// dedo ficam para o texto). Toque sem arrastar vale como clique. Os traços são salvos por questão,
// em unidades da largura da área (1000), no mesmo formato da tinta do livro (Documento::limparTinta).
import { segurarCaneta } from './segurar.js';
import { LARGURA, caminho, svgEl, tamanho } from './tinta.js';

const TINTAS_USADAS = ['preto', 'azul', 'vermelho', 'verde', 'marca'];
const MOVER = 5; // px: menos que isso é toque
const RAIO_BORRACHA = 14;
const CRU = { cru: true }; // sem pressão e sem suavização: o traço segue a caneta à risca (o livro não muda)

const ler = (k, padrao) => { try { return localStorage.getItem(k) ?? padrao; } catch (e) { return padrao; } };
const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* sem armazenamento */ } };

/**
 * cfg: area, extraEl, paleta, botao?, campo ('tinta'), campoUrl ('tinta_url'), chave (localStorage),
 * maxExtra, passo (espaço acrescentado), penSempre, ativo() (área visível), editando() (tinta oculta),
 * base() (px mínimos do espaço em branco), aoMudar(dados).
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
    let tinta = TINTAS_USADAS.includes(ler(`${chave}-tinta`)) ? ler(`${chave}-tinta`) : 'azul';
    let espessura = [1, 2, 3].includes(+ler(`${chave}-espessura`)) ? +ler(`${chave}-espessura`) : 2;
    let borracha = false;
    let q = null;             // questão atual (q[campo] = { tracos, extra })
    let historico = [];       // estados anteriores para desfazer
    let atual = null;         // gesto em andamento
    let timer = null, pendente = null;

    const svg = svgEl('svg', { class: 'q-tinta', 'aria-hidden': 'true' });
    const gTracos = svgEl('g');
    const vivo = svgEl('path');
    svg.append(gTracos, vivo);
    area.append(svg);

    // ---- paleta ----
    const botoesTinta = TINTAS_USADAS.map(k => {
        const b = paleta.querySelector(`[data-tinta="${k}"]`);
        b?.addEventListener('click', () => { tinta = k; borracha = false; guardar(`${chave}-tinta`, k); pintarBarra(); });
        return [k, b];
    });
    const botoesEsp = [1, 2, 3].map(w => {
        const b = paleta.querySelector(`[data-espessura="${w}"]`);
        b?.addEventListener('click', () => { espessura = w; borracha = false; guardar(`${chave}-espessura`, String(w)); pintarBarra(); });
        return [w, b];
    });
    const bBorracha = paleta.querySelector('[data-borracha]');
    const bDesfazer = paleta.querySelector('[data-desfazer]');
    bBorracha.addEventListener('click', () => { borracha = !borracha; pintarBarra(); });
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
        if (cfg.paletaSempre) paleta.classList.toggle('desligada', !ligado);
        else paleta.hidden = !ligado;
        botao?.setAttribute('aria-pressed', String(ligado));
        area.classList.toggle('caneta-ligada', ligado);
        botoesTinta.forEach(([k, b]) => b?.setAttribute('aria-pressed', String(!borracha && k === tinta)));
        botoesEsp.forEach(([w, b]) => b?.setAttribute('aria-pressed', String(!borracha && w === espessura)));
        bBorracha.setAttribute('aria-pressed', String(borracha));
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
        timer = setTimeout(salvar, 700);
    }
    // keepalive só ao sair da página: o navegador recusa keepalive com corpo acima de 64 KB, e uma
    // página cheia de traços com pressão passa disso fácil (era o "não consegui salvar").
    async function salvar(saindo = false) {
        clearTimeout(timer);
        const questao = pendente;
        pendente = null;
        if (!questao) return;
        const t = questao[campo] ?? { tracos: [], extra: 0 };
        const body = JSON.stringify({ tracos: t.tracos, extra: t.extra });
        try {
            const resp = await fetch(questao[campoUrl], {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                body,
                keepalive: saindo && body.length < 60000,
            });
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
        gTracos.replaceChildren(...dados().tracos.map((t, i) => svgEl('path', { d: caminho(t, true, CRU), class: `tinta ${t.c}`, 'data-i': i })));
    }
    function ajustar() {
        const k = escala();
        const px = Math.max(dados().extra / k, base());
        extraEl.style.height = `${px}px`;
        extraEl.classList.toggle('vazio', !px);
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${Math.max(1, area.clientHeight * k)}`);
    }
    new ResizeObserver(ajustar).observe(area);

    if (cfg.oculto) new MutationObserver(() => svg.classList.toggle('oculta', editando())).observe(cfg.oculto, { attributes: true, attributeFilter: ['hidden'] });

    const ponto = e => {
        const r = area.getBoundingClientRect();
        const k = escala();
        return [Math.round((e.clientX - r.left) * k * 10) / 10, Math.round((e.clientY - r.top) * k * 10) / 10];
    };
    const pronto = () => ativo() && q && !editando();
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
                // Sem pressão: largura constante, escolhida na paleta (w; sem w = média).
                const [x, y] = ponto(atual.primeiro);
                atual.traco = { c: tinta, p: [x, y, 0.5] };
                if (espessura !== 2) atual.traco.w = espessura;
                vivo.setAttribute('class', `tinta ${tinta}`);
            }
        }
        e.preventDefault();
        if (atual.apagando) { apagarEm(ponto(e)); return; }
        const juntos = e.getCoalescedEvents?.();
        for (const ev of juntos?.length ? juntos : [e]) {
            const [x, y] = ponto(ev);
            const p = atual.traco.p;
            if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
            p.push(x, y, 0.5);
        }
        vivo.setAttribute('d', caminho(atual.traco, false, CRU));
    });

    const fim = e => {
        if (!atual || e.pointerId !== atual.id) return;
        const a = atual;
        atual = null;
        vivo.removeAttribute('d');
        if (!a.moveu) return; // toque: segue como clique normal
        engolirClique();
        if (a.apagando) {
            if (a.apagando.size) mudar({ tracos: dados().tracos.filter((_, i) => !a.apagando.has(i)) });
            return;
        }
        if (a.traco.p.length < 6) return;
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
                if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= RAIO_BORRACHA + tamanho(t) / 2) {
                    atual.apagando.add(i);
                    gTracos.querySelector(`[data-i="${i}"]`)?.classList.add('apagando');
                    return;
                }
            }
        });
    }

    // A tela de refazer avisa quando troca de questão (script da página, que roda antes deste módulo).
    window.addEventListener('questao:mostrada', e => carregar(e.detail));
    if (window.questaoAtual) carregar(window.questaoAtual);
    pintarBarra();

    return { ajustar, desfazer, ligar, ligado: () => ligado, salvar: () => pendente && salvar() };
}
