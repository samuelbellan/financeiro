// Limpa o HTML que vem da área de transferência (Gemini, ChatGPT, Google Docs, Word, páginas)
// para as caixas de texto de "Minhas anotações": fica a formatação (negrito, itálico, sublinhado,
// listas, títulos, citações, tabelas, código, links), sem estilos, classes nem scripts.
// O servidor limpa de novo (HtmlComentario::limpar com extras): manter as listas parecidas.

const MANTER = new Set(['p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'mark',
    'a', 'pre', 'code', 'div', 'span', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr', 'sub', 'sup']);
const TROCAR = { h1: 'h2', h5: 'h4', h6: 'h4', strike: 's', del: 's', ins: 'u', tt: 'code', kbd: 'code', var: 'i', cite: 'i', dfn: 'i',
    section: 'div', article: 'div', main: 'div', header: 'div', footer: 'div', aside: 'div', figure: 'div', figcaption: 'p',
    dl: 'div', dt: 'p', dd: 'p', caption: 'p', tfoot: 'tbody' };
const SOLTAR = new Set(['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'meta',
    'link', 'img', 'picture', 'video', 'audio', 'canvas', 'button', 'input', 'select', 'textarea', 'form', 'colgroup', 'col']);
const BLOCOS = new Set(['p', 'div', 'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'pre', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'hr']);
const SO_FILHOS = new Set(['ul', 'ol', 'table', 'thead', 'tbody', 'tr']); // espaço solto entre filhos não conta

/** HTML colado → HTML limpo (string vazia quando não sobra texto). */
export function limparHtml(html) {
    const doc = new DOMParser().parseFromString(String(html ?? ''), 'text/html');
    const saida = document.createElement('div');
    copiarFilhos(doc.body, saida, false);
    // Blocos vazios das pontas (o Word e o Docs costumam deixar).
    for (const lado of ['firstChild', 'lastChild']) {
        while (saida[lado] && ((saida[lado].nodeType === 3 && !saida[lado].textContent.trim())
            || (saida[lado].nodeType === 1 && saida[lado].tagName !== 'HR' && !saida[lado].textContent.trim()))) saida[lado].remove();
    }
    return saida.textContent.trim() ? saida.innerHTML : '';
}

function copiarFilhos(de, para, pre) {
    for (const n of de.childNodes) {
        if (n.nodeType === 3) {
            let t = n.textContent;
            if (!pre) {
                t = t.replace(/[\t\n\r\f ]+/g, ' ');
                if (t === ' ' && (SO_FILHOS.has(para.tagName?.toLowerCase()) || blocoVizinho(n))) continue;
            }
            if (t) para.append(t);
        } else if (n.nodeType === 1) {
            copiarElemento(n, para, pre);
        }
    }
}

const ehBloco = n => n?.nodeType === 1 && (BLOCOS.has(n.tagName.toLowerCase()) || /^h[1-6]$/i.test(n.tagName));
const blocoVizinho = n => ehBloco(n.previousSibling) || ehBloco(n.nextSibling) || !n.previousSibling || !n.nextSibling;

function copiarElemento(n, para, pre) {
    let tag = n.tagName.toLowerCase();
    if (SOLTAR.has(tag)) return;
    tag = TROCAR[tag] ?? tag;
    const st = n.style ?? {};
    const peso = String(st.fontWeight || '');
    const preAqui = pre || tag === 'pre' || /^pre/.test(st.whiteSpace || '');

    // O Google Docs embrulha tudo num <b style="font-weight:normal">: não é negrito.
    if ((tag === 'b' || tag === 'strong') && (peso === 'normal' || (+peso && +peso < 600))) tag = 'span';

    // Formatação que vem só no style (Docs, Word, páginas) vira tag.
    const envolver = [];
    if (!['b', 'strong', 'h2', 'h3', 'h4', 'th'].includes(tag) && (peso === 'bold' || peso === 'bolder' || +peso >= 600)) envolver.push('b');
    if (!['i', 'em'].includes(tag) && st.fontStyle === 'italic') envolver.push('i');
    const deco = `${st.textDecoration || ''} ${st.textDecorationLine || ''}`;
    if (tag !== 'u' && /underline/.test(deco) && tag !== 'a') envolver.push('u');
    if (tag !== 's' && /line-through/.test(deco)) envolver.push('s');
    if (st.verticalAlign === 'super' && tag !== 'sup') envolver.push('sup');
    if (st.verticalAlign === 'sub' && tag !== 'sub') envolver.push('sub');

    let alvo = para;
    let novo = null;
    if (MANTER.has(tag) && tag !== 'span') {
        novo = document.createElement(tag);
        if (tag === 'a') {
            const href = (n.getAttribute('href') || '').trim();
            if (/^https?:\/\//i.test(href)) { novo.href = href; novo.target = '_blank'; novo.rel = 'noopener noreferrer'; }
            else novo = document.createElement('span');
        }
        para.append(novo);
        alvo = novo;
    }
    for (const t of envolver) { const w = document.createElement(t); alvo.append(w); alvo = w; }
    if (tag === 'br' || tag === 'hr') return;
    copiarFilhos(n, alvo, preAqui);
    // Um <span> de formatação que ficou vazio sai.
    if (novo && !['td', 'th', 'li', 'p', 'div'].includes(tag) && !novo.childNodes.length) novo.remove();
}

/** Texto simples para o caso de não haver HTML: escapa e mantém as quebras (a caixa usa pre-wrap). */
export function htmlDeTexto(t) {
    const d = document.createElement('div');
    d.textContent = t;
    return d.innerHTML;
}
