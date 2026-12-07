// Caneta na tela de refazer questões (a camada em si fica em tinta-area.js):
// 1) por cima do enunciado e das alternativas (contas, setas, observações), com espaço em branco
//    que dá para acrescentar embaixo;
// 2) na página inteira de "Meus comentários", onde a caneta escreve sempre (o mouse e o dedo ficam
//    para digitar), a não ser com a caneta ligada, quando o mouse também desenha.
import { montarTinta } from './tinta-area.js';
import { LARGURA, caminho, svgEl } from './tinta.js';
import { pintarPath } from './pena.js';

const area = document.querySelector('[data-q-area]');
if (area) {
    const qed = document.querySelector('[data-qed]');
    const seletor = document.querySelector('[data-tinta-antes]');
    const anteriores = seletor ? mostrarAnteriores(area, area.querySelector('[data-q-extra]'), seletor, qed) : null;
    const tinta = montarTinta({
        area,
        extraEl: area.querySelector('[data-q-extra]'),
        paleta: document.querySelector('[data-caneta-paleta]'),
        botao: document.querySelector('[data-caneta]'),
        campo: 'tinta', campoUrl: 'tinta_url', chave: 'refazer-caneta',
        largura: 860, // mesma diagramação no PC e no tablet (a tinta cai nas mesmas palavras)
        editando: () => qed ? !qed.hidden : false,
        oculto: qed,
        aoMudar: d => window.dispatchEvent(new CustomEvent('q-tinta:mudou', { detail: d })), // selo do botão
    });
    const bGuardar = document.querySelector('[data-tinta-guardar]');
    if (bGuardar) guardarRabiscos(bGuardar, tinta, anteriores);
}

// "Guardar rabiscos": os de agora saem da questão (folha limpa para a próxima vez que fizer) e vão
// para o seletor de outras vezes, para ver depois como a questão foi feita.
function guardarRabiscos(botao, tinta, anteriores) {
    const token = document.querySelector('input[name=_token]')?.value;
    const aparelho = () => { try { return localStorage.getItem('aparelho-id') ?? ''; } catch (e) { return ''; } };
    const pintar = t => { botao.hidden = !t?.tracos?.length && !t?.extra; };
    window.addEventListener('q-tinta:mudou', e => pintar(e.detail));
    window.addEventListener('questao:mostrada', e => pintar(e.detail?.tinta));
    if (window.questaoAtual) pintar(window.questaoAtual.tinta);

    botao.addEventListener('click', async () => {
        const q = window.questaoAtual;
        if (!q?.tinta_guardar_url) return;
        botao.disabled = true;
        try {
            await tinta.salvar(); // o último traço vai junto
            const r = await fetch(q.tinta_guardar_url, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Aparelho': aparelho() },
            });
            if (!r.ok) throw new Error(`HTTP ${r.status}`);
            const d = await r.json();
            q.tintas_antes = d.tintas_antes;
            if (window.questaoAtual !== q) return;
            window.dispatchEvent(new CustomEvent('tinta:externa', { detail: { q, campo: 'tinta', dados: { tracos: [], extra: 0 } } }));
            anteriores?.(q);
        } catch (err) {
            alert(`Não consegui guardar os rabiscos (${err.message}).`);
        } finally {
            botao.disabled = false;
        }
    });
}

const pagina = document.querySelector('[data-meu-pagina]');
if (pagina) {
    const folha = pagina.querySelector('[data-meu-folha]');
    const corpo = pagina.querySelector('[data-meu-corpo]');
    const rolo = pagina.querySelector('[data-meu-rolo]');
    const tinta = montarTinta({
        area: folha,
        extraEl: pagina.querySelector('[data-meu-extra]'),
        paleta: pagina.querySelector('[data-meu-paleta]'),
        botao: pagina.querySelector('[data-meu-caneta]'),
        campo: 'meu_tinta', campoUrl: 'meu_tinta_url', chave: 'refazer-meu-caneta',
        maxExtra: 20000, passo: 600, penSempre: true, paletaSempre: true,
        largura: 920, zoomMax: 1.2,
        ativo: () => pagina.open,
        // A folha ocupa pelo menos a tela toda: o resto abaixo do texto é papel em branco.
        base: () => {
            const pad = (el, a, b) => { const c = getComputedStyle(el); return parseFloat(c[a]) + parseFloat(c[b]); };
            const livre = rolo.clientHeight - pad(rolo, 'paddingTop', 'paddingBottom') - pad(folha, 'paddingTop', 'paddingBottom');
            return Math.max(0, livre - corpo.offsetHeight);
        },
        aoMudar: d => window.dispatchEvent(new CustomEvent('meu-tinta:mudou', { detail: d })),
    });
    pagina.addEventListener('meu:aberta', () => tinta.ajustar());
    // Ctrl+Z desfaz o último traço quando o foco não está no texto (no texto, desfaz a digitação).
    pagina.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z' && !e.shiftKey && !corpo.contains(document.activeElement)) {
            e.preventDefault(); tinta.desfazer();
        }
    });
    pagina.addEventListener('close', () => tinta.salvar());
}

// Cada vez que a questão é feita (rodada, ou dia fora de rodada) tem os seus rabiscos: começa com a
// folha limpa e o seletor põe por cima, apagados e sem dar para mexer, os de outra vez.
function mostrarAnteriores(area, extraEl, seletor, qed) {
    const svg = svgEl('svg', { class: 'q-tinta antes', 'aria-hidden': 'true' });
    area.prepend(svg); // antes da camada de agora: os rabiscos novos ficam por cima
    let antes = [];

    function desenhar() {
        const t = antes[seletor.value]?.tinta;
        const k = LARGURA / (area.clientWidth || LARGURA);
        // Garante o espaço em branco que a outra vez tinha, para as contas lá de baixo aparecerem.
        extraEl.style.minHeight = t?.extra ? `${t.extra / k}px` : '';
        extraEl.classList.toggle('com-antes', !!t?.extra);
        svg.setAttribute('viewBox', `0 0 ${LARGURA} ${Math.max(1, area.clientHeight * k)}`);
        svg.replaceChildren(...(t?.tracos ?? []).map(tr => { const p = svgEl('path', { d: caminho(tr, true, { cru: true }) }); pintarPath(p, tr); return p; }));
        svg.classList.toggle('oculta', !t || (qed && !qed.hidden));
    }

    function carregar(q) {
        antes = (q.tintas_antes ?? []).filter(t => t.tinta?.tracos?.length);
        const vazio = new Option(antes.length === 1 ? '👁 Ver rabiscos de outra vez…' : `👁 Ver rabiscos de outras vezes (${antes.length})…`, '');
        seletor.replaceChildren(vazio, ...antes.map((t, i) => new Option(t.rotulo, String(i))));
        seletor.value = '';
        seletor.hidden = !antes.length;
        desenhar();
    }

    seletor.addEventListener('change', desenhar);
    new ResizeObserver(() => { if (seletor.value !== '') desenhar(); }).observe(area);
    if (qed) new MutationObserver(desenhar).observe(qed, { attributes: true, attributeFilter: ['hidden'] });
    window.addEventListener('questao:mostrada', e => carregar(e.detail));
    if (window.questaoAtual) carregar(window.questaoAtual);
    return carregar;
}

// "Verificar com o Gemini" (Meus comentários): a caneta da página vira PNG para o Gemini ler.
// Fundo branco, só a área com traços, em faixas de até 2400 unidades de altura (no máx. 6).
const COR = { preto: '#111111', azul: '#2563eb', vermelho: '#dc2626', verde: '#16a34a', marca: 'rgba(250,204,21,.45)' };
window.tintaEmPng = tinta => {
    const tracos = (tinta?.tracos ?? []).filter(t => t.p?.length >= 3);
    if (!tracos.length) return [];
    let topo = Infinity, fundo = 0;
    for (const t of tracos) for (let i = 1; i < t.p.length; i += 3) { topo = Math.min(topo, t.p[i]); fundo = Math.max(fundo, t.p[i]); }
    topo = Math.max(0, topo - 30); fundo += 30;
    const FAIXA = 2400, ESCALA = 1.2, faixas = [];
    for (let y = topo; y < fundo && faixas.length < 6; y += FAIXA) {
        const alt = Math.min(FAIXA, fundo - y);
        const c = document.createElement('canvas');
        c.width = Math.round(LARGURA * ESCALA); c.height = Math.round(alt * ESCALA);
        const g = c.getContext('2d');
        g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height);
        g.scale(ESCALA, ESCALA); g.translate(0, -y);
        for (const t of tracos) {
            const d = caminho(t);
            if (!d) continue;
            g.fillStyle = /^#[0-9a-f]{6}$/.test(t.k ?? '') ? t.k : (COR[t.c] ?? COR.preto);
            g.fill(new Path2D(d));
        }
        faixas.push(c.toDataURL('image/png'));
    }
    return faixas;
};
