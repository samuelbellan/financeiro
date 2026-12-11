@extends('concursos.layout')

@section('title', 'Revisão guiada · ' . $rev->titulo)

@section('css')
    @include('concursos.material._estilo')
    .voltar { font-size: 14px; color: var(--accent); text-decoration: none; }
    .sub { color: var(--muted); font-size: 14px; margin: 2px 0 12px; display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: center; }
    .alvo { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 10px 14px; margin-bottom: 14px; font-size: 14px; }
    .alvo select { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; padding: 5px 8px; font: inherit; font-size: 14px; max-width: 100%; }
    .alvo .aviso { color: var(--warn); font-weight: 600; }
    .barra-prog { height: 8px; border-radius: 99px; background: var(--line); overflow: hidden; margin: 4px 0 14px; }
    .barra-prog i { display: block; height: 100%; background: var(--ok); transition: width .2s; }
    .contexto { padding: 12px 16px; margin-bottom: 14px; font-size: 14.5px; line-height: 1.55; white-space: pre-line; color: var(--muted); }
    .passo { padding: 0; margin-bottom: 14px; overflow: hidden; }
    .passo > header { display: flex; gap: 12px; align-items: flex-start; padding: 14px 16px; }
    .passo .num { flex: none; width: 30px; height: 30px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; background: var(--bg); border: 2px solid var(--line); }
    .passo.feito .num { background: var(--ok); border-color: var(--ok); color: #fff; }
    .passo .txt { flex: 1; font-size: 15px; line-height: 1.5; }
    .passo .txt small { display: block; font-size: 11.5px; font-weight: 700; color: var(--accent); text-transform: uppercase; letter-spacing: .05em; margin-bottom: 2px; }
    .passo.feito .txt { color: var(--muted); }
    .passo label.ok { flex: none; display: inline-flex; gap: 6px; align-items: center; font-size: 13.5px; font-weight: 600; cursor: pointer; white-space: nowrap; }
    .passo label.ok input { width: 18px; height: 18px; }
    .ferr { border-top: 1px dashed var(--line); padding: 12px 16px 14px 58px; background: color-mix(in srgb, var(--bg) 55%, var(--card)); }
    .ferr .acoes { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-bottom: 10px; }
    .ferr .nota { color: var(--muted); font-size: 13.5px; }
    .erros { display: grid; gap: 8px; }
    .erro { border: 1px solid var(--line); border-radius: 10px; padding: 9px 11px; background: var(--card); font-size: 14px; }
    .erro .en { line-height: 1.45; }
    .erro .tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; align-items: center; font-size: 12.5px; }
    .erro .tags a { color: var(--accent); font-weight: 600; text-decoration: none; }
    .erro .tags .ab { margin-left: auto; }
    .erro.conf { border-left: 3px solid var(--no); }
    .grupo-cap { margin: 10px 0 6px; font-weight: 700; font-size: 14px; display: flex; gap: 8px; align-items: baseline; }
    .grupo-cap a { font-size: 13px; color: var(--accent); }
    .lado { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin-top: 8px; }
    .lado label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 2px; }
    .lado .a label { color: var(--no); } .lado .v label { color: var(--ok); }
    .lado textarea, .esquema textarea { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14px; min-height: 46px; resize: vertical; line-height: 1.45; }
    .lado .a textarea { border-left: 3px solid var(--no); } .lado .v textarea { border-left: 3px solid var(--ok); }
    .peg { margin-top: 8px; }
    .peg label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 2px; color: var(--warn); }
    .peg textarea { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-left: 3px solid var(--warn); border-radius: 8px; padding: 6px 8px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14px; min-height: 46px; resize: vertical; line-height: 1.45; }
    .peg textarea.salvo { box-shadow: 0 0 0 2px var(--ok-soft); } .peg textarea.falhou { box-shadow: 0 0 0 2px var(--no-soft); }
    .esquema { margin-top: 12px; }
    .esquema label { font-weight: 700; font-size: 13.5px; display: block; margin-bottom: 4px; }
    .esquema textarea { min-height: 140px; font-family: ui-monospace, Consolas, monospace; font-size: 13.5px; }
    textarea.salvo { box-shadow: 0 0 0 2px var(--ok-soft); } textarea.falhou { box-shadow: 0 0 0 2px var(--no-soft); }
    .termos { display: grid; gap: 6px; margin-bottom: 10px; }
    .termos .t { border: 1px solid var(--line); border-radius: 8px; padding: 7px 10px; background: var(--card); font-size: 14px; }
    .termos .t .sig { color: var(--accent); font-weight: 800; margin-right: 4px; }
    .termos .t p { margin: 2px 0 0; color: var(--muted); white-space: pre-line; }
    .sug .t { border-style: dashed; display: flex; gap: 10px; align-items: flex-start; }
    .sug .t > div { flex: 1; }
    .sug .t .fantasma { padding-inline: 8px; }
    .glo-novo { display: grid; grid-template-columns: 1fr 140px; gap: 6px; margin-top: 8px; }
    .glo-novo .larga { grid-column: 1 / -1; }
    .glo-novo input, .glo-novo textarea { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14px; }
    .fim { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 18px 0 30px; }
    .vazio { color: var(--muted); font-size: 14px; }
    @media (max-width: 640px) { .ferr { padding-left: 16px; } .lado, .glo-novo { grid-template-columns: 1fr; } }
@endsection

@section('content')
@php
    $prog = $rev->progresso();
    $tempo = fn (?int $s) => $s === null ? null : ($s >= 60 ? intdiv($s, 60) . ' min ' . ($s % 60 ? $s % 60 . ' s' : '') : $s . ' s');
@endphp
<a class="voltar" href="{{ route('concursos.revisao-guiada.index') }}">← Revisões guiadas</a>
<div class="cabeca"><h1>{{ $rev->titulo }}</h1></div>
<div class="sub">
    @if ($rev->disciplina)<span>{{ $rev->disciplina }}</span>@endif
    @if ($rev->guruja_reforco_id)<span>· Reforço da Guruja{{ $rev->guruja_questoes ? ' · ' . $rev->guruja_acertos . '/' . $rev->guruja_questoes . ' acertos' : '' }}{{ $rev->guruja_concluido ? ' · ✓ concluído lá' : '' }}</span>@endif
    <span data-prog-txt>· {{ $prog['feitos'] }}/{{ $prog['total'] }} passos</span>
</div>
<div class="barra-prog"><i data-prog style="width: {{ $prog['total'] ? $prog['feitos'] / $prog['total'] * 100 : 0 }}%"></i></div>

<form class="card alvo" method="POST" action="{{ route('concursos.revisao-guiada.salvar', $rev) }}">
    @csrf @method('PUT')
    <span>Matéria</span>
    <select name="material_id" onchange="this.form.submit()">
        <option value="">— escolha —</option>
        @foreach ($materiais as $m)<option value="{{ $m->id }}" @selected($rev->material_id === $m->id)>{{ $m->titulo }}</option>@endforeach
    </select>
    @if ($rev->material_id)
        <span>Caderno da bateria</span>
        <select name="caderno_tec" onchange="this.form.submit()">
            <option value="">— escolha —</option>
            @foreach ($cadernos as $c)<option value="{{ $c['id'] }}" @selected($rev->caderno_tec === $c['id'])>{{ $c['nome'] }}{{ $c['data'] ? ' · ' . \Illuminate\Support\Carbon::parse($c['data'])->format('d/m') : '' }} ({{ $c['n'] }})</option>@endforeach
        </select>
    @endif
    @if (!$rev->material_id || !$rev->caderno_tec)<span class="aviso">Escolha {{ $rev->material_id ? 'o caderno' : 'a matéria e o caderno' }} para eu trazer as questões que você errou.</span>@else<span class="nota">{{ $erros->count() }} {{ $erros->count() === 1 ? 'erro' : 'erros' }} nesta bateria</span>@endif
</form>

@if ($antes)<div class="card contexto">{{ $antes }}</div>@endif

@foreach ($passos as $p)
    @php [$rotulo, $icone] = \App\Models\Concursos\RevisaoGuiada::TIPOS[$p['tipo']] ?? \App\Models\Concursos\RevisaoGuiada::TIPOS['livre']; @endphp
    <section class="card passo{{ $p['feito'] ? ' feito' : '' }}" data-passo="{{ route('concursos.revisao-guiada.passo', [$rev, $p['i']]) }}">
        <header>
            <span class="num">{{ $p['i'] + 1 }}</span>
            <div class="txt"><small>{{ $icone }} {{ $rotulo }}</small>{{ $p['texto'] }}</div>
            <label class="ok"><input type="checkbox" data-feito @checked($p['feito'])> Feito</label>
        </header>
        <div class="ferr">
            @switch($p['tipo'])
                @case('refazer')
                    @if ($refazer['url'])
                        <div class="acoes">
                            <a class="btn main" href="{{ $refazer['url'] }}?so=bateria">↻ Refazer os erros da bateria ({{ $erros->count() }})</a>
                            @if ($refazer['extra'] > 0)
                                <a class="btn" href="{{ $refazer['url'] }}" title="Os {{ $erros->count() }} da bateria primeiro e depois as questões dos mesmos assuntos, de outros cadernos, que você ainda erra">+ com os do mesmo assunto ({{ $refazer['n'] }})</a>
                            @endif
                        </div>
                        @if ($refazer['refeitas'])<p class="nota">Desde que a revisão começou: refez {{ $refazer['refeitas'] }} de {{ $erros->count() }} · acertou {{ $refazer['acertei'] }}.</p>@endif
                    @else
                        <p class="nota">Escolha o caderno da bateria acima.</p>
                    @endif
                    @break

                @case('material')
                @case('antes')
                    @forelse ($erros->groupBy(fn ($e) => $e['capitulo']['titulo'] ?? '— sem capítulo no resumo') as $cap => $es)
                        <div class="grupo-cap">📘 {{ $cap }} <span class="nota">· {{ $es->count() }}</span>@if ($es->first()['capitulo'])<a href="{{ $es->first()['capitulo']['url'] }}" target="_blank" rel="noopener">Abrir no resumo ↗</a>@endif</div>
                        <div class="erros">@foreach ($es as $e)@include('concursos.revisao_guiada._erro', ['e' => $e])@endforeach</div>
                    @empty
                        <p class="vazio">Sem erros carregados.</p>
                    @endforelse
                    @break

                @case('glossario')
                    @if ($rev->material_id)
                        <div class="termos" data-termos>
                            @forelse ($termos as $t)
                                <div class="t">@if ($t->sigla && mb_strtolower($t->sigla) !== mb_strtolower($t->termo))<span class="sig">{{ $t->sigla }}</span>@endif<b>{{ $t->termo }}</b>@if ($t->definicao)<p>{{ $t->definicao }}</p>@endif</div>
                            @empty
                                <p class="vazio" data-termos-vazio>Ainda nenhum termo destes assuntos no glossário.</p>
                            @endforelse
                        </div>
                        <div class="acoes">
                            @if ($erros->isNotEmpty())<button type="button" class="btn" data-sugerir="{{ route('concursos.revisao-guiada.sugerir-termos', $rev) }}">✨ Sugerir termos das questões erradas</button>@endif
                            <a class="btn mini" href="{{ route('concursos.glossario.index', [$rev->material_id, 'assunto' => $assuntos->first()]) }}" target="_blank" rel="noopener">Abrir o glossário ↗</a>
                            <span class="nota" data-sug-estado>Cada termo com definição também vira flashcard (deck “Glossário”).</span>
                        </div>
                        <div class="termos sug" data-sugestoes></div>
                        <form class="glo-novo" data-glo-novo="{{ route('concursos.glossario.criar', $rev->material_id) }}" data-assunto="{{ $assuntos->first() }}">
                            <input name="termo" placeholder="Termo" maxlength="200" aria-label="Termo">
                            <input name="sigla" placeholder="Sigla" maxlength="60" aria-label="Sigla">
                            <textarea class="larga" name="definicao" placeholder="O que é" rows="2" aria-label="O que é"></textarea>
                            <textarea class="larga" name="serve_para" placeholder="Para que serve" rows="2" aria-label="Para que serve"></textarea>
                            <div class="larga"><button class="btn mini main" type="submit">+ Guardar no glossário</button></div>
                        </form>
                    @else
                        <p class="nota">Escolha a matéria acima.</p>
                    @endif
                    @break

                @case('lado_a_lado')
                    <p class="nota">Para cada erro em que você trocou conceitos: o que você achava e o que é o correto (vai também para o Caderno de confusões). Os marcados como “Confusão conceitual” vêm primeiro.</p>
                    <div class="erros">
                        @foreach ($erros->sortByDesc('confusao') as $e)
                            @include('concursos.revisao_guiada._erro', ['e' => $e, 'lado' => true])
                        @endforeach
                    </div>
                    <div class="esquema">
                        <label for="esq">Meu esquema lado a lado</label>
                        <textarea id="esq" data-esquema="{{ route('concursos.revisao-guiada.salvar', $rev) }}" placeholder="Ex.:&#10;Stemming          | Lematização&#10;corta o sufixo     | volta ao lema (dicionário)&#10;rápido, grosseiro  | usa morfologia/POS">{{ $rev->esquema }}</textarea>
                    </div>
                    @break

                @case('tempo')
                    <p class="nota">Tempo que você levou em cada erro (da mais demorada para a mais rápida) e a certeza que marcou.</p>
                    <div class="erros">@foreach ($erros->sortByDesc('tempo') as $e)@include('concursos.revisao_guiada._erro', ['e' => $e, 'comTempo' => true])@endforeach</div>
                    @break

                @case('pegadinha')
                    <p class="nota">Ao refazer cada uma, anote aqui o que te pegou. Fica salvo nesta revisão.</p>
                    <div class="erros">@forelse ($erros as $e)@include('concursos.revisao_guiada._erro', ['e' => $e, 'pegadinha' => true])@empty<p class="vazio">Sem erros carregados.</p>@endforelse</div>
                    @break

                @case('praticar')
                    <p class="nota">Isso se faz no portal da Guruja (aprofundamentos da meta).</p>
                    @break

                @default
                    <div class="erros">@forelse ($erros as $e)@include('concursos.revisao_guiada._erro', ['e' => $e])@empty<p class="vazio">Sem erros carregados.</p>@endforelse</div>
            @endswitch
        </div>
    </section>
@endforeach

@if ($depois)<div class="card contexto">{{ $depois }}</div>@endif

<div class="fim">
    <form method="POST" action="{{ route('concursos.revisao-guiada.salvar', $rev) }}">
        @csrf @method('PUT')
        <input type="hidden" name="concluida" value="{{ $rev->concluida_em ? 0 : 1 }}">
        <button class="btn {{ $rev->concluida_em ? '' : 'main' }}" type="submit">{{ $rev->concluida_em ? 'Reabrir a revisão' : '✓ Concluir a revisão' }}</button>
    </form>
    @if ($rev->concluida_em)<span class="nota">Concluída em {{ $rev->concluida_em->timezone(config('concursos.fuso'))->format('d/m H:i') }}.</span>@endif
    <form method="POST" action="{{ route('concursos.revisao-guiada.apagar', $rev) }}" onsubmit="return confirm('Apagar esta revisão guiada?')" style="margin-left:auto">
        @csrf @method('DELETE')
        <button class="btn fantasma" type="submit">Apagar</button>
    </form>
</div>
@endsection

@section('js')
<script>
(() => {
    const token = @json(csrf_token());
    const post = async (url, dados, metodo = 'POST') => {
        const corpo = new FormData();
        corpo.append('_token', token);
        if (metodo !== 'POST') corpo.append('_method', metodo);
        Object.entries(dados).forEach(([k, v]) => corpo.append(k, v ?? ''));
        const r = await fetch(url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
        if (!r.ok) { const j = await r.json().catch(() => ({})); throw new Error(j.erro || j.message || 'Não consegui salvar.'); }
        return r.json();
    };
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // Passo feito
    document.querySelectorAll('[data-passo]').forEach(sec => {
        sec.querySelector('[data-feito]').addEventListener('change', async (e) => {
            const cb = e.target;
            sec.classList.toggle('feito', cb.checked);
            try {
                const p = await post(sec.dataset.passo, { feito: cb.checked ? 1 : 0 });
                document.querySelector('[data-prog]').style.width = (p.total ? p.feitos / p.total * 100 : 0) + '%';
                document.querySelector('[data-prog-txt]').textContent = `· ${p.feitos}/${p.total} passos${p.concluida ? ' · ✓ revisão concluída' : ''}`;
            } catch (err) { cb.checked = !cb.checked; sec.classList.toggle('feito', cb.checked); alert(err.message); }
        });
    });

    // Salva sozinho ao sair do campo: "eu achava / na verdade" e o esquema
    const autosalvar = (ta, enviar) => {
        let antes = ta.value;
        ta.addEventListener('blur', async () => {
            if (ta.value === antes) return;
            ta.classList.remove('salvo', 'falhou');
            try { await enviar(); antes = ta.value; ta.classList.add('salvo'); } catch (err) { ta.classList.add('falhou'); }
        });
    };
    document.querySelectorAll('[data-lado]').forEach(box => {
        const [a, v] = box.querySelectorAll('textarea');
        const enviar = () => post(box.dataset.lado, { achava: a.value, verdade: v.value });
        autosalvar(a, enviar); autosalvar(v, enviar);
    });
    document.querySelectorAll('[data-nota]').forEach(ta => autosalvar(ta, () => post(ta.dataset.nota, { [ta.dataset.campo]: ta.value })));
    const esq = document.querySelector('[data-esquema]');
    if (esq) autosalvar(esq, () => post(esq.dataset.esquema, { esquema: esq.value }, 'PUT'));

    // Glossário
    const termosBox = document.querySelector('[data-termos]');
    const mostrarTermo = (t) => {
        document.querySelector('[data-termos-vazio]')?.remove();
        termosBox.insertAdjacentHTML('beforeend', `<div class="t">${t.sigla && t.sigla.toLowerCase() !== t.termo.toLowerCase() ? `<span class="sig">${esc(t.sigla)}</span>` : ''}<b>${esc(t.termo)}</b>${t.definicao ? `<p>${esc(t.definicao)}</p>` : ''}</div>`);
    };
    const novo = document.querySelector('[data-glo-novo]');
    novo?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const d = Object.fromEntries(new FormData(novo));
        if (!d.termo.trim() && !d.sigla.trim()) return alert('Preencha o termo ou a sigla.');
        try { const r = await post(novo.dataset.gloNovo, { ...d, assunto: novo.dataset.assunto }); mostrarTermo(r.termo); novo.reset(); }
        catch (err) { alert(err.message); }
    });
    // Sugestões do Gemini: ficam guardadas na revisão (recarregar não perde nem gasta cota de novo).
    const sugerir = document.querySelector('[data-sugerir]');
    const box = document.querySelector('[data-sugestoes]'), estado = document.querySelector('[data-sug-estado]');
    const descartar = @json(route('concursos.revisao-guiada.descartar-sugestao', $rev));
    const pintarSugestoes = (lista) => {
        if (!box || !novo) return;
        box.innerHTML = '';
        lista.forEach(t => {
            const el = document.createElement('div');
            el.className = 't';
            el.innerHTML = `<div>${t.sigla && t.sigla.toLowerCase() !== t.termo.toLowerCase() ? `<span class="sig">${esc(t.sigla)}</span>` : ''}<b>${esc(t.termo)}</b><p>${esc(t.definicao)}</p>${t.serve_para ? `<p><i>Para que serve:</i> ${esc(t.serve_para)}</p>` : ''}</div><button type="button" class="btn mini main" data-g>+ Guardar</button><button type="button" class="btn mini fantasma" data-x title="Não preciso desta: tira da lista">×</button>`;
            el.querySelector('[data-g]').addEventListener('click', async (ev) => {
                ev.target.disabled = true;
                try { const s = await post(novo.dataset.gloNovo, { termo: t.termo, sigla: t.sigla, definicao: t.definicao, serve_para: t.serve_para, assunto: novo.dataset.assunto }); mostrarTermo(s.termo); el.remove(); }
                catch (err) { ev.target.disabled = false; alert(err.message); }
            });
            el.querySelector('[data-x]').addEventListener('click', async () => {
                el.remove();
                try { await post(descartar, { termo: t.termo }); } catch (err) { box.append(el); alert(err.message); }
            });
            box.append(el);
        });
    };
    const guardadas = @json($sugestoes);
    if (guardadas.length) {
        pintarSugestoes(guardadas);
        if (estado) estado.textContent = `${guardadas.length} sugestões guardadas do Gemini{{ $rev->sugestoes_em ? ' (' . $rev->sugestoes_em->timezone(config('concursos.fuso'))->format('d/m H:i') . ')' : '' }}: guarde as que você não conhecia.`;
        if (sugerir) sugerir.textContent = '✨ Sugerir de novo';
    }
    sugerir?.addEventListener('click', async () => {
        if (box.children.length && !confirm('Pedir novas sugestões ao Gemini? As que estão na lista são trocadas.')) return;
        sugerir.disabled = true; estado.textContent = 'Lendo as questões erradas… (até 1 min)';
        try {
            const r = await post(sugerir.dataset.sugerir, {});
            estado.textContent = `${r.termos.length} sugestões: guarde as que você não conhecia.`;
            pintarSugestoes(r.termos);
            sugerir.textContent = '✨ Sugerir de novo';
        } catch (err) { estado.textContent = err.message; }
        sugerir.disabled = false;
    });
})();
</script>
@endsection
