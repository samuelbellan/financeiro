// Aba "Onde erro" do capítulo: flashcards gerados (Gemini) das questões que o aluno errou neste
// assunto. Lista agrupada por questão (editar, suspender, excluir, ver a questão) e modo Treinar, que
// usa a fila e a revisão dos flashcards (FSRS) com o deck do capítulo. Cards Certo/Errado pedem a
// resposta antes de virar; os outros só viram.
import './onde-erro.css';
import { api, avisar, el } from './util.js';

const PAPEIS = { armadilha: 'Onde errei', nucleo: 'Núcleo', distratora: 'Pegadinha', ideia: 'Regra' };
const NOTAS = [[1, 'Errei'], [2, 'Difícil'], [3, 'Bom'], [4, 'Fácil']];

const esc = t => String(t ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
/** Texto do Gemini: só **negrito** e quebras de linha. */
const rico = t => esc(t).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>').replace(/\n/g, '<br>');
const html = (tag, attrs, conteudo) => { const e = el(tag, attrs); e.innerHTML = conteudo; return e; };

/** opc: { urls: { ondeErro, ondeErroGerar, ondeErroCard, fcFila, fcRevisar, fcSuspender, refazer }, conta } */
export function montarOndeErro(painel, opc) {
    const { urls } = opc;
    let d = null;           // resposta de urls.ondeErro
    let treino = null;      // { fila, feitos, total, atual, fase, inicio, acertou }
    let gerando = false;

    const contar = () => {
        if (!opc.conta || !d) return;
        opc.conta.textContent = d.hoje;
        opc.conta.hidden = !d.hoje;
    };

    async function carregar() {
        const r = await api(urls.ondeErro);
        if (!r) { painel.replaceChildren(el('p', { class: 'oe-vazio' }, 'Não consegui carregar os cards. Tente de novo.')); return; }
        d = r;
        contar();
        desenhar();
    }

    async function gerar() {
        if (gerando) return;
        gerando = true;
        let criados = 0;
        desenhar(`Gerando cards com o Gemini… (${d.pendentes} ${d.pendentes === 1 ? 'questão' : 'questões'})`);
        try {
            for (;;) {
                const r = await api(urls.ondeErroGerar, { method: 'POST' });
                if (!r) break;
                criados += r.resultado.criados;
                d = r;
                contar();
                if (!d.pendentes) break;
                if (!r.resultado.questoes) {
                    // Já estão sendo geradas em segundo plano (questão errada agora há pouco): espera e confere.
                    if (r.resultado.ocupadas) { await new Promise(ok => setTimeout(ok, 3000)); continue; }
                    avisar('O Gemini não respondeu agora. Tente de novo em alguns minutos.');
                    break;
                }
                desenhar(`Gerando cards com o Gemini… ${criados} criados, faltam ${d.pendentes} ${d.pendentes === 1 ? 'questão' : 'questões'}`);
            }
        } finally {
            gerando = false;
            desenhar();
            if (criados) avisar(`${criados} ${criados === 1 ? 'card criado' : 'cards criados'}.`, 'ok');
        }
    }

    // ---------------------------------------------------------------- lista
    function desenhar(progresso = null) {
        if (treino) return desenharTreino();
        const topo = el('div', { class: 'oe-topo' });
        const info = el('p', { class: 'oe-info' });
        info.innerHTML = d.total
            ? `<b>${d.hoje}</b> para hoje · ${d.total} ${d.total === 1 ? 'card' : 'cards'} de ${d.questoes} ${d.questoes === 1 ? 'questão errada' : 'questões erradas'}`
            : `${d.questoes} ${d.questoes === 1 ? 'questão errada' : 'questões erradas'} neste assunto`;
        topo.append(info);
        if (d.hoje) {
            const b = el('button', { type: 'button', class: 'btn main' }, `▶ Treinar (${d.hoje})`);
            b.addEventListener('click', () => treinar(false));
            topo.append(b);
        } else if (d.total) {
            const b = el('button', { type: 'button', class: 'btn' }, '↻ Treinar todos de novo');
            b.title = 'Nada para hoje: repassar todos os cards (as notas contam na agenda)';
            b.addEventListener('click', () => treinar(true));
            topo.append(b);
        }
        const partes = [topo];

        if (progresso) {
            partes.push(el('p', { class: 'oe-gerando', role: 'status' }, progresso));
        } else if (d.pendentes) {
            const aviso = el('div', { class: 'oe-pendentes' },
                el('span', {}, `${d.pendentes} ${d.pendentes === 1 ? 'questão errada ainda sem cards' : 'questões erradas ainda sem cards'}.`));
            const b = el('button', { type: 'button', class: 'btn' + (d.total ? '' : ' main') }, '✨ Gerar cards');
            b.addEventListener('click', gerar);
            aviso.append(b);
            partes.push(aviso);
        }

        // Capítulos do diário de erros vinculados a este (teoria): as questões deles entram aqui.
        const vinc = el('div', { class: 'oe-vinculos' });
        const bV = el('button', { type: 'button', class: 'btn mini' + (d.vinculados.length || d.questoes ? ' fantasma' : ' main') }, '🔗 Vincular capítulos do diário');
        bV.addEventListener('click', abrirVinculos);
        if (d.vinculados.length) {
            vinc.append(el('span', {}, `Junta ${d.vinculados.length} ${d.vinculados.length === 1 ? 'capítulo' : 'capítulos'} do diário de erros: `),
                el('span', { class: 'oe-vinc-nomes' }, d.vinculados.map(v => v.titulo).join(' · ')));
            bV.textContent = '🔗 Vínculos';
        } else if (!d.questoes) {
            vinc.append(el('span', {}, 'As questões deste assunto estão nos capítulos do diário de erros. Vincule-os a este capítulo para treinar aqui.'));
        }
        vinc.append(bV);
        partes.push(vinc);

        if (!d.total && !d.pendentes && !progresso && d.questoes === 0 && d.vinculados.length) {
            partes.push(el('p', { class: 'oe-vazio' }, 'Nenhuma questão errada nos capítulos vinculados ainda.'));
        } else if (!d.total && !d.pendentes && !progresso && d.questoes === 0) {
            // só o aviso dos vínculos
        } else if (!d.total && !d.pendentes && !progresso) {
            partes.push(el('p', { class: 'oe-vazio' }, 'Nenhuma questão errada neste assunto ainda. Quando você errar uma, ela vira card aqui.'));
        }

        const grupos = new Map();
        for (const c of d.cards) {
            const k = c.questao_id ?? 0;
            if (!grupos.has(k)) grupos.set(k, []);
            grupos.get(k).push(c);
        }
        let n = 0;
        for (const [qid, cards] of grupos) {
            n++;
            const g = el('section', { class: 'oe-grupo' });
            const deOutro = cards[0].capitulo && d.vinculados.some(v => v.titulo === cards[0].capitulo);
            const cab = el('div', { class: 'oe-grupo-cab' }, el('span', {}, `Questão ${n}` + (deOutro ? ` · ${cards[0].capitulo}` : '')));
            if (qid && urls.refazer) {
                cab.append(el('a', { href: `${urls.refazer}?ids=${qid}&situacao=todas&iniciar=1`, title: 'Abrir a questão original' }, 'ver questão ↗'));
            }
            g.append(cab);
            cards.forEach(c => g.append(linhaCard(c)));
            partes.push(g);
        }
        painel.replaceChildren(...partes);
    }

    function linhaCard(c) {
        const li = el('article', { class: 'oe-card' + (c.suspenso ? ' suspenso' : ''), 'data-papel': c.papel ?? '' });
        const chips = el('div', { class: 'oe-chips' }, el('span', { class: 'oe-chip' }, PAPEIS[c.papel] ?? 'Card'));
        if (c.letra) chips.append(el('span', { class: 'oe-chip leve' }, `alt. ${c.letra}`));
        if (c.suspenso) chips.append(el('span', { class: 'oe-chip leve' }, 'suspenso'));
        else if (c.hoje) chips.append(el('span', { class: 'oe-chip hoje' }, 'hoje'));
        const det = el('details');
        det.append(html('summary', {}, rico(c.frente)));
        det.append(html('p', { class: 'oe-resp' }, `<b>${esc(c.resposta)}</b>`));
        det.append(html('p', { class: 'oe-verso' }, rico(c.verso)));
        if (c.dica) det.append(html('p', { class: 'oe-dica' }, '💡 ' + rico(c.dica)));
        const acoes = el('div', { class: 'oe-acoes' });
        const bEd = el('button', { type: 'button', class: 'btn mini fantasma' }, '✎ Editar');
        bEd.addEventListener('click', () => li.replaceWith(formCard(c)));
        const bSu = el('button', { type: 'button', class: 'btn mini fantasma' }, c.suspenso ? '▶ Reativar' : '⏸ Suspender');
        bSu.addEventListener('click', async () => {
            const r = await api(urls.fcSuspender, { method: 'POST', body: { card_id: c.id, suspended: !c.suspenso } });
            if (r) carregar();
        });
        const bEx = el('button', { type: 'button', class: 'btn mini fantasma perigo' }, '🗑 Excluir');
        bEx.addEventListener('click', async () => {
            if (!confirm('Excluir este card? O histórico de revisões dele também some.')) return;
            const r = await api(cardUrl(c.id), { method: 'DELETE' });
            if (r) carregar();
        });
        acoes.append(bEd, bSu, bEx);
        det.append(acoes);
        li.append(chips, det);
        return li;
    }

    const cardUrl = id => urls.ondeErroCard.replace(/\/0$/, `/${id}`);

    function formCard(c) {
        const f = el('form', { class: 'oe-card oe-form' });
        const campo = (nome, rotulo, valor, linhas) => {
            const t = el('textarea', { name: nome, rows: linhas });
            t.value = valor ?? '';
            return el('label', {}, el('span', {}, rotulo), t);
        };
        f.append(
            campo('frente', 'Frente', c.frente, 3),
            campo('resposta', 'Resposta (Certo, Errado ou curta)', c.resposta, 1),
            campo('verso', 'Explicação', c.verso, 4),
            campo('dica', 'Dica (opcional)', c.dica, 1),
        );
        const salvar = el('button', { type: 'submit', class: 'btn main mini' }, 'Salvar');
        const cancelar = el('button', { type: 'button', class: 'btn mini fantasma' }, 'Cancelar');
        cancelar.addEventListener('click', () => f.replaceWith(linhaCard(c)));
        f.append(el('div', { class: 'oe-acoes' }, salvar, cancelar));
        f.addEventListener('submit', async e => {
            e.preventDefault();
            const corpo = Object.fromEntries(new FormData(f));
            salvar.disabled = true;
            const r = await api(cardUrl(c.id), { method: 'PATCH', body: corpo });
            salvar.disabled = false;
            if (!r) return;
            Object.assign(c, r.card);
            f.replaceWith(linhaCard(c));
        });
        return f;
    }

    // ---------------------------------------------------------------- vínculos
    async function abrirVinculos() {
        const r = await api(urls.ondeErroVinculos);
        if (!r) return;
        const lista = r.candidatos;
        const caixa = el('div', { class: 'oe-vinc-caixa' });
        const topo = el('div', { class: 'oe-topo' }, el('p', { class: 'oe-info' },
            'Marque os capítulos do diário de erros que são deste assunto. As questões deles passam a virar cards aqui.'));
        const busca = el('input', { type: 'search', class: 'oe-vinc-busca', placeholder: 'Filtrar por nome…' });
        const ul = el('ul', { class: 'oe-vinc-lista' });
        const linhas = lista.map(c => {
            const cb = el('input', { type: 'checkbox', value: c.id });
            cb.checked = c.vinculado;
            const info = el('small', {}, `${c.questoes} ${c.questoes === 1 ? 'questão' : 'questões'} · ${c.erradas} erradas no TEC`);
            const li = el('li', { class: c.sugerido ? 'sugerido' : '' }, el('label', {}, cb, el('span', {}, c.titulo, ' ',
                c.sugerido ? el('em', { class: 'oe-chip hoje' }, 'sugerido') : '',
                c.vinculado_a ? el('em', { class: 'oe-chip leve', title: 'Marcar aqui tira de lá' }, `em: ${c.vinculado_a}`) : '', el('br'), info)));
            ul.append(li);
            return { c, cb, li };
        });
        busca.addEventListener('input', () => {
            const t = busca.value.trim().toLowerCase();
            linhas.forEach(({ c, li }) => { li.hidden = !!t && !c.titulo.toLowerCase().includes(t); });
        });
        const nSug = lista.filter(c => c.sugerido).length;
        const bSug = el('button', { type: 'button', class: 'btn mini' }, `Marcar os ${nSug} sugeridos`);
        bSug.disabled = !nSug;
        bSug.addEventListener('click', () => linhas.forEach(({ c, cb }) => { if (c.sugerido) cb.checked = true; }));
        const salvar = el('button', { type: 'button', class: 'btn main mini' }, 'Salvar vínculos');
        const cancelar = el('button', { type: 'button', class: 'btn mini fantasma' }, 'Cancelar');
        cancelar.addEventListener('click', () => desenhar());
        salvar.addEventListener('click', async () => {
            salvar.disabled = true;
            const ids = linhas.filter(({ cb }) => cb.checked).map(({ c }) => c.id);
            const novo = await api(urls.ondeErroVinculos, { method: 'PUT', body: { ids } });
            salvar.disabled = false;
            if (!novo) return;
            d = novo;
            contar();
            desenhar();
            avisar(`${d.vinculados.length} ${d.vinculados.length === 1 ? 'capítulo vinculado' : 'capítulos vinculados'}.`, 'ok');
        });
        caixa.append(topo, el('div', { class: 'oe-acoes' }, busca, bSug), lista.length ? ul : el('p', { class: 'oe-vazio' }, 'Nenhum capítulo do diário com questões neste livro.'),
            el('div', { class: 'oe-acoes' }, salvar, cancelar));
        painel.replaceChildren(caixa);
    }

    // ---------------------------------------------------------------- treino
    async function treinar(todos) {
        let fila;
        if (todos) {
            fila = d.cards.filter(c => !c.suspenso).map(c => ({ ...c, previews: null }));
        } else {
            const r = await api(`${urls.fcFila}?deck_ids=${d.deck_ids.join(',')}&limit=100`);
            if (!r) return;
            fila = r.cards;
        }
        if (!fila.length) { avisar('Nada para treinar agora.', 'ok'); return; }
        treino = { fila, feitos: 0, total: fila.length, atual: null, fase: 'frente' };
        proximo();
        painel.scrollIntoView({ block: 'start' });
    }

    function proximo() {
        treino.atual = treino.fila.shift() ?? null;
        treino.fase = 'frente';
        treino.acertou = null;
        treino.inicio = performance.now();
        treino.dica = false;
        desenharTreino();
    }

    function sair() {
        treino = null;
        window.removeEventListener('keydown', teclas, true);
        carregar();
    }

    function responder(letra) {
        const c = treino.atual;
        treino.acertou = (letra === 'C') === (c.resposta === 'Certo');
        treino.fase = 'verso';
        desenharTreino();
    }

    async function avaliar(nota) {
        const c = treino.atual;
        if (treino.enviando) return;
        treino.enviando = true;
        const r = await api(urls.fcRevisar, { method: 'POST', body: { card_id: c.id, rating: nota, duration_ms: Math.min(600000, Math.round(performance.now() - treino.inicio)) } });
        treino.enviando = false;
        if (!r) return;
        if (r.requeue) treino.fila.push({ ...c, previews: r.previews });
        else treino.feitos++;
        proximo();
    }

    function teclas(e) {
        if (!treino || e.target.closest('input, textarea') || e.ctrlKey || e.metaKey || e.altKey) return;
        if (!document.querySelector('.livro-pagina.aba-onde-erro')) return;
        const c = treino.atual;
        const tratar = () => { e.preventDefault(); e.stopPropagation(); };
        if (!c) { if (e.key === 'Escape' || e.key === 'Enter') { tratar(); sair(); } return; }
        if (e.key === 'Escape') { tratar(); sair(); return; }
        if (treino.fase === 'frente') {
            if (c.tipo === 'certo_errado' && (e.key === 'c' || e.key === 'C')) { tratar(); responder('C'); }
            else if (c.tipo === 'certo_errado' && (e.key === 'e' || e.key === 'E')) { tratar(); responder('E'); }
            else if (c.tipo !== 'certo_errado' && (e.key === ' ' || e.key === 'Enter')) { tratar(); treino.fase = 'verso'; desenharTreino(); }
        } else if (['1', '2', '3', '4'].includes(e.key)) {
            tratar();
            if (treino.acertou === false && e.key !== '1') return; // errou: só "Errei"
            avaliar(+e.key);
        }
    }

    function desenharTreino() {
        // Captura na janela: o treino responde antes dos atalhos do livro.
        window.removeEventListener('keydown', teclas, true);
        window.addEventListener('keydown', teclas, true);
        const c = treino.atual;
        const barra = el('div', { class: 'oe-topo' },
            el('p', { class: 'oe-info' }, c ? `${treino.feitos + 1} de ${treino.feitos + treino.fila.length + 1}` : 'Treino concluído'));
        const bSair = el('button', { type: 'button', class: 'btn mini fantasma' }, '✕ Sair do treino');
        bSair.addEventListener('click', sair);
        barra.append(bSair);

        if (!c) {
            const fim = el('div', { class: 'oe-treino oe-fim' },
                el('p', {}, `✓ ${treino.feitos} ${treino.feitos === 1 ? 'card revisado' : 'cards revisados'}. Os próximos voltam no dia marcado.`));
            const b = el('button', { type: 'button', class: 'btn main' }, 'Voltar à lista');
            b.addEventListener('click', sair);
            fim.append(b);
            painel.replaceChildren(barra, fim);
            return;
        }

        const cartao = el('div', { class: 'oe-treino', 'data-papel': c.papel ?? '' });
        cartao.append(el('span', { class: 'oe-chip' }, PAPEIS[c.papel] ?? 'Card'));
        cartao.append(html('p', { class: 'oe-frente' }, rico(c.frente)));
        const ce = c.tipo === 'certo_errado';

        if (treino.fase === 'frente') {
            if (c.dica) {
                if (treino.dica) cartao.append(html('p', { class: 'oe-dica' }, '💡 ' + rico(c.dica)));
                else {
                    const bD = el('button', { type: 'button', class: 'btn mini fantasma' }, '💡 Dica');
                    bD.addEventListener('click', () => { treino.dica = true; desenharTreino(); });
                    cartao.append(bD);
                }
            }
            const acoes = el('div', { class: 'oe-respostas' });
            if (ce) {
                for (const [l, t] of [['C', 'Certo'], ['E', 'Errado']]) {
                    const b = el('button', { type: 'button', class: 'btn grande', title: `Atalho: ${l}` }, t);
                    b.addEventListener('click', () => responder(l));
                    acoes.append(b);
                }
            } else {
                const b = el('button', { type: 'button', class: 'btn main grande', title: 'Atalho: espaço' }, 'Mostrar resposta');
                b.addEventListener('click', () => { treino.fase = 'verso'; desenharTreino(); });
                acoes.append(b);
            }
            cartao.append(acoes);
        } else {
            const res = el('div', { class: 'oe-resultado' + (treino.acertou === true ? ' certo' : treino.acertou === false ? ' errado' : '') });
            res.innerHTML = (treino.acertou === null ? '' : treino.acertou ? '✓ Acertou · ' : '✗ Errou · ') + `<b>${esc(c.resposta)}</b>`;
            cartao.append(res, html('p', { class: 'oe-verso' }, rico(c.verso)));
            const sugerida = treino.acertou === false ? 1 : treino.acertou === true ? 3 : null;
            const notas = el('div', { class: 'oe-notas' });
            for (const [n, t] of NOTAS) {
                if (treino.acertou === false && n > 1) continue; // errou: só "Errei"
                const b = el('button', { type: 'button', class: `btn oe-nota n${n}` + (n === sugerida ? ' sugerida' : ''), title: `Atalho: ${n}` },
                    el('span', {}, t));
                if (c.previews?.[n]) b.append(el('small', {}, c.previews[n]));
                b.addEventListener('click', () => avaliar(n));
                notas.append(b);
            }
            cartao.append(notas);
            if (c.questao_id && urls.refazer) {
                cartao.append(el('a', { class: 'oe-ver', href: `${urls.refazer}?ids=${c.questao_id}&situacao=todas&iniciar=1`, target: '_blank' }, 'ver a questão original ↗'));
            }
        }
        painel.replaceChildren(barra, cartao);
    }

    painel.replaceChildren(el('p', { class: 'oe-vazio' }, 'Carregando…'));
    carregar();
}
