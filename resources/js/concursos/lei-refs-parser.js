// Parser de referências legislativas e extrator de dispositivos (Lei 14.133 e demais normas).
// Módulo puro (sem dependência de fetch/popover) para ser fácil de testar com Vitest.

const NIVEL = { par: 1, inc: 2, al: 3 };

/** Mapa de nomes de leis externas → sigla usada em /concursos/legislacao/{lei}. */
export function resolverSiglaLei(texto) {
    if (!texto) return null;
    const s = texto.trim();
    if (/\b(?:Constitui[çc][ãa]o(?:\s+Federal)?|CF(?:\/88)?)\b/i.test(s)) return 'cf';
    if (/\b(?:ADCT|Ato\s+das\s+Disposi[çc][õo]es\s+Constitucionais\s+Transit[óo]rias)\b/i.test(s)) return 'adct';
    if (/\b(?:CTN|C[óo]digo\s+Tribut[áa]rio\s+Nacional)\b/i.test(s)) return 'ctn';
    if (/\bC[óo]digo\s+Civil\b/i.test(s)) return 'lei10406';
    if (/\bC[óo]digo\s+Penal\b/i.test(s)) return 'del2848';
    if (/\bC[óo]digo\s+de\s+Processo\s+Civil\b/i.test(s)) return 'lei13105';
    if (/\bC[óo]digo\s+de\s+Processo\s+Penal\b/i.test(s)) return 'del3689';
    if (/\b(?:CLT|Consolida[çc][ãa]o\s+das\s+Leis\s+do\s+Trabalho)\b/i.test(s)) return 'del5452';
    if (/\b(?:CDC|C[óo]digo\s+de\s+Defesa\s+do\s+Consumidor)\b/i.test(s)) return 'lei8078';

    let m;
    if ((m = s.match(/Lei\s+Complementar\s*(?:n[º°.]?\s*)?(\d{1,3}(?:\.\d{3})*)/i))) {
        return 'lcp' + m[1].replace(/\./g, '');
    }
    if ((m = s.match(/Decreto-Lei\s*(?:n[º°.]?\s*)?(\d{1,2}\.?\d{3}|\d{1,5})/i))) {
        return 'del' + m[1].replace(/\./g, '');
    }
    if ((m = s.match(/Decreto\s*(?:n[º°.]?\s*)?(\d{1,2}\.?\d{3}|\d{1,5})/i))) {
        return 'dec' + m[1].replace(/\./g, '');
    }
    if ((m = s.match(/Medida\s+Provis[óo]ria\s*(?:n[º°.]?\s*)?(\d{1,2}\.?\d{3}|\d{1,5})/i))) {
        return 'mpv' + m[1].replace(/\./g, '');
    }
    if ((m = s.match(/Emenda\s+Constitucional\s*(?:n[º°.]?\s*)?(\d{1,4})/i))) {
        return 'emc' + m[1];
    }
    if ((m = s.match(/Lei\s*(?:n[º°.]?\s*)?(\d{1,2}\.?\d{3}|\d{3,5})/i))) {
        return 'lei' + m[1].replace(/\./g, '');
    }
    return null;
}

/** Classifica um texto de parágrafo (<p>) da lei: § (1), inciso (2), alínea (3), ou 0 (caput/outros). */
export function classificarTextoParagrafo(texto) {
    const t = String(texto ?? '').trim();
    let m;
    if ((m = t.match(/^§\s*(\d+)(?:\s*[º°o])?(?:-([A-Za-z]))?/))) {
        return { nivel: 1, num: m[1] + (m[2] ? '-' + m[2].toUpperCase() : '') };
    }
    if (/^par[áa]grafo\s+[úu]nico\b/i.test(t)) return { nivel: 1, num: 'pu' };
    if ((m = t.match(/^([IVXLC]+)\s*[-–—.]/))) return { nivel: 2, num: m[1] };
    if ((m = t.match(/^([a-z])\s*\)/))) return { nivel: 3, num: m[1] };
    return { nivel: 0, num: null };
}

/** Converte romano simples (I..LXXXIX) para inteiro (para intervalos tipo "incisos I a III"). */
function romanoParaInt(r) {
    const vals = { I: 1, V: 5, X: 10, L: 50, C: 100 };
    let total = 0;
    for (let i = 0; i < r.length; i++) {
        const cur = vals[r[i]] ?? 0;
        const next = vals[r[i + 1]] ?? 0;
        total += cur < next ? -cur : cur;
    }
    return total;
}

function intParaRomano(n) {
    const tab = [
        [100, 'C'], [90, 'XC'], [50, 'L'], [40, 'XL'],
        [10, 'X'], [9, 'IX'], [5, 'V'], [4, 'IV'], [1, 'I'],
    ];
    let s = '';
    for (const [v, sym] of tab) {
        while (n >= v) { s += sym; n -= v; }
    }
    return s;
}

/** Expande listas como "I, II e IV" ou "I a III" em ['I', 'II', 'IV']. */
function expandirRomanos(str) {
    const out = [];
    const range = str.match(/^([IVXLC]+)\s+a\s+([IVXLC]+)$/);
    if (range) {
        const a = romanoParaInt(range[1]);
        const b = romanoParaInt(range[2]);
        if (a > 0 && b >= a && b - a <= 20) {
            for (let i = a; i <= b; i++) out.push(intParaRomano(i));
            return out;
        }
    }
    const matches = str.match(/[IVXLC]+/g);
    return matches ? [...new Set(matches)] : [];
}

/** Expande listas de alíneas como '“a”, “d” e “h”' ou '"a" a "c"' em ['a', 'd', 'h']. */
function expandirAlineas(str) {
    const limpo = str.trim();
    const range = limpo.match(/^[“"']?([a-z])[”"']?\s+a\s+[“"']?([a-z])[”"']?$/i);
    if (range) {
        const a = range[1].toLowerCase().charCodeAt(0);
        const b = range[2].toLowerCase().charCodeAt(0);
        if (b >= a && b - a <= 15) {
            const out = [];
            for (let c = a; c <= b; c++) out.push(String.fromCharCode(c));
            return out;
        }
    }
    const tokens = limpo.split(/(?:\s*,\s*|\s+(?:e|ou)\s+)/i);
    const letras = [];
    for (const tk of tokens) {
        const m = tk.trim().match(/^[“"']?([a-z])[”"']?$/i);
        if (m) {
            const ch = m[1].toLowerCase();
            if (!letras.includes(ch)) letras.push(ch);
        }
    }
    return letras;
}

/** Expande listas de números de parágrafo/artigo: "1º, 2º e 3º", "3º, 3º-A, 4º e 5º" ou "208-A a 208-J". */
function expandirNumeros(str, permitirLetra = false) {
    const limpo = str.trim();
    if (permitirLetra) {
        const rangeLetra = limpo.match(/^(\d+)\s*[º°o]?-([A-Za-z])\s+a\s+\1\s*[º°o]?-([A-Za-z])$/);
        if (rangeLetra) {
            const base = rangeLetra[1];
            const a = rangeLetra[2].toUpperCase().charCodeAt(0);
            const b = rangeLetra[3].toUpperCase().charCodeAt(0);
            if (b >= a && b - a <= 20) {
                const out = [];
                for (let c = a; c <= b; c++) out.push(`${base}-${String.fromCharCode(c)}`);
                return out;
            }
        }
    }
    const range = limpo.match(/^(\d+)\s*[º°o]?\s+a\s+(\d+)\s*[º°o]?$/);
    if (range) {
        const a = parseInt(range[1], 10);
        const b = parseInt(range[2], 10);
        if (a > 0 && b >= a && b - a <= 15) {
            const out = [];
            for (let i = a; i <= b; i++) out.push(String(i));
            return out;
        }
    }
    const re = permitirLetra ? /(\d+)\s*[º°o]?(?:\s*-\s*([A-Za-z]))?/g : /(\d+)\s*[º°o]?/g;
    const out = [];
    for (const m of limpo.matchAll(re)) {
        const num = m[1] + (permitirLetra && m[2] ? '-' + m[2].toUpperCase() : '');
        if (!out.includes(num)) out.push(num);
    }
    return out;
}

// Subpadrões reutilizáveis (sem grupos de captura nomeados repetidos)
const ROM = '[IVXLC]+';
const LISTA_ROM = `${ROM}(?:(?:\\s*,\\s*|\\s+(?:e|ou|a)\\s+)${ROM})*`;
const AL_ITEM = '[“"\']?[a-z][”"\']?';
const LISTA_AL = `${AL_ITEM}(?:(?:\\s*,\\s*|\\s+(?:e|ou|a)\\s+)${AL_ITEM})*`;
const NUM_PAR = '\\d+[º°o]?(?:-[A-Za-z])?';
const LISTA_PAR = `${NUM_PAR}(?:(?:\\s*,\\s*|\\s+(?:e|ou|a)\\s+)${NUM_PAR})*`;
const NUM_ART = '\\d{1,4}(?:\\s*[º°o])?(?:-[A-Za-z])?';
const LISTA_ART = `${NUM_ART}(?:(?:\\s*,\\s*|\\s+(?:e|ou|a)\\s+)${NUM_ART})*`;

const DATA_LEI = '(?:,\\s*de\\s+\\d{1,2}[º°]?\\s+de\\s+[a-zçáéíóúâêôãõ]+\\s+de\\s+\\d{4}|\\/\\d{2,4})?';
const LEI_EXT = `(?:(?:d[oa]\\s+)?(?:Constitui[çc][ãa]o(?:\\s+Federal)?|ADCT|Ato\\s+das\\s+Disposi[çc][õo]es\\s+Constitucionais\\s+Transit[óo]rias|Lei\\s+Complementar\\s*(?:n[º°.]?\\s*)?\\d{1,3}(?:\\.\\d{3})*${DATA_LEI}|Decreto-Lei\\s*(?:n[º°.]?\\s*)?\\d{1,2}\\.?\\d{3}${DATA_LEI}|Decreto\\s*(?:n[º°.]?\\s*)?\\d{1,2}\\.?\\d{3}${DATA_LEI}|Medida\\s+Provis[óo]ria\\s*(?:n[º°.]?\\s*)?\\d{1,2}\\.?\\d{3}${DATA_LEI}|Emenda\\s+Constitucional\\s*(?:n[º°.]?\\s*)?\\d{1,4}${DATA_LEI}|Lei\\s*(?:n[º°.]?\\s*)?\\d{1,2}\\.?\\d{3}${DATA_LEI}|C[óo]digo\\s+(?:Civil|Penal|Tribut[áa]rio\\s+Nacional|de\\s+Processo\\s+(?:Civil|Penal)|de\\s+Defesa\\s+do\\s+Consumidor)))`;
const DESTA_LEI = '(?:\\s+dest[ae]\\s+(?:Lei(?:\\s+Complementar)?|C[óo]digo|Constitui[çc][ãa]o|Emenda(?:\\s+Constitucional)?)|\\s+' + LEI_EXT + ')';

const ART_KW = 'art(?:igo)?s?\\.?';
const ART_REF = `(?:(?:,\\s*|\\s+)d[oa]s?\\s+${ART_KW}\\s*(${LISTA_ART})${DESTA_LEI}?|(?:,\\s*|\\s+)deste\\s+artigo)`;
const PAR_OU_CAPUT = `(?:(?:,\\s*|\\s+)do\\s+(caput)|\\s+deste\\s+(caput)|(?:,\\s*|\\s+)d[oa]s?\\s+(§§?\\s*${LISTA_PAR}|par[áa]grafo\\s+[úu]nico)|\\s+deste\\s+(par[áa]grafo))`;

// Expressões ordenadas da mais específica para a mais genérica:
const REGRAS = [
    // 1) Alínea(s) com cadeia opcional de inciso / § / caput / art / lei
    {
        tipo: 'alinea',
        re: new RegExp(
            `\\bal[íi]neas?\\s+(${LISTA_AL})` +
            `(?:(?:,\\s*|\\s+)do\\s+inciso\\s+(${ROM})|\\s+(deste\\s+inciso))` +
            `(?:${PAR_OU_CAPUT})?` +
            `(?:${ART_REF})?`,
            'giu'
        ),
    },
    // 2) Inciso(s) ou item(ns) com cadeia opcional de § / caput / art / lei
    {
        tipo: 'inciso',
        re: new RegExp(
            `\\b(?:incisos?|itens|item)\\s+(${LISTA_ROM})` +
            `(?:${PAR_OU_CAPUT})?` +
            `(?:${ART_REF})?`,
            'giu'
        ),
    },
    // 3) Parágrafo(s) (§ 1º, §§ 1º e 2º, parágrafo único) com art / lei opcional
    {
        tipo: 'paragrafo',
        re: new RegExp(
            `(?:(§§?\\s*${LISTA_PAR})|(par[áa]grafo\\s+[úu]nico))` +
            `(?:${ART_REF})?`,
            'giu'
        ),
    },
    // 4) Caput deste artigo / caput do art. X [da Lei Y]
    {
        tipo: 'caput',
        re: new RegExp(
            `\\bcaput(?:${ART_REF})`,
            'giu'
        ),
    },
    // 5) Referências relativas ("artigo anterior", "parágrafo anterior", "inciso anterior", "alínea anterior")
    {
        tipo: 'anterior',
        re: /\b(artigo|par[áa]grafo|inciso|al[íi]nea)\s+anterior\b/giu,
    },
    // 6) Artigo seguido de dispositivo em ordem direta (muito comum na CF: "art. 5º, VIII", "art. 34, IV, d", "art. 37, § 6º")
    {
        tipo: 'artigo_direto',
        re: new RegExp(
            `\\b${ART_KW}\\s*(${NUM_ART})` +
            `(?:,\\s*(?:(§\\s*${NUM_PAR})|(par[áa]grafo\\s+[úu]nico)))?` +
            `(?:,\\s*(?:inciso\\s+)?(${ROM})(?![\\p{L}]))?` +
            `(?:,\\s*(?:al[íi]nea\\s+)?(?:[“"']([a-z])[”"']|([a-df-z])(?![\\p{L}])|(e)(?=\\s*[.;:)])))?` +
            `(?:,?${DESTA_LEI})?`,
            'giu'
        ),
    },
    // 7) Artigo(s) (art. 23 desta Lei, artigos 21, 26 e 65, arts. 3º, 3º-A e 4º da Lei nº 10.973...)
    {
        tipo: 'artigo',
        re: new RegExp(
            `\\b${ART_KW}\\s*(${LISTA_ART})${DESTA_LEI}?`,
            'giu'
        ),
    },
];

/**
 * Extrai referências não-sobrepostas de um parágrafo de lei.
 *
 * @param {string} texto Texto puro do <p>
 * @param {{ lei: string, art: string, par?: string|null, inc?: string|null, inicioProprio?: number }} ctx
 * @returns {Array<{ inicio: number, fim: number, texto: string, alvos: Array<{ lei: string, art: string, caput?: boolean, par?: string, inc?: string, al?: string }> }>}
 */
export function encontrarReferencias(texto, ctx) {
    if (!texto || !ctx?.lei || !ctx?.art) return [];

    // Pula o rótulo inicial do próprio parágrafo ("Art. 75.", "§ 4º-A", "Parágrafo único.", "I -", "a)")
    let inicioMin = ctx.inicioProprio ?? 0;
    if (inicioMin === 0) {
        const mCab = texto.match(/^(?:Art\.?\s*\d+(?:\s*[º°o])?(?:-[A-Za-z])?\.?|§\s*\d+[º°o]?(?:-[A-Za-z])?\.?|Par[áa]grafo\s+[úu]nico\.?|[IVXLC]+\s*[-–—.]|[a-z]\s*\))\s*/i);
        if (mCab) inicioMin = mCab[0].length;
    }

    const candidatas = [];

    for (const regra of REGRAS) {
        regra.re.lastIndex = 0;
        let m;
        while ((m = regra.re.exec(texto)) !== null) {
            const inicio = m.index;
            const fim = inicio + m[0].length;
            if (inicio < inicioMin) continue;

            const alvos = interpretarMatch(regra.tipo, m, ctx);
            if (!alvos.length) continue;

            candidatas.push({ inicio, fim, texto: m[0], alvos });
        }
    }

    // Ordena por início ascendente e comprimento descendente (a referência mais completa vence)
    candidatas.sort((a, b) => a.inicio - b.inicio || (b.fim - b.inicio) - (a.fim - a.inicio));

    const aceitas = [];
    let ultimoFim = -1;
    for (const c of candidatas) {
        if (c.inicio < ultimoFim) continue;
        aceitas.push(c);
        ultimoFim = c.fim;
    }

    return aceitas;
}

function extrairLeiDoTrecho(trecho, leiAtual) {
    if (/\bdest[ae]\s+(?:Lei(?:\s+Complementar)?|C[óo]digo|Constitui[çc][ãa]o|Emenda(?:\s+Constitucional)?)\b/i.test(trecho)) return leiAtual;
    const externa = resolverSiglaLei(trecho);
    return externa ?? leiAtual;
}

function interpretarMatch(tipo, m, ctx) {
    const full = m[0];
    const lei = extrairLeiDoTrecho(full, ctx.lei);

    // Identifica artigos explicitamente citados no trecho
    const mArt = full.match(/\bart(?:igo)?s?\.?\s*(\d{1,4}(?:\s*[º°o])?(?:-[A-Za-z])?(?:(?:\s*,\s*|\s+(?:e|ou|a)\s+)\d{1,4}(?:\s*[º°o])?(?:-[A-Za-z])?)*)/i);
    const arts = mArt ? expandirNumeros(mArt[1], true) : [ctx.art];
    const citouOutroArt = !!mArt;

    if (tipo === 'alinea') {
        const alineas = expandirAlineas(m[1]);
        const inc = m[2] ? m[2].toUpperCase() : (m[3] ? ctx.inc : null);
        if (!inc || !alineas.length) return [];

        const parInfo = resolverParagrafoDoMatch(m, 4, ctx, citouOutroArt);
        const alvos = [];
        for (const art of arts) {
            for (const par of parInfo.pars) {
                for (const al of alineas) {
                    const alvo = { lei, art, inc, al };
                    if (parInfo.caput) alvo.caput = true;
                    if (par) alvo.par = par;
                    if (parInfo.implicito) alvo.parImplicito = true;
                    alvos.push(alvo);
                }
            }
        }
        return alvos;
    }

    if (tipo === 'inciso') {
        const incisos = expandirRomanos(m[1]);
        if (!incisos.length) return [];
        const parInfo = resolverParagrafoDoMatch(m, 2, ctx, citouOutroArt);
        const alvos = [];
        for (const art of arts) {
            for (const par of parInfo.pars) {
                for (const inc of incisos) {
                    const alvo = { lei, art, inc };
                    if (parInfo.caput) alvo.caput = true;
                    if (par) alvo.par = par;
                    if (parInfo.implicito) alvo.parImplicito = true;
                    alvos.push(alvo);
                }
            }
        }
        return alvos;
    }

    if (tipo === 'paragrafo') {
        const pars = m[1] ? expandirNumeros(m[1], true) : ['pu'];
        if (!pars.length) return [];
        const alvos = [];
        for (const art of arts) {
            for (const par of pars) {
                alvos.push({ lei, art, par });
            }
        }
        return alvos;
    }

    if (tipo === 'caput') {
        return arts.map(art => ({ lei, art, caput: true }));
    }

    if (tipo === 'anterior') {
        const qual = m[1].toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        if (qual === 'artigo') {
            if (ctx.artAnterior) return [{ lei: ctx.lei, art: ctx.artAnterior }];
            const n = parseInt(ctx.art, 10);
            return n > 1 ? [{ lei: ctx.lei, art: String(n - 1) }] : [];
        }
        if (qual === 'paragrafo') {
            const p = parseInt(ctx.par, 10);
            return p > 1 ? [{ lei: ctx.lei, art: ctx.art, par: String(p - 1) }] : [];
        }
        if (qual === 'inciso') {
            const n = ctx.inc ? romanoParaInt(ctx.inc) : 0;
            if (n <= 1) return [];
            const alvo = { lei: ctx.lei, art: ctx.art, inc: intParaRomano(n - 1) };
            if (ctx.par) alvo.par = ctx.par;
            else alvo.caput = true;
            return [alvo];
        }
        if (qual === 'alinea') {
            if (!ctx.al || !ctx.inc || ctx.al.length !== 1) return [];
            const code = ctx.al.charCodeAt(0);
            if (code <= 97) return [];
            const alvo = { lei: ctx.lei, art: ctx.art, inc: ctx.inc, al: String.fromCharCode(code - 1) };
            if (ctx.par) alvo.par = ctx.par;
            else alvo.caput = true;
            return [alvo];
        }
        return [];
    }

    if (tipo === 'artigo_direto') {
        const parStr = m[2];
        const parUnico = m[3];
        const inc = m[4] ? m[4].toUpperCase() : null;
        const al = (m[5] || m[6] || m[7] || '').toLowerCase() || null;
        // Só usa esta regra se realmente capturou algum subdispositivo (§, inciso ou alínea)
        if (!parStr && !parUnico && !inc && !al) return [];
        const art = expandirNumeros(m[1], true)[0];
        if (!art) return [];
        const alvo = { lei, art };
        if (parUnico) alvo.par = 'pu';
        else if (parStr) alvo.par = expandirNumeros(parStr, true)[0];
        else if (inc || al) alvo.caput = true;
        if (inc) alvo.inc = inc;
        if (al) alvo.al = al;
        return [alvo];
    }

    if (tipo === 'artigo') {
        const lista = expandirNumeros(m[1], true);
        return lista.map(art => ({ lei, art }));
    }

    return [];
}

/**
 * Resolve o componente de parágrafo/caput capturado por PAR_OU_CAPUT a partir do índice `idx`.
 * Grupos de PAR_OU_CAPUT: [idx]=do caput, [idx+1]=deste caput, [idx+2]=§§/parágrafo único, [idx+3]=deste parágrafo.
 */
function resolverParagrafoDoMatch(m, idx, ctx, citouOutroArt) {
    const doCaput = m[idx];
    const desteCaput = m[idx + 1];
    const parExplicito = m[idx + 2];
    const destePar = m[idx + 3];

    if (doCaput || desteCaput) {
        return { caput: true, pars: [null], implicito: false };
    }
    if (parExplicito) {
        if (/par[áa]grafo\s+[úu]nico/i.test(parExplicito)) {
            return { caput: false, pars: ['pu'], implicito: false };
        }
        const nums = expandirNumeros(parExplicito, true);
        return { caput: false, pars: nums.length ? nums : [null], implicito: false };
    }
    if (destePar) {
        return { caput: false, pars: [ctx.par ?? null], implicito: false };
    }
    // Sem menção explícita a § nem caput: se estamos dentro de um §, tenta o § atual primeiro e,
    // se não existir nele (ex.: CTN art. 9º § 1º citando "inciso IV"), cai para o caput.
    if (!citouOutroArt && ctx.par) {
        return { caput: false, pars: [ctx.par], implicito: true };
    }
    return { caput: true, pars: [null], implicito: false };
}

/**
 * Dado uma lista de textos (ou elementos) dos <p> diretos de um artigo e um alvo estruturado,
 * devolve os índices dos <p> que compõem o alvo e um índice opcional de contexto (ex: inciso pai de uma alínea).
 *
 * @param {string[]} textosParagrafos Textos dos <p> diretos de `.corpo`
 * @param {{ caput?: boolean, par?: string, inc?: string, al?: string }} alvo
 * @returns {{ indices: number[], contexto?: number[] }}
 */
export function localizarDispositivoIndices(textosParagrafos, alvo) {
    const total = textosParagrafos.length;
    if (!total) return { indices: [] };

    // Artigo inteiro
    if (!alvo.caput && !alvo.par && !alvo.inc && !alvo.al) {
        return { indices: Array.from({ length: total }, (_, i) => i) };
    }

    const tipos = textosParagrafos.map(classificarTextoParagrafo);

    // Só o caput (sem inciso nem alínea)
    if (alvo.caput && !alvo.par && !alvo.inc && !alvo.al) {
        return { indices: [0] };
    }

    let ini = 0;
    let fim = total;
    const contexto = [];

    // Sem parágrafo → incisos/alíneas do caput (antes do primeiro §)
    if (!alvo.par) {
        const primeiroPar = tipos.findIndex(t => t.nivel === 1);
        if (primeiroPar >= 0) fim = primeiroPar;
    }

    const passos = [
        ['par', alvo.par],
        ['inc', alvo.inc],
        ['al', alvo.al],
    ];

    for (const [chave, valor] of passos) {
        if (!valor) continue;
        const nivel = NIVEL[chave];
        let achou = -1;
        for (let i = ini; i < fim; i++) {
            if (tipos[i].nivel === nivel && tipos[i].num === valor) {
                achou = i;
                break;
            }
        }
        if (achou < 0) {
            // Se o parágrafo era implícito (ex.: "inciso IV" dentro de § 1º que não tem incisos), tenta no caput.
            if (chave === 'inc' && alvo.par && alvo.parImplicito) {
                return localizarDispositivoIndices(textosParagrafos, { ...alvo, par: undefined, parImplicito: false, caput: true });
            }
            return { indices: [] };
        }

        // Se ainda vamos descer mais um nível (ex: achamos o inciso mas queremos uma alínea dentro dele),
        // guardamos a linha de cabeçalho do pai como contexto visual.
        if ((chave === 'par' && (alvo.inc || alvo.al)) || (chave === 'inc' && alvo.al)) {
            contexto.push(achou);
        }

        ini = achou;
        let prox = achou + 1;
        while (prox < fim && !(tipos[prox].nivel >= 1 && tipos[prox].nivel <= nivel)) prox++;
        fim = prox;
    }

    const indices = [];
    for (let i = ini; i < fim; i++) indices.push(i);
    return { indices, contexto };
}

/** Formata um rótulo amigável para o cabeçalho do popover/modal. */
export function rotuloAlvos(alvos, siglaLeiPadrao = '') {
    if (!alvos.length) return siglaLeiPadrao;
    const primeiro = alvos[0];
    const arts = [...new Set(alvos.map(a => a.art))];
    const baseArt = arts.length === 1 ? `Art. ${arts[0]}` : `Arts. ${arts.join(', ')}`;

    const pars = [...new Set(alvos.map(a => a.par).filter(Boolean))];
    const incs = [...new Set(alvos.map(a => a.inc).filter(Boolean))];
    const als = [...new Set(alvos.map(a => a.al).filter(Boolean))];

    const partes = [baseArt];
    if (pars.length === 1) {
        partes.push(pars[0] === 'pu' ? 'parágrafo único' : `§ ${pars[0]}${Number(pars[0]) <= 9 ? 'º' : ''}`);
    } else if (pars.length > 1) {
        partes.push(`§§ ${pars.map(p => (p === 'pu' ? 'único' : p + (Number(p) <= 9 ? 'º' : ''))).join(', ')}`);
    } else if (primeiro.caput && !incs.length && !als.length) {
        partes.push('caput');
    }

    if (incs.length === 1) partes.push(`inciso ${incs[0]}`);
    else if (incs.length > 1) partes.push(`incisos ${incs.join(', ')}`);

    if (als.length === 1) partes.push(`alínea "${als[0]}"`);
    else if (als.length > 1) partes.push(`alíneas ${als.map(a => `"${a}"`).join(', ')}`);

    return siglaLeiPadrao ? `${siglaLeiPadrao} · ${partes.join(', ')}` : partes.join(', ');
}
