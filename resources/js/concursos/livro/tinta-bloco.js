// Tinta no texto: a caneta escreve por cima de um parágrafo, lista, imagem etc. (e nas margens dele).
// Os traços ficam no próprio bloco (atributo "tinta"), em unidades da largura do bloco (1000 = largura
// toda), com a origem no canto de cima à esquerda. Assim a tinta anda junto com o bloco quando o texto
// de cima muda e escala com a tela. Se a largura mudar muito (celular), as linhas quebram em outro
// lugar e a tinta pode ficar um pouco deslocada das palavras.
// Formato igual ao do rascunho (tinta.js); validado de novo no servidor (Documento::limparTinta).
import { Extension } from '@tiptap/core';
import { COR_LIVRE, LARGURA, caminho, svgEl, tamanho } from '../tinta.js';
import { el } from './util.js';
import { raioBorracha, seguirReta } from '../pena.js';

/** Blocos que aceitam tinta (iguais a Documento::COM_TINTA). */
export const TIPOS_COM_TINTA = ['paragraph', 'heading', 'bulletList', 'orderedList', 'blockquote', 'horizontalRule', 'image', 'table', 'caixa', 'pontoErro', 'questao'];
// Limites das coordenadas (iguais aos do servidor): deixa escrever nas margens e um pouco acima/abaixo.
const X_MIN = -600, X_MAX = 1600, Y_MIN = -600, Y_MAX = 20000;

export const TintaBloco = Extension.create({
    name: 'tintaBloco',
    addGlobalAttributes() {
        return [{
            types: TIPOS_COM_TINTA,
            // Não vai para o HTML (copiar/colar não leva a tinta) nem passa para o bloco novo do Enter.
            attributes: { tinta: { default: null, rendered: false, keepOnSplit: false } },
        }];
    },
});

/** Path do traço, com a cor livre (k) por cima da cor da classe. */
export function pathDe(t, attrs) {
    const p = svgEl('path', attrs);
    if (COR_LIVRE.test(t.k ?? '')) p.style.fill = t.k;
    return p;
}

const limitar = (v, a, b) => Math.round(Math.max(a, Math.min(b, v)) * 10) / 10;

/**
 * Camada que desenha a tinta de todos os blocos por cima do texto (fora do DOM do ProseMirror, sem
 * receber cliques) e o traço em andamento. Devolve as operações que a caneta usa.
 */
export function montarCamadaTinta(editor, alvo) {
    alvo.classList.add('com-tinta');
    const camada = el('div', { class: 'tinta-camada', 'aria-hidden': 'true' });
    alvo.append(camada);

    const cache = new WeakMap(); // traço → "d" do path (os traços não mudam depois de gravados)
    const d = t => {
        let v = cache.get(t);
        if (v == null) { v = caminho(t); cache.set(t, v); }
        return v;
    };

    /** Blocos onde a tinta se prende: filhos do documento (e de cada coluna), com a posição e o DOM. */
    function ancoras() {
        const lista = [];
        const andar = (pai, base) => pai.forEach((no, off) => {
            const pos = base + off;
            if (no.type.name === 'colunas' || no.type.name === 'coluna') { andar(no, pos + 1); return; }
            if (!TIPOS_COM_TINTA.includes(no.type.name)) return;
            const dom = editor.view.nodeDOM(pos);
            if (dom instanceof HTMLElement) lista.push({ pos, node: no, dom });
        });
        andar(editor.state.doc, 0);
        return lista;
    }

    const caixa = a => {
        const r = a.dom.getBoundingClientRect();
        return { left: r.left, top: r.top, width: r.width, bottom: r.bottom, right: r.right };
    };

    function folha(a, base) {
        const r = caixa(a);
        const svg = svgEl('svg', { viewBox: `0 0 ${LARGURA} ${LARGURA}`, class: 'tinta-bloco', 'data-pos': a.pos });
        svg.style.cssText = `left:${r.left - base.left}px;top:${r.top - base.top}px;width:${r.width}px;height:${r.width}px`;
        return svg;
    }

    let vivo = null; // { pos, svg, path, traco, id }
    let apagando = null; // { id, marcados: Map(pos → Set(i)) }

    function desenhar() {
        const base = camada.getBoundingClientRect();
        const filhos = [];
        for (const a of ancoras()) {
            const tracos = a.node.attrs.tinta;
            if (!tracos?.length || a.dom.offsetWidth < 1) continue;
            const svg = folha(a, base);
            const marcados = apagando?.marcados.get(a.pos);
            svg.append(...tracos.map((t, i) => pathDe(t, { d: d(t), class: `tinta ${t.c}${marcados?.has(i) ? ' apagando' : ''}`, 'data-i': i })));
            filhos.push(svg);
        }
        if (vivo) {
            const a = ancoras().find(x => x.pos === vivo.pos);
            if (a) vivo.svg.style.cssText = folha(a, base).style.cssText;
            filhos.push(vivo.svg);
        }
        camada.replaceChildren(...filhos);
    }
    let quadro = 0;
    const agendar = () => { if (!quadro) quadro = requestAnimationFrame(() => { quadro = 0; desenhar(); }); };
    editor.on('transaction', agendar);
    new ResizeObserver(agendar).observe(editor.view.dom);
    window.addEventListener('resize', agendar);
    agendar();

    /** Bloco mais perto do ponto: o que contém a altura (nas colunas, o mais perto na horizontal). */
    function ancoraEm(x, y) {
        let melhor = null;
        let dist = Infinity;
        for (const a of ancoras()) {
            const r = caixa(a);
            if (r.width < 1) continue;
            const dy = y < r.top ? r.top - y : y > r.bottom ? y - r.bottom : 0;
            const dx = x < r.left ? r.left - x : x > r.right ? x - r.right : 0;
            const dd = dy * 10 + dx; // a altura pesa mais: margem do lado ainda é "este parágrafo"
            if (dd < dist) { dist = dd; melhor = a; }
        }
        return melhor;
    }

    function ponto(a, ev) {
        const r = caixa(a);
        const k = LARGURA / r.width;
        return [limitar((ev.clientX - r.left) * k, X_MIN, X_MAX), limitar((ev.clientY - r.top) * k, Y_MIN, Y_MAX)];
    }

    function gravar(mudancas) {
        const tr = editor.state.tr;
        for (const [pos, tinta] of mudancas) {
            const no = tr.doc.nodeAt(pos);
            if (!no || !TIPOS_COM_TINTA.includes(no.type.name)) continue;
            tr.setNodeMarkup(pos, undefined, { ...no.attrs, tinta: tinta.length ? tinta : null });
        }
        if (tr.docChanged) editor.view.dispatch(tr);
    }

    // ---- escrever --------------------------------------------------------------------------------
    // Sem pressão: largura constante (pressão fixa 0,5). pena: { c: tinta, e?: espessura, k?: cor livre }.
    function comecar(e, pena) {
        const a = ancoraEm(e.clientX, e.clientY);
        if (!a) return false;
        const [x, y] = ponto(a, e);
        const svg = folha(a, camada.getBoundingClientRect());
        svg.classList.add('vivo');
        const traco = { ...pena, p: [x, y, 0.5] };
        const path = pathDe(traco, { class: `tinta ${traco.c}` });
        svg.append(path);
        vivo = { pos: a.pos, node: a.node, svg, path, id: e.pointerId, traco };
        // Parar a caneta no fim endireita o traço (pena.js).
        const v = vivo;
        v.reta = seguirReta(traco, () => { cache.delete(v.traco); v.path.setAttribute('d', caminho(v.traco, false)); });
        camada.append(svg);
        path.setAttribute('d', caminho(vivo.traco, false));
        return true;
    }

    function mover(e) {
        if (!vivo || e.pointerId !== vivo.id) return;
        const a = { dom: editor.view.nodeDOM(vivo.pos) };
        if (!(a.dom instanceof HTMLElement)) return;
        const juntos = e.getCoalescedEvents?.();
        for (const ev of juntos?.length ? juntos : [e]) {
            const [x, y] = ponto(a, ev);
            const p = vivo.traco.p;
            if (Math.hypot(x - p[p.length - 3], y - p[p.length - 2]) < 1) continue;
            if (!vivo.reta.reta) p.push(x, y, 0.5);
            vivo.reta.mover(x, y);
        }
        vivo.path.setAttribute('d', caminho(vivo.traco, false));
    }

    function terminar(e) {
        if (!vivo || e.pointerId !== vivo.id) return;
        const v = vivo;
        vivo = null;
        v.reta.fim();
        v.svg.remove();
        if (e.type === 'pointercancel' && v.traco.p.length < 6) return;
        const atual = editor.state.doc.nodeAt(v.pos);
        if (!atual) return;
        gravar([[v.pos, [...(atual.attrs.tinta ?? []), v.traco]]]);
    }

    // ---- borracha: apaga o traço inteiro em que encostar --------------------------------------------
    function comecarApagar(e) {
        apagando = { id: e.pointerId, marcados: new Map() };
        apagarEm(e);
    }

    function apagarEm(e) {
        if (!apagando || e.pointerId !== apagando.id) return;
        let mudou = false;
        for (const a of ancoras()) {
            const tracos = a.node.attrs.tinta;
            if (!tracos?.length) continue;
            const [x, y] = ponto(a, e);
            const set = apagando.marcados.get(a.pos) ?? new Set();
            tracos.forEach((t, i) => {
                if (set.has(i)) return;
                const raio = raioBorracha() + tamanho(t) / 2;
                for (let j = 0; j < t.p.length; j += 3) {
                    if (Math.hypot(t.p[j] - x, t.p[j + 1] - y) <= raio) { set.add(i); mudou = true; return; }
                }
            });
            if (set.size) apagando.marcados.set(a.pos, set);
        }
        if (mudou) agendar();
    }

    function terminarApagar(e) {
        if (!apagando || e.pointerId !== apagando.id) return;
        const { marcados } = apagando;
        apagando = null;
        const mudancas = [];
        for (const [pos, set] of marcados) {
            const no = editor.state.doc.nodeAt(pos);
            if (no?.attrs.tinta) mudancas.push([pos, no.attrs.tinta.filter((_, i) => !set.has(i))]);
        }
        gravar(mudancas);
        agendar();
    }

    return {
        comecar, mover, terminar,
        comecarApagar, apagarEm, terminarApagar,
        ocupado: id => (vivo?.id ?? apagando?.id) === id,
    };
}
