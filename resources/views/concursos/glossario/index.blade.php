@extends('concursos.layout')

@section('title', 'Glossário · ' . $material->titulo)

@section('css')
    @include('concursos.material._estilo')
    .cab { display: flex; gap: 12px; align-items: baseline; flex-wrap: wrap; margin-bottom: 12px; }
    .cab h1 { font-size: 22px; margin: 0; flex: 1; }
    .abas { display: flex; gap: 6px; margin-bottom: 14px; border-bottom: 1px solid var(--line); }
    .abas a { padding: 8px 14px; font-weight: 600; color: var(--muted); border-bottom: 2px solid transparent; margin-bottom: -1px; text-decoration: none; }
    .abas a.on { color: var(--ink); border-color: var(--accent); }
    .intro { margin: 0 0 14px; color: var(--muted); max-width: 72ch; }
    .filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 14px; }
    .filtros select, .filtros input[type=search] { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 8px; padding: 6px 9px; font: inherit; font-size: 14px; max-width: 100%; }
    .filtros input[type=search] { min-width: 220px; flex: 1; max-width: 340px; }
    .letras { display: flex; flex-wrap: wrap; gap: 4px; margin: 0 0 14px; }
    .letras a { min-width: 28px; text-align: center; padding: 3px 6px; border: 1px solid var(--line); border-radius: 6px; text-decoration: none; color: var(--accent); font-weight: 700; font-size: 13px; }
    .letra-h { font-size: 15px; font-weight: 800; color: var(--accent); margin: 20px 0 8px; scroll-margin-top: 70px; }
    .termo { padding: 12px 14px; margin-bottom: 10px; }
    .termo .topo { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
    .termo .topo b { font-size: 16px; }
    .termo .topo .sig { font-weight: 800; color: var(--accent); }
    .termo .topo .acoes { margin-left: auto; display: flex; gap: 6px; }
    .termo .ass { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
    .termo .ass a { color: var(--accent); }
    .termo p { margin: 6px 0 0; white-space: pre-line; line-height: 1.5; }
    .termo p small { display: block; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
    .form-termo { display: grid; grid-template-columns: 1fr 200px; gap: 8px 10px; padding: 14px; margin-bottom: 16px; }
    .form-termo label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 3px; }
    .form-termo .larga { grid-column: 1 / -1; }
    .form-termo input, .form-termo textarea, .form-termo select { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14.5px; }
    .form-termo textarea { min-height: 58px; resize: vertical; line-height: 1.45; }
    .form-termo .fim { grid-column: 1 / -1; display: flex; gap: 8px; align-items: center; }
    .form-termo .fim span { color: var(--muted); font-size: 13px; }
    .vazio { padding: 28px; text-align: center; color: var(--muted); }
    @media (max-width: 640px) { .form-termo { grid-template-columns: 1fr; } }
@endsection

@section('content')
<div class="cab">
    <h1>{{ $material->titulo }}</h1>
    <a href="{{ route('concursos.revisoes') }}">← Revisões</a>
</div>
<nav class="abas">
    <a href="{{ route('concursos.material.show', $material) }}">Resumo</a>
    <a href="{{ route('concursos.material.refazer', $material) }}">Questões</a>
    <a class="on" href="{{ route('concursos.glossario.index', $material) }}">Glossário</a>
</nav>

<p class="intro">
    Termos técnicos e siglas que você ainda não conhecia: o que são e para que servem. Construa a base, sem tentar esgotar o tema.
    Na revisão dos erros, use o botão <b>📖 Glossário</b> da questão: o termo fica ligado a ela e ao assunto.
    @if ($total)<br>{{ $total }} {{ $total === 1 ? 'termo' : 'termos' }}.@endif
</p>

<form class="card form-termo" data-novo>
    <div><label for="g-termo">Termo</label><input id="g-termo" name="termo" maxlength="200" placeholder="ex.: Stemming" autocomplete="off"></div>
    <div><label for="g-sigla">Sigla</label><input id="g-sigla" name="sigla" maxlength="60" placeholder="ex.: NLTK" autocomplete="off"></div>
    <div class="larga"><label for="g-def">O que é</label><textarea id="g-def" name="definicao" maxlength="5000" placeholder="a definição, nas suas palavras"></textarea></div>
    <div class="larga"><label for="g-serve">Para que serve</label><textarea id="g-serve" name="serve_para" maxlength="5000" placeholder="onde aparece, que problema resolve"></textarea></div>
    <div class="larga"><label for="g-ass">Assunto</label>
        <select id="g-ass" name="assunto">
            <option value="">—</option>
            @foreach ($assuntosMateria as $a)<option @selected(($f['assunto'] ?? null) === $a)>{{ $a }}</option>@endforeach
        </select>
    </div>
    <div class="fim"><button class="btn main" type="submit">+ Adicionar ao glossário</button><span data-novo-estado></span></div>
</form>

<form class="filtros" method="GET">
    <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Buscar termo, sigla ou definição…" aria-label="Buscar">
    @if ($assuntos->isNotEmpty())
        <select name="assunto" onchange="this.form.submit()" aria-label="Assunto">
            <option value="">Todos os assuntos</option>
            @foreach ($assuntos as $a => $n)<option value="{{ $a }}" @selected(($f['assunto'] ?? null) === $a)>{{ $a }} ({{ $n }})</option>@endforeach
        </select>
    @endif
    <button class="btn" type="submit">Filtrar</button>
</form>

@if ($porLetra->count() > 1)
    <nav class="letras" aria-label="Letras">@foreach ($porLetra->keys() as $l)<a href="#l-{{ $l }}">{{ $l }}</a>@endforeach</nav>
@endif

@forelse ($porLetra as $letra => $termos)
    <h2 class="letra-h" id="l-{{ $letra }}">{{ $letra }}</h2>
    @foreach ($termos as $t)
        <div class="card termo" data-termo='@json($t->paraJson())'>
            <div class="topo">
                @if ($t->sigla && mb_strtolower($t->sigla) !== mb_strtolower($t->termo))<span class="sig">{{ $t->sigla }}</span><b>{{ $t->termo }}</b>@else<b>{{ $t->termo }}</b>@endif
                <span class="acoes"><button type="button" class="btn mini" data-editar>✎ Editar</button><button type="button" class="btn mini" data-apagar title="Apagar do glossário">🗑</button></span>
            </div>
            @if ($t->assunto || $t->questao_id)
                <div class="ass">{{ $t->assunto }}@if ($t->questao_id) · <a href="{{ route('concursos.material.refazer', [$material, 'ids' => $t->questao_id, 'situacao' => 'todas', 'iniciar' => 1]) }}" target="_blank" rel="noopener">questão de onde veio ↗</a>@endif</div>
            @endif
            @if ($t->definicao)<p><small>O que é</small>{{ $t->definicao }}</p>@endif
            @if ($t->serve_para)<p><small>Para que serve</small>{{ $t->serve_para }}</p>@endif
        </div>
    @endforeach
@empty
    <div class="card vazio">{{ $total ? 'Nada com esses filtros.' : 'O glossário ainda está vazio. Adicione o primeiro termo acima ou pelo botão 📖 Glossário de uma questão.' }}</div>
@endforelse
@endsection

@section('js')
<script>
(() => {
    const token = @json(csrf_token());
    const criar = @json(route('concursos.glossario.criar', $material));
    const enviar = async (url, metodo, dados) => {
        const corpo = new FormData();
        corpo.append('_token', token);
        if (metodo !== 'POST') corpo.append('_method', metodo);
        Object.entries(dados || {}).forEach(([k, v]) => corpo.append(k, v ?? ''));
        const r = await fetch(url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
        if (!r.ok) throw new Error(r.status === 422 ? 'Preencha o termo ou a sigla.' : 'Não consegui salvar.');
        return r.json();
    };

    const novo = document.querySelector('[data-novo]');
    novo.addEventListener('submit', async (e) => {
        e.preventDefault();
        const estado = novo.querySelector('[data-novo-estado]');
        estado.textContent = 'Salvando…';
        try {
            await enviar(criar, 'POST', Object.fromEntries(new FormData(novo)));
            location.reload();
        } catch (err) { estado.textContent = err.message; }
    });

    document.querySelectorAll('[data-termo]').forEach(card => {
        const t = JSON.parse(card.dataset.termo);
        card.querySelector('[data-apagar]').addEventListener('click', async () => {
            if (!confirm(`Apagar "${t.rotulo}" do glossário?`)) return;
            try { await enviar(t.url, 'DELETE'); card.remove(); } catch (err) { alert(err.message); }
        });
        card.querySelector('[data-editar]').addEventListener('click', () => {
            const f = novo.cloneNode(true);
            f.removeAttribute('data-novo');
            f.querySelectorAll('[id]').forEach(el => { el.id += '-' + t.id; });
            f.querySelectorAll('label[for]').forEach(el => { el.htmlFor += '-' + t.id; });
            ['termo', 'sigla', 'definicao', 'serve_para', 'assunto'].forEach(k => { f.elements[k].value = t[k] ?? ''; });
            if (t.assunto && f.elements.assunto.value !== t.assunto) f.elements.assunto.add(new Option(t.assunto, t.assunto, true, true));
            f.querySelector('button[type=submit]').textContent = 'Salvar';
            const cancelar = Object.assign(document.createElement('button'), { type: 'button', className: 'btn', textContent: 'Cancelar' });
            cancelar.addEventListener('click', () => f.replaceWith(card));
            f.querySelector('.fim').insertBefore(cancelar, f.querySelector('.fim span'));
            f.addEventListener('submit', async (e) => {
                e.preventDefault();
                const estado = f.querySelector('[data-novo-estado]');
                estado.textContent = 'Salvando…';
                try { await enviar(t.url, 'PUT', Object.fromEntries(new FormData(f))); location.reload(); }
                catch (err) { estado.textContent = err.message; }
            });
            card.replaceWith(f);
            f.elements.termo.focus();
        });
    });
})();
</script>
@endsection
