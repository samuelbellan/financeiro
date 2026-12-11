@extends('concursos.layout')

@section('title', 'Caderno de confusões')

@section('css')
    @include('concursos.material._estilo')
    .intro { margin: 0 0 16px; color: var(--muted); max-width: 70ch; }
    .filtros { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 18px; }
    .filtros select, .filtros input[type=search] { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 8px; padding: 6px 9px; font: inherit; font-size: 14px; }
    .filtros input[type=search] { min-width: 220px; flex: 1; max-width: 340px; }
    .filtros label.chk { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: var(--muted); }
    .semana-h { font-size: 14px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 22px 0 10px; }
    .conf { padding: 14px 16px; margin-bottom: 12px; }
    .conf .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; font-size: 13px; color: var(--muted); margin-bottom: 8px; }
    .conf .meta b { color: var(--ink); font-weight: 600; }
    .conf .meta a { margin-left: auto; color: var(--accent); font-weight: 600; text-decoration: none; }
    .conf details { font-size: 13.5px; color: var(--muted); margin-bottom: 10px; }
    .conf details summary { cursor: pointer; }
    .conf details p { margin: 6px 0 0; white-space: pre-line; }
    .linhas { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .linhas label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 4px; }
    .linhas .ach label { color: var(--no); }
    .linhas .ver label { color: var(--ok); }
    .linhas textarea { width: 100%; box-sizing: border-box; min-height: 52px; resize: vertical; border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14.5px; line-height: 1.45; }
    .linhas .ach textarea { border-left: 3px solid var(--no); }
    .linhas .ver textarea { border-left: 3px solid var(--ok); }
    .linhas textarea.salvo { box-shadow: 0 0 0 2px var(--ok-soft); }
    .linhas textarea.falhou { box-shadow: 0 0 0 2px var(--no-soft); }
    .vazio { padding: 28px; text-align: center; color: var(--muted); }
    @media (max-width: 700px) { .linhas { grid-template-columns: 1fr; } }
@endsection

@section('content')
<div class="cabeca">
    <h1>Caderno de confusões</h1>
    <a class="btn main" href="{{ route('concursos.confusoes.semana') }}">📖 Releitura da semana</a>
</div>
<p class="intro">
    Cada erro marcado como <b>Confusão conceitual</b> entra aqui. Escreva numa linha o que você achava e, na outra, como é de verdade.
    @if ($total)
        <br>{{ $total }} {{ $total === 1 ? 'confusão' : 'confusões' }}@if ($semAnotar), <b>{{ $semAnotar }} sem anotar</b>@endif.
    @endif
</p>

<form class="filtros" method="GET">
    <select name="material" onchange="this.form.submit()" aria-label="Matéria">
        <option value="">Todas as matérias</option>
        @foreach ($materiais as $m)
            <option value="{{ $m->id }}" @selected((int) ($f['material'] ?? 0) === $m->id)>{{ $m->titulo }} ({{ $contagem[$m->id] }})</option>
        @endforeach
    </select>
    <input type="search" name="q" value="{{ $f['q'] ?? '' }}" placeholder="Buscar no que anotei ou na questão…" aria-label="Buscar">
    <label class="chk"><input type="checkbox" name="pendentes" value="1" @checked(request()->boolean('pendentes')) onchange="this.form.submit()"> só as sem anotar</label>
    <button class="btn" type="submit">Filtrar</button>
</form>

@forelse ($semanas as $inicio => $itens)
    @php $ini = \Illuminate\Support\Carbon::parse($inicio); @endphp
    <h2 class="semana-h">Semana de {{ $ini->format('d/m') }} a {{ $ini->copy()->addDays(6)->format('d/m') }} · {{ $itens->count() }}</h2>
    @foreach ($itens as $it)
        <div class="card conf">
            <div class="meta">
                <b>{{ $it['materia'] }}</b>
                @if ($it['assunto'])<span>· {{ $it['assunto'] }}</span>@endif
                <span>· errei em {{ $it['quando']->format('d/m H:i') }}</span>
                <a href="{{ $it['questao'] }}" target="_blank" rel="noopener">Abrir a questão ↗</a>
            </div>
            <details><summary>Enunciado</summary><p>{{ $it['enunciado'] }}</p></details>
            <div class="linhas" data-conf-url="{{ $it['salvar'] }}">
                <div class="ach"><label for="a{{ $it['id'] }}">Eu achava que…</label><textarea id="a{{ $it['id'] }}" data-conf="achava" rows="2" maxlength="2000" placeholder="o que eu pensava na hora">{{ $it['achava'] }}</textarea></div>
                <div class="ver"><label for="v{{ $it['id'] }}">Na verdade…</label><textarea id="v{{ $it['id'] }}" data-conf="verdade" rows="2" maxlength="2000" placeholder="a regra certa, nas minhas palavras">{{ $it['verdade'] }}</textarea></div>
            </div>
        </div>
    @endforeach
@empty
    <div class="card vazio">
        @if ($total)
            Nada com esses filtros.
        @else
            Ainda não há confusões. Ao errar uma questão, marque <b>Confusão conceitual</b> em “Por que errei?” e anote ali mesmo.
        @endif
    </div>
@endforelse
@endsection

@section('js')
<script>
(() => {
    const token = @json(csrf_token());
    document.querySelectorAll('[data-conf-url]').forEach(box => {
        const campos = [...box.querySelectorAll('textarea[data-conf]')];
        let salvo = campos.map(t => t.value.trim()).join('\u0000');
        box.addEventListener('focusout', async () => {
            const agora = campos.map(t => t.value.trim()).join('\u0000');
            if (agora === salvo) return;
            const corpo = new FormData(); corpo.append('_token', token);
            campos.forEach(t => corpo.append(t.dataset.conf, t.value.trim()));
            campos.forEach(t => t.classList.remove('salvo', 'falhou'));
            try {
                const r = await fetch(box.dataset.confUrl, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
                if (!r.ok) throw new Error(r.status);
                salvo = agora; campos.forEach(t => t.classList.add('salvo'));
            } catch (err) { campos.forEach(t => t.classList.add('falhou')); alert('Não consegui salvar a anotação.'); }
        });
    });
})();
</script>
@endsection
