@extends('concursos.layout')

@section('title', 'Resultado · ' . $rodada->titulo)

@section('css')
    .cab { display: flex; gap: 12px; align-items: baseline; flex-wrap: wrap; margin-bottom: 12px; }
    .cab h1 { font-size: 22px; margin: 0; flex: 1; }
    .placar { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 16px; margin-bottom: 14px; }
    .placar .v { font-size: 34px; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1; }
    .placar .v.bom { color: var(--ok); } .placar .v.medio { color: var(--warn); } .placar .v.ruim { color: var(--no); }
    .placar .r { color: var(--muted); font-size: 14px; }
    .barra-res { display: flex; height: 10px; border-radius: 99px; overflow: hidden; background: var(--line); margin-bottom: 16px; }
    .barra-res .ok { background: var(--ok); } .barra-res .no { background: var(--no); }
    .acoes { display: flex; flex-wrap: wrap; gap: 8px; }
    .acoes form { display: contents; }
    table.res { width: 100%; border-collapse: collapse; font-size: 14px; }
    table.res th, table.res td { text-align: left; padding: 8px 6px; border-top: 1px solid var(--line); vertical-align: top; }
    table.res th { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .03em; }
    table.res td.n { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .sit { font-weight: 700; white-space: nowrap; }
    .sit.ok { color: var(--ok); } .sit.no { color: var(--no); } .sit.falta { color: var(--muted); font-weight: 600; }
    .rolar { overflow-x: auto; }
    h2.sec { font-size: 17px; margin: 22px 0 8px; }
    @media (max-width: 560px) { table.res .opc { display: none; } }
@endsection

@section('content')
@php
    $feitas = $certas + $erradas;
    $pct = $feitas ? (int) round(100 * $certas / $feitas) : null;
    $tom = $pct === null ? '' : ($pct >= 80 ? 'bom' : ($pct >= 60 ? 'medio' : 'ruim'));
    $n = count($itens);
@endphp
<div class="cab">
    <h1>{{ $rodada->titulo }}</h1>
    <a href="{{ route('concursos.material.refazer', $material) }}">← Questões de {{ $material->titulo }}</a>
</div>

<div class="card">
    <div class="placar">
        <span class="v {{ $tom }}">{{ $certas }}/{{ $feitas }}</span>
        <span class="r">
            @if ($faltam)
                {{ $faltam }} de {{ $n }} ainda por fazer ·
            @else
                terminada {{ $rodada->terminada_em?->isToday() ? 'hoje' : 'em ' . $rodada->terminada_em?->format('d/m/Y') }} ·
            @endif
            {{ $n }} {{ $n === 1 ? 'questão' : 'questões' }} que você tinha errado no TEC
            @if ($pct !== null) · {{ $pct }}% de acerto agora @endif
        </span>
    </div>
    <div class="barra-res" aria-hidden="true">
        <span class="ok" style="width: {{ $n ? 100 * $certas / $n : 0 }}%"></span>
        <span class="no" style="width: {{ $n ? 100 * $erradas / $n : 0 }}%"></span>
    </div>
    <div class="acoes">
        @if ($faltam)
            <a class="btn main" href="{{ route('concursos.material.rodada', [$material, $rodada]) }}">Continuar (faltam {{ $faltam }})</a>
        @endif
        @if ($erradas)
            <form method="POST" action="{{ route('concursos.material.rodada.refazer', [$material, $rodada]) }}">
                @csrf <input type="hidden" name="quais" value="erradas">
                <button class="btn {{ $faltam ? '' : 'main' }}" type="submit">Refazer as {{ $erradas }} que errei</button>
            </form>
        @endif
        <a class="btn" href="{{ route('concursos.material.rodada', [$material, $rodada]) }}">Rever as questões</a>
        @unless ($faltam)
            <form method="POST" action="{{ route('concursos.material.rodada.refazer', [$material, $rodada]) }}">
                @csrf <input type="hidden" name="quais" value="todas">
                <button class="btn" type="submit">Refazer todas as {{ $n }}</button>
            </form>
        @endunless
    </div>
</div>

<div class="card rolar">
    <table class="res">
        <thead><tr><th>#</th><th>Assunto</th><th>Resultado</th><th class="opc">Marquei</th><th class="opc">Gabarito</th><th class="opc">Certeza</th><th></th></tr></thead>
        <tbody>
            @foreach ($itens as $it)
                <tr>
                    <td class="n">{{ $it['n'] }}</td>
                    <td>{{ $it['assunto'] }}</td>
                    <td>
                        @if ($it['acertou'] === null)<span class="sit falta">não fiz</span>
                        @elseif ($it['acertou'])<span class="sit ok">✓ acertei</span>
                        @else<span class="sit no">✗ errei</span>@endif
                    </td>
                    <td class="opc">{{ $it['resposta'] ?? '—' }}</td>
                    <td class="opc">{{ $it['gabarito'] }}</td>
                    <td class="opc">{{ $it['certeza'] ?? '—' }}</td>
                    <td>@if ($it['tec'])<a href="{{ $it['tec'] }}" target="_blank" rel="noopener">TEC</a>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if ($rodadas->count() > 1)
    <h2 class="sec">Rodadas deste caderno</h2>
    <div class="card rolar">
        <table class="res">
            <thead><tr><th>Quando</th><th>Questões</th><th>Resultado</th><th></th></tr></thead>
            <tbody>
                @foreach ($rodadas as $r)
                    <tr>
                        <td class="n">{{ $r['quando']->format('d/m/Y H:i') }}</td>
                        <td>{{ $r['n'] }}</td>
                        <td>{{ $r['certas'] }}/{{ $r['feitas'] }}{{ $r['terminada'] ? '' : ' · em andamento' }}</td>
                        <td>
                            @if ($r['id'] === $rodada->id)<b>esta</b>
                            @else<a href="{{ route('concursos.material.rodada.resultado', [$material, $r['id']]) }}">ver</a>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
