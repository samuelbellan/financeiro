{{--
    Fim da bateria → "Revisar o resumo": registra as erradas (pedido "verificar") junto com as marcadas
    "📌 Faltou no resumo" e mostra o prompt para colar no Antigravity (skill revisar-resumo).
    Quem inclui preenche data-erradas e data-questoes (JSON com ids) no botão [data-revisar-resumo].
--}}
<style>
    .revisar-resumo { margin-top: 14px; padding: 12px 14px; border: 1px dashed var(--line); border-radius: 12px; font-size: 14px; }
    .revisar-resumo p { margin: 0 0 8px; color: var(--muted); }
    .revisar-resumo textarea { width: 100%; min-height: 74px; box-sizing: border-box; font: inherit; font-size: 13px; padding: 8px; border: 1px solid var(--line); border-radius: 8px; background: var(--bg, transparent); color: var(--ink); resize: vertical; }
    .revisar-resumo .linha { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 8px; }
</style>
<div class="revisar-resumo" data-revisar-resumo-box>
    <p>Mandar as que errei e as marcadas <b>📌 Faltou no resumo</b> para o Antigravity conferir se o resumo cobre cada uma: se já cobre, ele só liga a questão ao trecho; se não, completa ou escreve a seção.</p>
    <button type="button" class="btn" data-revisar-resumo data-url="{{ route('concursos.material.revisar-resumo', $material) }}" data-erradas='@json($revErradas ?? [])' data-questoes='@json($revQuestoes ?? [])'>📝 Revisar o resumo com estas questões</button>
    <div data-revisar-resumo-saida hidden>
        <p data-revisar-resumo-info style="margin-top: 10px"></p>
        <textarea readonly data-revisar-resumo-prompt></textarea>
        <div class="linha"><button type="button" class="btn mini" data-revisar-resumo-copiar>Copiar prompt</button></div>
    </div>
</div>
<script>
(() => {
    const box = document.querySelector('[data-revisar-resumo-box]');
    if (!box) return;
    const botao = box.querySelector('[data-revisar-resumo]'), saida = box.querySelector('[data-revisar-resumo-saida]');
    const info = box.querySelector('[data-revisar-resumo-info]'), campo = box.querySelector('[data-revisar-resumo-prompt]');
    const plural = (n, um, varios) => `${n} ${n === 1 ? um : varios}`;
    botao.addEventListener('click', async () => {
        const corpo = new FormData();
        corpo.append('_token', document.querySelector('meta[name=csrf-token]')?.content || document.querySelector('input[name=_token]')?.value || '');
        JSON.parse(botao.dataset.erradas || '[]').forEach(id => corpo.append('erradas[]', id));
        JSON.parse(botao.dataset.questoes || '[]').forEach(id => corpo.append('questoes[]', id));
        botao.disabled = true;
        try {
            const resp = await fetch(botao.dataset.url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error();
            const r = await resp.json();
            saida.hidden = false;
            if (!r.ids.length) {
                info.textContent = 'Nada a revisar: não há erradas nem "📌 Faltou no resumo" pendentes nesta bateria (as que já foram revisadas não voltam).';
                campo.hidden = true; box.querySelector('[data-revisar-resumo-copiar]').hidden = true;
                return;
            }
            info.textContent = `${plural(r.ids.length, 'pedido', 'pedidos')}: ${plural(r.verificar, 'errada a verificar', 'erradas a verificar')}, ${plural(r.faltou, '"faltou no resumo"', '"faltou no resumo"')}.`
                + (r.sem_teoria ? ` ${plural(r.sem_teoria, 'está', 'estão')} num caderno sem resumo vinculado: o Antigravity vai listar à parte.` : '')
                + ' Cole o prompt no Antigravity:';
            campo.value = r.prompt;
            botao.textContent = '📝 Pedidos registrados ✓';
        } catch (err) {
            botao.disabled = false;
            alert('Não consegui registrar os pedidos.');
        }
    });
    box.querySelector('[data-revisar-resumo-copiar]').addEventListener('click', e => {
        const b = e.currentTarget;
        navigator.clipboard.writeText(campo.value).then(() => {
            b.textContent = 'Copiado ✓';
            setTimeout(() => { b.textContent = 'Copiar prompt'; }, 1800);
        }, () => { campo.select(); });
    });
})();
</script>
