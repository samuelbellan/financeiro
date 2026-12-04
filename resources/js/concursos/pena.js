// Estojo da caneta, igual em todo lugar (resumo do livro, questões e "Minhas anotações" da questão):
// penas Caneta e Marca-texto com espessura livre e cor (tocar de novo na pena abre o painel, como no
// Samsung Notes), borracha com tamanho, cores recentes e "segurar para endireitar" (parar a caneta no
// fim do traço vira uma linha reta, que continua seguindo a ponta até soltar).
// Os ajustes ficam no localStorage e valem para todas as telas; mudar numa avisa as outras (pena:mudou).
// Traço gerado: { c: tinta, e: espessura (unidades da largura 1000), k?: '#rrggbb' } (tinta.js).
import './pena.css';
import { COR_LIVRE, ESPESSURA_MAX, ESPESSURA_MIN, LARGURA, caminho, svgEl } from './tinta.js';

export const PENAS = {
    caneta: {
        nome: 'Caneta', icone: '✎', c: 'preto', min: 0.5, max: 16, passo: 0.5, padrao: 4,
        cores: ['preto', 'azul', 'vermelho', 'verde', '#7c3aed', '#db2777', '#ea580c', '#a16207', '#0891b2', '#65a30d', '#64748b', '#1e3a8a'],
    },
    marca: {
        nome: 'Marca-texto', icone: '▮', c: 'marca', min: 6, max: 50, passo: 1, padrao: 22,
        cores: ['#facc15', '#4ade80', '#60a5fa', '#f472b6', '#fb923c', '#c084fc', '#2dd4bf', '#a3a3a3'],
    },
};
export const COR_TINTA = { preto: 'var(--ink)', azul: '#2563eb', vermelho: '#dc2626', verde: '#16a34a' };
const NOME_COR = { preto: 'Preto', azul: 'Azul', vermelho: 'Vermelho', verde: 'Verde' };
const BORRACHA = { min: 4, max: 60, passo: 2, padrao: 14 };
const PAUSA_RETA = 550;  // ms parado com a caneta encostada para endireitar
const MAX_RECENTES = 7;

const ler = k => { try { return localStorage.getItem(k); } catch (e) { return null; } };
const guardar = (k, v) => { try { localStorage.setItem(k, v); } catch (e) { /* sem armazenamento */ } };
const lerJson = k => { try { return JSON.parse(ler(k) || 'null'); } catch (e) { return null; } };
const num = v => String(v).replace('.', ',');
export const corVisivel = cor => COR_TINTA[cor] ?? cor;

function lerPena(tipo) {
    const cfg = PENAS[tipo];
    const v = lerJson(`livro-pena-${tipo}`) ?? {};
    const cor = cfg.cores.includes(v.cor) || COR_LIVRE.test(v.cor ?? '') ? v.cor : cfg.cores[0];
    const e = Number.isFinite(+v.e) && +v.e >= cfg.min && +v.e <= cfg.max ? +v.e : cfg.padrao;
    return { cor, e };
}

/** Ajustes de todas as telas. */
export const pena = {
    caneta: lerPena('caneta'),
    marca: lerPena('marca'),
    borracha: (() => { const r = +ler('pena-borracha'); return r >= BORRACHA.min && r <= BORRACHA.max ? r : BORRACHA.padrao; })(),
    reta: ler('pena-reta') !== '0',
    recentes: (lerJson('pena-recentes') ?? []).filter(c => COR_LIVRE.test(c)).slice(0, MAX_RECENTES),
};

function salvar() {
    guardar('livro-pena-caneta', JSON.stringify(pena.caneta));
    guardar('livro-pena-marca', JSON.stringify(pena.marca));
    guardar('pena-borracha', String(pena.borracha));
    guardar('pena-reta', pena.reta ? '1' : '0');
    guardar('pena-recentes', JSON.stringify(pena.recentes));
    window.dispatchEvent(new CustomEvent('pena:mudou'));
}

function lembrarCor(cor) {
    if (!COR_LIVRE.test(cor) || Object.values(PENAS).some(p => p.cores.includes(cor))) return;
    pena.recentes = [cor, ...pena.recentes.filter(c => c !== cor)].slice(0, MAX_RECENTES);
}

/** Traço com a pena: c (tinta), e (espessura) e k (cor livre, só quando não é a tinta da classe). */
export function tracoDa(tipo) {
    const p = pena[tipo];
    const t = { c: PENAS[tipo].c, e: Math.round(Math.max(ESPESSURA_MIN, Math.min(ESPESSURA_MAX, p.e)) * 10) / 10 };
    if (tipo === 'caneta' && COR_TINTA[p.cor]) t.c = p.cor;
    else if (COR_LIVRE.test(p.cor) && !(tipo === 'marca' && p.cor === '#facc15')) t.k = p.cor;
    return t;
}

/** Raio da borracha, em unidades da largura 1000. */
export const raioBorracha = () => pena.borracha;

/** Path do traço com a cor livre (k) por cima da cor da classe. */
export function pintarPath(path, t) {
    path.setAttribute('class', `tinta ${t.c}`);
    path.style.fill = COR_LIVRE.test(t.k ?? '') ? t.k : '';
}

// ---- segurar para endireitar -----------------------------------------------------------------------
/**
 * Acompanha um traço em andamento: chame mover() depois de acrescentar pontos e fim() ao soltar.
 * Parado PAUSA_RETA ms, o traço vira uma linha reta do início até a ponta (redesenhar() é chamado);
 * a partir daí a ponta da reta segue a caneta. Rabisco que não lembra uma reta (letra, círculo) fica.
 */
export function seguirReta(traco, redesenhar) {
    let timer = null, reta = false, ultimo = null;
    const p0 = () => [traco.p[0], traco.p[1]];
    function linha(x1, y1) {
        const [x0, y0] = p0();
        const n = Math.max(2, Math.ceil(Math.hypot(x1 - x0, y1 - y0) / 4));
        const p = [];
        for (let i = 0; i <= n; i++) p.push(Math.round((x0 + (x1 - x0) * i / n) * 10) / 10, Math.round((y0 + (y1 - y0) * i / n) * 10) / 10, 0.5);
        traco.p = p;
    }
    function quaseReta() {
        const p = traco.p;
        const [x0, y0] = p0();
        const x1 = p[p.length - 3], y1 = p[p.length - 2];
        const corda = Math.hypot(x1 - x0, y1 - y0);
        if (corda < 25) return false;
        let desvio = 0;
        for (let i = 0; i < p.length; i += 3) {
            desvio = Math.max(desvio, Math.abs((x1 - x0) * (y0 - p[i + 1]) - (x0 - p[i]) * (y1 - y0)) / corda);
        }
        return desvio <= Math.max(8, corda * 0.2);
    }
    function armar() {
        clearTimeout(timer);
        if (!pena.reta) return;
        timer = setTimeout(() => {
            if (reta || !quaseReta()) return;
            reta = true;
            const p = traco.p;
            linha(p[p.length - 3], p[p.length - 2]);
            redesenhar();
        }, PAUSA_RETA);
    }
    armar();
    return {
        /** Depois de acrescentar o ponto (x, y). Com a reta feita, refaz a reta até ele. */
        mover(x, y) {
            if (reta) { linha(x, y); return; }
            if (!ultimo || Math.hypot(x - ultimo[0], y - ultimo[1]) > 3) { ultimo = [x, y]; armar(); }
        },
        fim() { clearTimeout(timer); },
        get reta() { return reta; },
    };
}

// ---- estojo: botões das penas, borracha e o painel de ajustes --------------------------------------
let painelAberto = null; // só um painel aberto por vez na página

/**
 * Botões prontos para pôr numa barra: penas (caneta, marca) e borracha. Tocar numa ferramenta que já
 * está em uso abre o painel dela. cfg: usar(ferramenta) ao escolher; ativa() → 'caneta' | 'marca' |
 * 'borracha' | null; larguraPx() → largura em px da área de 1000 unidades (para a prévia em tamanho
 * real); classe: classe extra dos botões.
 */
export function montarEstojo(cfg) {
    const el = (tag, attrs = {}, ...filhos) => {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) if (v != null && v !== false) e.setAttribute(k, v === true ? '' : v);
        e.append(...filhos.filter(f => f != null && f !== ''));
        return e;
    };
    const extra = cfg.classe ? ` ${cfg.classe}` : '';

    const botoesPena = Object.entries(PENAS).map(([t, p]) => {
        const amostra = el('span', { class: 'pena-amostra' });
        const b = el('button', { type: 'button', class: `pena${extra}`, title: `${p.nome} (toque de novo para escolher espessura e cor)`, 'aria-label': p.nome, 'aria-haspopup': 'dialog' },
            el('span', { class: 'pena-icone' }, p.icone), amostra);
        b.addEventListener('click', () => tocar(t, b));
        return [t, b, amostra];
    });
    const bBorracha = el('button', { type: 'button', class: `pena-borracha${extra}`, title: 'Borracha (toque de novo para o tamanho; o botão lateral da caneta também apaga)', 'aria-label': 'Borracha', 'aria-haspopup': 'dialog' }, '⌫');
    bBorracha.addEventListener('click', () => tocar('borracha', bBorracha));

    function tocar(f, botao) {
        const jaEra = cfg.ativa() === f;
        cfg.usar(f);
        if (jaEra) alternarPainel(f, botao);
        else if (painelAberto === painel) montar(f, botao);
        pintar();
    }

    // ---- painel ----
    const painel = el('div', { class: 'pena-painel', role: 'dialog', 'aria-label': 'Ajustes da caneta', hidden: true });
    document.body.append(painel);
    let aba = 'caneta', ancora = null;
    const fechar = () => { painel.hidden = true; if (painelAberto === painel) painelAberto = null; };
    function alternarPainel(f, botao) { if (!painel.hidden && aba === f) fechar(); else montar(f, botao); }
    const foraFecha = e => { if (!painel.hidden && !painel.contains(e.target) && !e.target.closest?.('.pena, .pena-borracha')) fechar(); };
    const escFecha = e => { if (e.key === 'Escape') fechar(); };
    const reposicionar = () => { if (!painel.hidden) posicionar(); };
    document.addEventListener('pointerdown', foraFecha, true);
    document.addEventListener('keydown', escFecha);
    window.addEventListener('resize', reposicionar);
    window.addEventListener('scroll', reposicionar, { passive: true });

    function posicionar() {
        if (!ancora?.isConnected) return;
        const r = ancora.getBoundingClientRect();
        const w = painel.offsetWidth, h = painel.offsetHeight;
        const left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2));
        const top = r.top > innerHeight / 2 ? Math.max(8, r.top - h - 8) : Math.min(innerHeight - h - 8, r.bottom + 8);
        Object.assign(painel.style, { left: `${left}px`, top: `${top}px` });
    }

    let previaSvg, previaPath;
    function montar(f, botao) {
        if (painelAberto && painelAberto !== painel) painelAberto.hidden = true;
        painelAberto = painel;
        aba = f;
        if (botao) ancora = botao;
        // Dentro de um <dialog> aberto o painel precisa estar nele (senão fica por baixo do modal).
        const casa = ancora?.closest('dialog[open]') ?? document.body;
        if (painel.parentNode !== casa) casa.append(painel);
        const abas = el('div', { class: 'pena-abas', role: 'tablist' }, ...[...Object.entries(PENAS).map(([t, p]) => [t, `${p.icone} ${p.nome}`]), ['borracha', '⌫ Borracha']].map(([t, nome]) => {
            const b = el('button', { type: 'button', role: 'tab', 'aria-selected': String(t === f) }, nome);
            b.addEventListener('click', () => { cfg.usar(t); montar(t); pintar(); });
            return b;
        }));
        const partes = [abas];
        if (f === 'borracha') {
            partes.push(linhaSlider('Tamanho', BORRACHA, pena.borracha, v => { pena.borracha = v; salvar(); desenharPrevia(); }));
            previaSvg = svgEl('svg', { class: 'pena-previa', 'aria-hidden': 'true' });
            previaPath = svgEl('circle', { class: 'pena-previa-borracha' });
            previaSvg.append(previaPath);
            partes.splice(1, 0, previaSvg);
            partes.push(el('p', { class: 'pena-nota' }, 'A borracha apaga o traço inteiro em que encostar.'));
        } else {
            const cfgP = PENAS[f];
            const atual = pena[f];
            previaSvg = svgEl('svg', { class: 'pena-previa', 'aria-hidden': 'true' });
            previaPath = svgEl('path', {});
            previaSvg.append(previaPath);
            partes.push(previaSvg, linhaSlider('Espessura', cfgP, atual.e, v => { pena[f].e = v; salvar(); desenharPrevia(); pintar(); }));

            const bolinha = (c, titulo) => {
                const b = el('button', { type: 'button', class: 'pena-cor', title: titulo, 'aria-label': titulo, 'aria-pressed': String(c === atual.cor) });
                b.style.setProperty('--c', corVisivel(c));
                b.addEventListener('click', () => { pena[f].cor = c; salvar(); montar(f); pintar(); });
                return b;
            };
            const cores = el('div', { class: 'pena-cores' }, ...cfgP.cores.map(c => bolinha(c, NOME_COR[c] ?? c)));
            const livre = !cfgP.cores.includes(atual.cor);
            const seletor = el('input', { type: 'color', value: COR_LIVRE.test(atual.cor) ? atual.cor : (corVisivel(atual.cor).startsWith('#') ? corVisivel(atual.cor) : '#1f2937'), 'aria-label': 'Outra cor' });
            seletor.addEventListener('input', () => { pena[f].cor = seletor.value.toLowerCase(); desenharPrevia(); pintar(); });
            seletor.addEventListener('change', () => { pena[f].cor = seletor.value.toLowerCase(); lembrarCor(pena[f].cor); salvar(); montar(f); pintar(); });
            const outra = el('label', { class: 'pena-cor outra', title: 'Outra cor', 'aria-pressed': String(livre) }, seletor);
            if (livre) outra.style.setProperty('--c', atual.cor);
            cores.append(outra);
            partes.push(cores);
            if (pena.recentes.length) {
                partes.push(el('div', { class: 'pena-recentes' }, el('span', {}, 'Recentes'), ...pena.recentes.map(c => bolinha(c, c))));
            }
            const reta = el('input', { type: 'checkbox' });
            reta.checked = pena.reta;
            reta.addEventListener('change', () => { pena.reta = reta.checked; salvar(); });
            partes.push(el('label', { class: 'pena-opcao' }, reta, el('span', {}, 'Segurar no fim do traço deixa a linha reta')));
        }
        painel.replaceChildren(...partes);
        painel.hidden = false;
        desenharPrevia();
        posicionar();
    }

    function linhaSlider(rotulo, lim, valorIni, mudar) {
        const slider = el('input', { type: 'range', min: lim.min, max: lim.max, step: lim.passo, value: valorIni, 'aria-label': rotulo });
        const valor = el('output', { class: 'pena-valor' }, num(valorIni));
        const definir = v => {
            v = Math.round(Math.max(lim.min, Math.min(lim.max, v)) * 10) / 10;
            slider.value = v; valor.textContent = num(v); mudar(v);
        };
        slider.addEventListener('input', () => definir(+slider.value));
        const menos = el('button', { type: 'button', class: 'pena-passo', 'aria-label': 'Menor' }, '−');
        const mais = el('button', { type: 'button', class: 'pena-passo', 'aria-label': 'Maior' }, '+');
        menos.addEventListener('click', () => definir(+slider.value - lim.passo));
        mais.addEventListener('click', () => definir(+slider.value + lim.passo));
        return el('div', { class: 'pena-linha' }, el('span', {}, rotulo), menos, slider, mais, valor);
    }

    /** Amostra em tamanho real: a mesma escala da tinta na tela. */
    function desenharPrevia() {
        if (!previaSvg || painel.hidden) return;
        const largura = 260, altura = 56;
        const k = LARGURA / Math.max(200, cfg.larguraPx?.() || 700);
        const W = largura * k, H = altura * k;
        previaSvg.setAttribute('viewBox', `0 0 ${W.toFixed(1)} ${H.toFixed(1)}`);
        if (aba === 'borracha') {
            Object.entries({ cx: W / 2, cy: H / 2, r: pena.borracha }).forEach(([a, v]) => previaPath.setAttribute(a, v.toFixed(1)));
            return;
        }
        const p = [];
        for (let i = 0; i <= 40; i++) p.push(W * (0.08 + 0.84 * i / 40), H / 2 + Math.sin(i / 40 * Math.PI * 2) * H * 0.22, 0.5);
        const t = { ...tracoDa(aba), p };
        previaPath.setAttribute('d', caminho(t));
        pintarPath(previaPath, t);
    }

    function pintar() {
        const a = cfg.ativa();
        botoesPena.forEach(([t, b, amostra]) => {
            b.setAttribute('aria-pressed', String(a === t));
            const p = PENAS[t];
            b.style.setProperty('--c', corVisivel(pena[t].cor));
            // Altura da amostra: 1,5 a 9 px conforme a espessura dentro do intervalo da pena.
            amostra.style.height = `${(1.5 + 7.5 * (pena[t].e - p.min) / (p.max - p.min)).toFixed(1)}px`;
        });
        bBorracha.setAttribute('aria-pressed', String(a === 'borracha'));
    }
    window.addEventListener('pena:mudou', pintar);
    pintar();

    return {
        botoes: botoesPena.map(([, b]) => b),
        borracha: bBorracha,
        pintar,
        fechar,
        /** Para quem some da página (bloco de rascunho apagado, nota fechada): tira o painel e os ouvintes. */
        destruir() {
            fechar();
            painel.remove();
            document.removeEventListener('pointerdown', foraFecha, true);
            document.removeEventListener('keydown', escFecha);
            window.removeEventListener('resize', reposicionar);
            window.removeEventListener('scroll', reposicionar);
            window.removeEventListener('pena:mudou', pintar);
        },
    };
}
