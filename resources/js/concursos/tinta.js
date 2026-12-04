// Traços à mão (perfect-freehand) em coordenadas de largura fixa 1000: o desenho escala com a tela.
// Usado pelo rascunho do livro e pelas notas com caneta. Formato {c: tinta, p: [x, y, pressão, ...], s?: 1,
// w?: 1|3, e?: espessura livre, k?: cor livre}
// validado de novo no servidor (Documento::limparRascunho): manter igual.
import { getStroke } from 'perfect-freehand';

export const LARGURA = 1000;
export const TINTAS = {
    preto: { nome: 'Preto', tam: 4 },
    azul: { nome: 'Azul', tam: 4 },
    vermelho: { nome: 'Vermelho', tam: 4 },
    verde: { nome: 'Verde', tam: 4 },
    marca: { nome: 'Marca-texto', tam: 22 },
};

/** Espessura antiga do traço (w): 1 fina, 2 média (padrão, sem w), 3 grossa. */
export const ESPESSURAS = { 1: 0.6, 2: 1, 3: 1.8 };
/** Limites da espessura livre (e, em unidades da largura 1000), iguais aos de Documento::limparTracos. */
export const ESPESSURA_MIN = 0.5, ESPESSURA_MAX = 60;
/** Cor livre do traço (k, "#rrggbb"); sem k vale a cor da tinta (c). */
export const COR_LIVRE = /^#[0-9a-f]{6}$/;
export const tamanho = traco => traco.e > 0 ? traco.e : (TINTAS[traco.c] ?? TINTAS.preto).tam * (ESPESSURAS[traco.w] ?? 1);

/**
 * Contorno do traço (perfect-freehand) como "d" de um path SVG. opc.cru: largura constante (sem
 * pressão) e sem suavizar nem "endireitar": o traço sai exatamente por onde a caneta passou.
 */
export function caminho(traco, final = true, opc = {}) {
    const pts = [];
    for (let i = 0; i < traco.p.length; i += 3) pts.push([traco.p[i], traco.p[i + 1], traco.p[i + 2]]);
    const contorno = getStroke(pts, {
        size: tamanho(traco),
        thinning: opc.cru || traco.c === 'marca' ? 0 : 0.55,
        smoothing: opc.cru ? 0 : 0.5,
        streamline: opc.cru ? 0 : 0.45,
        simulatePressure: !opc.cru && !!traco.s,
        last: final,
    });
    if (!contorno.length) return '';
    const d = contorno.reduce((acc, [x0, y0], i, arr) => {
        const [x1, y1] = arr[(i + 1) % arr.length];
        acc.push(x0.toFixed(1), y0.toFixed(1), ((x0 + x1) / 2).toFixed(1), ((y0 + y1) / 2).toFixed(1));
        return acc;
    }, ['M', ...contorno[0].map(v => v.toFixed(1)), 'Q']);
    return d.join(' ') + ' Z';
}

export const svgEl = (tag, attrs = {}) => {
    const n = document.createElementNS('http://www.w3.org/2000/svg', tag);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v);
    return n;
};

export const arred = v => Math.round((v || 0.5) * 100) / 100;
