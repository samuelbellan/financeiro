@extends('concursos.layout')

@section('title', 'Revisões guiadas')

@section('css')
    @include('concursos.material._estilo')
    .intro { margin: 0 0 16px; color: var(--muted); max-width: 74ch; }
    .sec-h { font-size: 14px; font-weight: 700; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin: 22px 0 10px; }
    .rev { display: flex; gap: 14px; align-items: center; padding: 12px 16px; margin-bottom: 10px; text-decoration: none; color: inherit; }
    .rev .tx { flex: 1; min-width: 0; }
    .rev b { display: block; font-size: 15.5px; }
    .rev .meta { font-size: 13px; color: var(--muted); margin-top: 2px; display: flex; flex-wrap: wrap; gap: 4px 10px; }
    .rev .meta .falta { color: var(--warn); font-weight: 600; }
    .rev .prog { width: 120px; flex: none; text-align: right; font-size: 13px; color: var(--muted); }
    .rev .prog .seg { margin-top: 4px; }
    .nova { padding: 14px 16px; display: grid; gap: 8px; grid-template-columns: 1fr 260px; }
    .nova .larga { grid-column: 1 / -1; }
    .nova label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 3px; }
    .nova input, .nova select, .nova textarea { width: 100%; box-sizing: border-box; border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14.5px; }
    .nova textarea { min-height: 120px; resize: vertical; }
    .vazio { padding: 22px; text-align: center; color: var(--muted); }
    @media (max-width: 640px) { .nova { grid-template-columns: 1fr; } .rev .prog { width: 80px; } }
@endsection

@section('content')
<div class="cabeca">
    <h1>Revisões guiadas</h1>
    <form method="POST" action="{{ route('concursos.revisao-guiada.atualizar') }}">@csrf<button class="btn" type="submit" title="Lê agora a meta atual na Guruja (o app já lê sozinho de hora em hora)">⟳ Buscar na Guruja</button></form>
</div>
<p class="intro">
    Cada reforço da sua meta na Guruja vira uma revisão passo a passo: refazer os erros, achar no resumo, glossário, lado a lado…
    Cada passo traz a ferramenta certa e as questões que você errou naquela bateria.
</p>

<h2 class="sec-h">Para fazer · {{ $abertas->count() }}</h2>
@forelse ($abertas as $r)
    @include('concursos.revisao_guiada._linha', ['r' => $r])
@empty
    <div class="card vazio">Nenhuma revisão aberta. Quando a Guruja passar um reforço na meta, ele aparece aqui.</div>
@endforelse

<details @if (old('instrucao')) open @endif>
    <summary class="sec-h" style="cursor:pointer">+ Colar uma orientação de revisão</summary>
    <form class="card nova" method="POST" action="{{ route('concursos.revisao-guiada.criar') }}">
        @csrf
        <div><label for="n-titulo">Título</label><input id="n-titulo" name="titulo" required maxlength="300" value="{{ old('titulo') }}" placeholder="ex.: C19. TINFO (Questões) - Aprendiz"></div>
        <div><label for="n-mat">Matéria</label>
            <select id="n-mat" name="material_id"><option value="">—</option>@foreach ($materiais as $m)<option value="{{ $m->id }}" @selected((int) old('material_id') === $m->id)>{{ $m->titulo }}</option>@endforeach</select>
        </div>
        <div class="larga"><label for="n-ins">Orientação (um passo por linha ou numerados: 1. … 2. …)</label><textarea id="n-ins" name="instrucao" required maxlength="20000">{{ old('instrucao') }}</textarea></div>
        <div class="larga"><button class="btn main" type="submit">Criar revisão guiada</button></div>
    </form>
</details>

@if ($concluidas->isNotEmpty())
    <h2 class="sec-h">Concluídas · {{ $concluidas->count() }}</h2>
    @foreach ($concluidas as $r)
        @include('concursos.revisao_guiada._linha', ['r' => $r])
    @endforeach
@endif
@endsection
