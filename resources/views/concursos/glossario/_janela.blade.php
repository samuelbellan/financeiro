{{--
    Botão "📖 Glossário" na barra da questão (refazer/rodada) e a janela dele: os termos ligados a esta
    questão e os do mesmo assunto, e um formulário para anotar um termo/sigla novo ligado a ela.
    Fica à parte do refazer: só escuta "questao:mostrada" (window.questaoAtual) e põe o botão na barra.
--}}
<style>
    .glo-dlg { width: min(640px, 94vw); max-height: 88vh; border: 1px solid var(--line); border-radius: 14px; padding: 0; background: var(--card); color: var(--ink); }
    .glo-dlg::backdrop { background: rgba(0,0,0,.35); }
    .glo-dlg .glo-cab { display: flex; align-items: center; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--line); position: sticky; top: 0; background: var(--card); }
    .glo-dlg .glo-cab b { flex: 1; font-size: 16px; }
    .glo-dlg .glo-cab small { display: block; font-weight: 400; color: var(--muted); font-size: 12.5px; }
    .glo-dlg .glo-corpo { padding: 12px 16px 16px; }
    .glo-lista { display: grid; gap: 8px; margin-bottom: 14px; }
    .glo-lista .it { border: 1px solid var(--line); border-radius: 10px; padding: 8px 10px; font-size: 14px; line-height: 1.45; }
    .glo-lista .it.desta { border-left: 3px solid var(--accent); }
    .glo-lista .it b { font-size: 14.5px; }
    .glo-lista .it .sig { color: var(--accent); font-weight: 800; margin-right: 4px; }
    .glo-lista .it p { margin: 3px 0 0; white-space: pre-line; }
    .glo-lista .it p i { font-style: normal; font-weight: 700; color: var(--muted); font-size: 12px; }
    .glo-lista .vazio { color: var(--muted); font-size: 14px; }
    .glo-form { display: grid; grid-template-columns: 1fr 160px; gap: 8px; }
    .glo-form h3 { grid-column: 1 / -1; margin: 0; font-size: 14px; }
    .glo-form .larga { grid-column: 1 / -1; }
    .glo-form label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 2px; }
    .glo-form input, .glo-form textarea { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14px; }
    .glo-form textarea { min-height: 52px; resize: vertical; }
    .glo-form .fim { grid-column: 1 / -1; display: flex; gap: 8px; align-items: center; }
    .glo-form .fim span { color: var(--muted); font-size: 13px; }
    [data-glo-botao] .selo { margin-left: 4px; font-size: 11px; font-weight: 700; background: var(--accent); color: #fff; border-radius: 99px; padding: 0 6px; }
    @media (max-width: 560px) { .glo-form { grid-template-columns: 1fr; } }
</style>
<dialog class="glo-dlg" data-glo-dlg aria-labelledby="glo-titulo">
    <div class="glo-cab">
        <b id="glo-titulo">📖 Glossário<small data-glo-assunto></small></b>
        <a class="btn mini" data-glo-pagina target="_blank" rel="noopener">Abrir o glossário ↗</a>
        <button type="button" class="btn mini" data-glo-fechar aria-label="Fechar">✕</button>
    </div>
    <div class="glo-corpo">
        <div class="glo-lista" data-glo-lista></div>
        <form class="glo-form" data-glo-form>
            <h3>Termo ou sigla que eu não conhecia</h3>
            <div><label for="glo-termo">Termo</label><input id="glo-termo" name="termo" maxlength="200" placeholder="ex.: Lematização" autocomplete="off"></div>
            <div><label for="glo-sigla">Sigla</label><input id="glo-sigla" name="sigla" maxlength="60" placeholder="ex.: POS" autocomplete="off"></div>
            <div class="larga"><label for="glo-def">O que é</label><textarea id="glo-def" name="definicao" maxlength="5000" placeholder="a definição, nas suas palavras"></textarea></div>
            <div class="larga"><label for="glo-serve">Para que serve</label><textarea id="glo-serve" name="serve_para" maxlength="5000" placeholder="que problema resolve, onde aparece"></textarea></div>
            <div class="fim"><button class="btn main" type="submit">+ Guardar no glossário</button><span data-glo-estado></span></div>
        </form>
    </div>
</dialog>
<script>
(() => {
    const dlg = document.querySelector('[data-glo-dlg]');
    const topo = document.querySelector('[data-q-topo]');
    if (!dlg || !topo) return;
    const token = @json(csrf_token());
    const urlDa = (id) => @json(route('concursos.glossario.questao', ['questao' => '__Q__'])).replace('__Q__', id);
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const botao = Object.assign(document.createElement('button'), { type: 'button', className: 'btn mini', title: 'Termos e siglas desta questão e do assunto; anote os que você não conhecia' });
    botao.dataset.gloBotao = '';
    botao.innerHTML = '📖 Glossário<span class="selo" hidden></span>';
    (topo.querySelector('[data-meu-botao]') || topo.lastElementChild).after(botao);
    const selo = botao.querySelector('.selo');
    // Atalho para a revisão guiada aberta do caderno desta questão (some quando não há).
    const revLink = Object.assign(document.createElement('a'), { className: 'btn mini', target: '_blank', rel: 'noopener', hidden: true });
    revLink.dataset.gloRevisao = '';
    botao.after(revLink);

    let atual = null, dados = null, pedido = 0;
    async function carregar(q) {
        const meu = ++pedido;
        const r = await fetch(urlDa(q.id), { headers: { 'Accept': 'application/json' } });
        if (!r.ok) throw new Error();
        const d = await r.json();
        if (meu === pedido) { dados = d; pintar(); }
        return d;
    }
    function pintar() {
        const termos = dados?.termos ?? [];
        const desta = termos.filter(t => t.desta).length;
        selo.hidden = !desta; selo.textContent = desta;
        const rv = dados?.revisao;
        revLink.hidden = !rv;
        if (rv) { revLink.href = rv.url; revLink.textContent = `📋 Revisão guiada ${rv.progresso.feitos}/${rv.progresso.total}`; revLink.title = `Esta questão está na revisão guiada "${rv.titulo}"`; }
        dlg.querySelector('[data-glo-assunto]').textContent = dados?.assunto ?? '';
        if (dados) dlg.querySelector('[data-glo-pagina]').href = dados.pagina;
        dlg.querySelector('[data-glo-lista]').innerHTML = termos.length ? termos.map(t => `
            <div class="it${t.desta ? ' desta' : ''}" title="${t.desta ? 'Anotado nesta questão' : 'Do mesmo assunto'}">
                ${t.sigla && t.sigla.toLowerCase() !== t.termo.toLowerCase() ? `<span class="sig">${esc(t.sigla)}</span>` : ''}<b>${esc(t.termo)}</b>
                ${t.definicao ? `<p><i>O que é:</i> ${esc(t.definicao)}</p>` : ''}
                ${t.serve_para ? `<p><i>Para que serve:</i> ${esc(t.serve_para)}</p>` : ''}
            </div>`).join('') : '<div class="vazio">Nenhum termo anotado neste assunto ainda.</div>';
    }

    window.addEventListener('questao:mostrada', (e) => {
        atual = e.detail; dados = null; selo.hidden = true; revLink.hidden = true;
        if (atual?.id) carregar(atual).catch(() => {});
    });
    if (window.questaoAtual?.id) { atual = window.questaoAtual; carregar(atual).catch(() => {}); }

    botao.addEventListener('click', async () => {
        if (!atual?.id) return;
        dlg.showModal();
        if (!dados) { dlg.querySelector('[data-glo-lista]').innerHTML = '<div class="vazio">Carregando…</div>'; carregar(atual).catch(() => { dlg.querySelector('[data-glo-lista]').innerHTML = '<div class="vazio">Não consegui carregar o glossário.</div>'; }); }
        dlg.querySelector('#glo-termo').focus();
    });
    dlg.querySelector('[data-glo-fechar]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    // As teclas da questão (A–E, Enter, setas) não valem com a janela aberta.
    dlg.addEventListener('keydown', (e) => { if (e.key !== 'Escape') e.stopPropagation(); });

    const form = dlg.querySelector('[data-glo-form]');
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const estado = form.querySelector('[data-glo-estado]');
        if (!form.elements.termo.value.trim() && !form.elements.sigla.value.trim()) { estado.textContent = 'Preencha o termo ou a sigla.'; return; }
        estado.textContent = 'Salvando…';
        const q = atual;
        try {
            const corpo = new FormData(form);
            corpo.append('_token', token); corpo.append('questao_id', q.id);
            const d = dados ?? await carregar(q);
            const r = await fetch(d.criar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw new Error();
            form.reset();
            estado.textContent = 'Guardado ✓';
            if (atual === q) await carregar(q);
            form.elements.termo.focus();
        } catch (err) { estado.textContent = 'Não consegui salvar.'; }
    });
})();
</script>
