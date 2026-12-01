// Grifos da lei seca dentro do diálogo do artigo (aberto a partir de uma citação no resumo).
// Usa os mesmos grifos e rotas da página da lei: o que se grifa aqui aparece lá, e vice-versa.
// Posições em caracteres (code points) sobre o texto puro do corpo, igual ao servidor (Reancorador).
import { api, el } from './util.js';

const CORES = ['amarelo', 'verde', 'azul', 'rosa'];

const cp = (s) => { let n = 0; for (const _ of s) n++; return n; };
const u16 = (s, pontos) => { let i = 0, n = 0; for (const ch of s) { if (n === pontos) break; i += ch.length; n++; } return i; };
const posicao = (corpo, no, off) => { const r = document.createRange(); r.setStart(corpo, 0); r.setEnd(no, off); return cp(r.toString()); };

function envolver(corpo, g) {
    const w = document.createTreeWalker(corpo, NodeFilter.SHOW_TEXT);
    const nos = [];
    for (let n = w.nextNode(); n; n = w.nextNode()) nos.push(n);
    let base = 0;
    for (const no of nos) {
        const tam = cp(no.data);
        const de = Math.max(g.inicio, base), ate = Math.min(g.fim, base + tam);
        if (de < ate && no.data.trim() !== '') {
            let alvo = no;
            const i0 = u16(no.data, de - base), i1 = u16(no.data, ate - base);
            if (i1 < alvo.data.length) alvo.splitText(i1);
            if (i0 > 0) alvo = alvo.splitText(i0);
            const m = el('mark', { class: `grifo ${g.cor}`, 'data-id': g.id });
            alvo.parentNode.insertBefore(m, alvo);
            m.appendChild(alvo);
        }
        base += tam;
    }
}

function desenvolver(corpo, id) {
    corpo.querySelectorAll(`mark.grifo[data-id="${id}"]`).forEach((m) => {
        const pai = m.parentNode;
        while (m.firstChild) pai.insertBefore(m.firstChild, m);
        pai.removeChild(m);
        pai.normalize();
    });
}

// Uma paleta por diálogo, presa ao rodapé (o diálogo modal fica na camada de cima, então ela mora dentro dele).
function paletaDo(dlg) {
    let p = dlg.querySelector('.grifo-paleta');
    if (p) return p;
    p = el('div', { class: 'grifo-paleta', role: 'toolbar', 'aria-label': 'Cor do grifo', hidden: true },
        el('span', { class: 'rotulo' }),
        ...CORES.map((c) => el('button', { type: 'button', class: `cor ${c}`, 'data-cor': c, title: `Grifar de ${c}`, 'aria-label': c })),
        el('button', { type: 'button', class: 'tirar', 'data-cor': '', title: 'Apagar grifo', 'aria-label': 'Apagar grifo' }, '✕'));
    p.addEventListener('mousedown', (ev) => ev.preventDefault()); // não perder a seleção
    dlg.append(p);
    return p;
}

/** Pinta os grifos do artigo no corpo do diálogo e liga a criação/edição. r = JSON de leis.artigo. */
export function ativarGrifos(dlg, corpo, r) {
    const paleta = paletaDo(dlg);
    paleta.hidden = true;
    if (!r.urlGrifar) return;

    (r.grifos ?? []).filter((g) => g.inicio !== null).forEach((g) => envolver(corpo, g));
    const orfaos = (r.grifos ?? []).filter((g) => g.inicio === null);
    if (orfaos.length) {
        corpo.append(el('p', { class: 'grifo-orfaos' }, `${orfaos.length === 1 ? 'Um grifo' : orfaos.length + ' grifos'} deste artigo não bate mais com o texto atual; veja na página da lei.`));
    }

    let alvo = null; // {tipo: 'novo', inicio, fim} | {tipo: 'grifo', id, cor}
    const fechar = () => { paleta.hidden = true; alvo = null; };
    const abrir = (editando, cor) => {
        paleta.querySelector('.rotulo').textContent = editando ? 'Grifo:' : 'Grifar:';
        paleta.querySelector('.tirar').hidden = !editando;
        paleta.querySelectorAll('.cor').forEach((b) => b.classList.toggle('atual', b.dataset.cor === cor));
        paleta.hidden = false;
    };

    const lerSelecao = () => {
        const sel = getSelection();
        if (!sel.rangeCount || sel.isCollapsed) return null;
        const rg = sel.getRangeAt(0);
        if (!corpo.contains(rg.startContainer) || !corpo.contains(rg.endContainer)) return null;
        let inicio = posicao(corpo, rg.startContainer, rg.startOffset);
        let fim = posicao(corpo, rg.endContainer, rg.endOffset);
        const txt = Array.from(rg.toString());
        while (txt.length && /\s/.test(txt[0])) { txt.shift(); inicio++; }
        while (txt.length && /\s/.test(txt[txt.length - 1])) { txt.pop(); fim--; }
        return fim > inicio ? { tipo: 'novo', inicio, fim } : null;
    };

    // Seleção (mouse ou toque) dentro do corpo abre a paleta; os handlers são trocados a cada artigo aberto.
    let t;
    const aoSelecionar = () => {
        clearTimeout(t);
        t = setTimeout(() => {
            const s = lerSelecao();
            if (s) { alvo = s; abrir(false, null); } else if (alvo?.tipo === 'novo') fechar();
        }, 250);
    };
    const aoClicar = (ev) => {
        const m = ev.target.closest('mark.grifo');
        if (!m || !getSelection().isCollapsed) return;
        alvo = { tipo: 'grifo', id: m.dataset.id, cor: [...m.classList].find((c) => c !== 'grifo') };
        abrir(true, alvo.cor);
    };
    const aoEscolher = async (ev) => {
        const b = ev.target.closest('button[data-cor]');
        if (!b || !alvo) return;
        const cor = b.dataset.cor;
        const url = r.urlGrifo.replace('__G__', alvo.id);
        if (alvo.tipo === 'novo') {
            const g = await api(r.urlGrifar, { method: 'POST', body: { inicio: alvo.inicio, fim: alvo.fim, cor } });
            if (g) { envolver(corpo, g); getSelection().removeAllRanges(); }
        } else if (cor === '') {
            if (await api(url, { method: 'DELETE' })) desenvolver(corpo, alvo.id);
        } else if (await api(url, { method: 'PATCH', body: { cor } })) {
            corpo.querySelectorAll(`mark.grifo[data-id="${alvo.id}"]`).forEach((m) => { m.className = `grifo ${cor}`; });
        }
        fechar();
    };

    dlg._grifos?.(); // desliga os handlers do artigo anterior
    document.addEventListener('selectionchange', aoSelecionar);
    corpo.addEventListener('click', aoClicar);
    paleta.addEventListener('click', aoEscolher);
    const aoFechar = () => dlg._grifos?.();
    dlg.addEventListener('close', aoFechar);
    dlg._grifos = () => {
        clearTimeout(t);
        document.removeEventListener('selectionchange', aoSelecionar);
        corpo.removeEventListener('click', aoClicar);
        paleta.removeEventListener('click', aoEscolher);
        dlg.removeEventListener('close', aoFechar);
        paleta.hidden = true;
        dlg._grifos = null;
    };
}
