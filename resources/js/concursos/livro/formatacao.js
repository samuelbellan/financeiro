// Formatação extra do livro: cor e tamanho do texto, alinhamento, colunas lado a lado e imagem
// à esquerda/direita com o texto ao lado. Nomes e valores iguais aos aceitos no servidor
// (App\Services\Concursos\Livro\Documento: CORES_TEXTO, TAMANHOS_TEXTO, ALINHAMENTOS).
import { Extension, Mark, Node } from '@tiptap/core';
import { Fragment } from '@tiptap/pm/model';
import { TextSelection } from '@tiptap/pm/state';
import Image from '@tiptap/extension-image';

export const CORES_TEXTO = { vermelho: 'Vermelho', laranja: 'Laranja', verde: 'Verde', azul: 'Azul', roxo: 'Roxo', cinza: 'Cinza' };
export const TAMANHOS_TEXTO = { pequeno: 'Pequeno', grande: 'Grande', enorme: 'Enorme' };

/** Cor do texto (classe; o tom de cada cor muda no tema escuro). */
export const CorTexto = Mark.create({
    name: 'corTexto',
    addAttributes() {
        return { cor: { default: 'vermelho', parseHTML: e => e.getAttribute('data-cor-texto') } };
    },
    parseHTML() {
        return [{ tag: 'span[data-cor-texto]' }];
    },
    renderHTML({ mark }) {
        return ['span', { 'data-cor-texto': mark.attrs.cor, class: `cor-texto ${mark.attrs.cor}` }, 0];
    },
    addCommands() {
        return { corDoTexto: cor => ({ commands }) => (cor ? commands.setMark(this.name, { cor }) : commands.unsetMark(this.name)) };
    },
});

/** Tamanho do texto: pequeno, grande ou enorme (normal = sem a marca). */
export const TamanhoTexto = Mark.create({
    name: 'tamanhoTexto',
    addAttributes() {
        return { tam: { default: 'grande', parseHTML: e => e.getAttribute('data-tam') } };
    },
    parseHTML() {
        return [{ tag: 'span[data-tam]' }];
    },
    renderHTML({ mark }) {
        return ['span', { 'data-tam': mark.attrs.tam, class: `tam-${mark.attrs.tam}` }, 0];
    },
    addCommands() {
        return { tamanhoDoTexto: tam => ({ commands }) => (tam ? commands.setMark(this.name, { tam }) : commands.unsetMark(this.name)) };
    },
});

/**
 * Alinhamento: centro / direita / justificar em parágrafos e títulos. Com uma imagem selecionada,
 * "esquerda" e "direita" a põem flutuando com o texto ao lado e "centro" a devolve ao meio.
 */
export const Alinhamento = Extension.create({
    name: 'alinhamento',
    addGlobalAttributes() {
        return [{
            types: ['paragraph', 'heading'],
            attributes: {
                alinhar: {
                    default: null,
                    parseHTML: e => e.getAttribute('data-alinhar'),
                    renderHTML: a => (a.alinhar ? { 'data-alinhar': a.alinhar, class: `al-${a.alinhar}` } : {}),
                },
            },
        }];
    },
    addCommands() {
        return {
            alinhar: lado => ({ state, commands }) => {
                if (state.selection.node?.type.name === 'image') {
                    if (lado === 'justificar') return false;
                    return commands.updateAttributes('image', { alinhar: lado === 'centro' ? null : lado });
                }
                const valor = lado === 'esquerda' ? null : lado;
                const a = commands.updateAttributes('paragraph', { alinhar: valor });
                const b = commands.updateAttributes('heading', { alinhar: valor });
                return a || b;
            },
        };
    },
});

/** Imagem com o lado para onde flutua (o resto vem da extensão padrão, com redimensionar). */
export const Imagem = Image.extend({
    addAttributes() {
        return {
            ...this.parent?.(),
            alinhar: {
                default: null,
                parseHTML: e => e.getAttribute('data-alinhar'),
                renderHTML: a => (a.alinhar ? { 'data-alinhar': a.alinhar } : {}),
            },
        };
    },
});

export const Coluna = Node.create({
    name: 'coluna',
    content: 'block+',
    isolating: true,
    parseHTML() {
        return [{ tag: 'div[data-coluna]' }];
    },
    renderHTML() {
        return ['div', { 'data-coluna': '', class: 'coluna' }, 0];
    },
});

/** Bloco com 2 a 4 colunas lado a lado (no celular viram uma embaixo da outra). */
export const Colunas = Node.create({
    name: 'colunas',
    group: 'block',
    content: 'coluna{2,4}',
    defining: true,
    parseHTML() {
        return [{ tag: 'div[data-colunas]' }];
    },
    renderHTML({ node }) {
        return ['div', { 'data-colunas': node.childCount, class: 'colunas' }, 0];
    },

    addCommands() {
        return {
            /** Põe as colunas depois do bloco do cursor (ou no lugar dele, se vazio) e entra na primeira. */
            inserirColunas: (n = 2) => ({ state, tr, dispatch }) => {
                const { schema } = state;
                const no = schema.nodes.colunas.create(null, Array.from({ length: n }, () => schema.nodes.coluna.create(null, schema.nodes.paragraph.create())));
                const $f = state.selection.$from;
                if (!dispatch) return true;
                let inicio;
                if ($f.depth === 0) {
                    inicio = $f.pos;
                    tr.insert(inicio, no);
                } else if ($f.parent.isTextblock && $f.parent.content.size === 0) {
                    inicio = $f.before();
                    tr.replaceWith(inicio, $f.after(), no);
                } else {
                    inicio = $f.after();
                    tr.insert(inicio, no);
                }
                tr.setSelection(TextSelection.create(tr.doc, inicio + 3)).scrollIntoView();
                return true;
            },
            maisColuna: () => ({ state, tr, dispatch }) => {
                const c = acima(state, 'colunas');
                if (!c || c.node.childCount >= 4) return false;
                if (dispatch) tr.insert(c.pos + c.node.nodeSize - 1, state.schema.nodes.coluna.create(null, state.schema.nodes.paragraph.create()));
                return true;
            },
            /** Tira a coluna do cursor; o texto dela passa para a vizinha. Com 2, desfaz as colunas. */
            menosColuna: () => ({ state, tr, dispatch, commands }) => {
                const c = acima(state, 'colunas');
                const col = acima(state, 'coluna');
                if (!c || !col) return false;
                if (c.node.childCount <= 2) return commands.desfazerColunas();
                if (!dispatch) return true;
                const idx = state.selection.$from.index(c.depth);
                tr.delete(col.pos, col.pos + col.node.nodeSize);
                if (idx > 0) {
                    let anterior = c.pos + 1;
                    for (let k = 0; k < idx - 1; k++) anterior += c.node.child(k).nodeSize;
                    tr.insert(anterior + c.node.child(idx - 1).nodeSize - 1, col.node.content);
                } else {
                    tr.insert(col.pos + 1, col.node.content);
                }
                return true;
            },
            /** Desfaz as colunas: o conteúdo de todas fica um embaixo do outro. */
            desfazerColunas: () => ({ state, tr, dispatch }) => {
                const c = acima(state, 'colunas');
                if (!c) return false;
                if (dispatch) {
                    const blocos = [];
                    c.node.forEach(col => col.forEach(b => blocos.push(b)));
                    tr.replaceWith(c.pos, c.pos + c.node.nodeSize, Fragment.from(blocos));
                }
                return true;
            },
        };
    },
});

function acima(state, nome) {
    const $f = state.selection.$from;
    for (let d = $f.depth; d > 0; d--) {
        if ($f.node(d).type.name === nome) return { node: $f.node(d), pos: $f.before(d), depth: d };
    }
    return null;
}
