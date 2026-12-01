// Leva o diálogo do artigo ao dispositivo citado ("§ 1º, a", "II, b", "parágrafo único") e o destaca.
// O artigo chega como uma sequência plana de <p>: "§ 1º …", "I - …", "a) …", em ordem.

const NIVEL = { par: 1, inc: 2, al: 3 };

/** Nível e número do <p>: § (1), inciso (2), alínea (3), ou 0 (caput, notas de redação, itens). */
function classificar(p) {
    const t = p.textContent.trim();
    let m;
    if ((m = t.match(/^§\s*(\d+)/))) return { nivel: 1, num: m[1] };
    if (/^par[áa]grafo\s+[úu]nico/i.test(t)) return { nivel: 1, num: 'pu' };
    if ((m = t.match(/^([IVXLC]+)\s*[-–—.]/))) return { nivel: 2, num: m[1] };
    if ((m = t.match(/^([a-z])\s*\)/))) return { nivel: 3, num: m[1] };
    return { nivel: 0, num: null };
}

/** "§1º, a" → {par: '1', al: 'a'}; ", III" → {inc: 'III'}; "p.u." → {par: 'pu'}. */
export function lerDispositivo(resto) {
    let s = String(resto ?? '').trim();
    const alvo = {};
    let m;
    if ((m = s.match(/§\s*(\d+)/))) { alvo.par = m[1]; s = s.replace(m[0], ' '); }
    else if ((m = s.match(/par[áa]grafo\s+[úu]nico|\bp\.\s*[úu]\.?|§\s*[úu]nico/i))) { alvo.par = 'pu'; s = s.replace(m[0], ' '); }
    if ((m = s.match(/(?:^|[\s,])(?:inc(?:iso|\.)?\s*)?([IVXLC]+)(?=$|[\s,.;)])/))) { alvo.inc = m[1]; s = s.replace(m[1], ' '); }
    if ((m = s.match(/(?:^|[\s,])(?:al[íi]nea\s*|al\.\s*)?["“']?([a-z])["”']?\)?(?=$|[\s,.;])/))) alvo.al = m[1];
    return alvo;
}

/** Os <p> diretos de `corpo` que formam o dispositivo citado; [] se não achou (ou se a citação é o artigo todo). */
export function paragrafosDoDispositivo(corpo, resto) {
    const alvo = lerDispositivo(resto);
    if (!alvo.par && !alvo.inc && !alvo.al) return [];
    const ps = [...corpo.querySelectorAll(':scope > p')];
    const tipos = ps.map(classificar);
    let ini = 0;
    let fim = ps.length;
    // Sem parágrafo, os incisos/alíneas são os do caput: antes do primeiro §.
    if (!alvo.par) { const i = tipos.findIndex((t) => t.nivel === 1); if (i >= 0) fim = i; }

    for (const chave of ['par', 'inc', 'al']) {
        if (!alvo[chave]) continue;
        const nivel = NIVEL[chave];
        let achou = -1;
        for (let i = ini; i < fim; i++) {
            if (tipos[i].nivel === nivel && tipos[i].num === alvo[chave]) { achou = i; break; }
        }
        if (achou < 0) return [];
        ini = achou;
        let prox = achou + 1;
        while (prox < fim && !(tipos[prox].nivel >= 1 && tipos[prox].nivel <= nivel)) prox++;
        fim = prox;
    }
    return ps.slice(ini, fim);
}

/** Marca os <p> do dispositivo com .citado e rola até ele. Devolve true se achou. */
export function destacarDispositivo(corpo, resto) {
    const ps = paragrafosDoDispositivo(corpo, resto);
    if (!ps.length) return false;
    ps.forEach((p) => p.classList.add('citado'));
    ps[0].scrollIntoView({ block: 'center' });
    return true;
}
