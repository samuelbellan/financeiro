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
    .nova { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line); }
    .nova label { display: grid; gap: 4px; font-size: 13px; font-weight: 600; color: var(--muted); }
    .nova select, .nova input { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 10px; padding: 8px 10px; font: inherit; font-size: 14px; }
    .nova input { width: 110px; }
    .tempo { color: var(--muted); font-size: 14px; margin: -6px 0 14px; }
    table.res a.ir { color: inherit; text-decoration: none; }
    table.res a.ir:hover { color: var(--accent, #2563eb); text-decoration: underline; }
    .motivo-sel { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; padding: 4px 6px; font: inherit; font-size: 13px; max-width: 170px; }
    .motivo-sel.vazio { color: var(--muted); }
    .motivo-sel.salvo { border-color: var(--ok); }
    .motivo-sel.falhou { border-color: var(--no); }
    small.dito { display: block; margin-top: 4px; font-size: 12.5px; color: var(--muted); white-space: pre-line; max-width: 46ch; }
    small.dito b { color: var(--accent); font-weight: 600; }
    tr.conf-linha[hidden] { display: none; }
    tr.conf-linha td { padding-top: 0; border-top: 0; }
    .conf-campos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; padding: 4px 0 10px; }
    .conf-campos label { display: block; font-size: 12.5px; font-weight: 600; color: var(--muted); margin-bottom: 3px; }
    .conf-campos textarea { width: 100%; box-sizing: border-box; min-height: 40px; resize: vertical; border: 1px solid var(--line); border-radius: 8px; padding: 6px 8px; background: var(--bg); color: var(--ink); font: inherit; font-size: 13.5px; }
    .conf-campos textarea.salvo { border-color: var(--ok); }
    .conf-campos textarea.falhou { border-color: var(--no); }
    @media (max-width: 700px) { .conf-campos { grid-template-columns: 1fr; } }
@endsection

@section('content')
@php
    $feitas = $rodada->modo === 'teste' ? count($itens) : $certas + $erradas; // no teste, em branco conta como erro
    $pct = $feitas ? (int) round(100 * $certas / $feitas) : null;
    $tom = $pct === null ? '' : ($pct >= 80 ? 'bom' : ($pct >= 60 ? 'medio' : 'ruim'));
    $n = count($itens);
    $teste = $rodada->modo === 'teste';
    $dur = fn (?int $s) => $s === null ? '—' : ($s >= 3600 ? intdiv($s, 3600) . 'h' . str_pad((string) intdiv($s % 3600, 60), 2, '0', STR_PAD_LEFT) : intdiv($s, 60) . 'min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . 's');
@endphp
<div class="cab">
    <h1>{{ $rodada->titulo }}</h1>
    <a href="{{ route('concursos.material.refazer', $material) }}">← Questões de {{ $material->titulo }}</a>
</div>

<div class="card">
    <div class="placar">
        <span class="v {{ $tom }}">{{ $certas }}/{{ $feitas }}</span>
        <span class="r">
            @if ($faltam && $teste)
                {{ $faltam }} em branco ·
            @elseif ($faltam)
                {{ $faltam }} de {{ $n }} ainda por fazer ·
            @else
                terminada {{ $rodada->terminada_em?->isToday() ? 'hoje' : 'em ' . $rodada->terminada_em?->format('d/m/Y') }} ·
            @endif
            {{ $n }} {{ $n === 1 ? 'questão' : 'questões' }} · {{ $rodada->rotuloTipo() }}{{ $teste ? ' · modo teste' : '' }}
            @if ($pct !== null) · {{ $pct }}% de acerto agora @endif
        </span>
    </div>
    @if ($teste)
        <p class="tempo">⏱ {{ $dur($rodada->tempo_seg) }} de prova{{ $n ? ' · média de ' . $dur((int) round($rodada->tempo_seg / $n)) . ' por questão' : '' }}{{ $rodada->limite_min ? ' · limite de ' . $rodada->limite_min . ' min' : '' }}</p>
    @endif
    <div class="barra-res" aria-hidden="true">
        <span class="ok" style="width: {{ $n ? 100 * $certas / $n : 0 }}%"></span>
        <span class="no" style="width: {{ $n ? 100 * $erradas / $n : 0 }}%"></span>
    </div>
    <div class="acoes">
        @if ($faltam && !$teste)
            <a class="btn main" href="{{ route('concursos.material.rodada', [$material, $rodada]) }}">Continuar (faltam {{ $faltam }})</a>
        @endif
        @if ($erradas || ($teste && $faltam))
            <form method="POST" action="{{ route('concursos.material.rodada.refazer', [$material, $rodada]) }}">
                @csrf <input type="hidden" name="quais" value="erradas">
                <button class="btn {{ $faltam && !$teste ? '' : 'main' }}" type="submit">Refazer as {{ $teste ? $erradas + $faltam : $erradas }} que errei{{ $teste && $faltam ? ' ou deixei em branco' : '' }}</button>
            </form>
        @endif
        @if ($naoFeitas)
            <form method="POST" action="{{ route('concursos.material.rodada.refazer', [$material, $rodada]) }}">
                @csrf <input type="hidden" name="quais" value="erradas_nf">
                <button class="btn" type="submit">Erradas + as {{ $naoFeitas }} que não fiz</button>
            </form>
        @endif
        <a class="btn" href="{{ route('concursos.material.rodada', [$material, $rodada]) }}">{{ $teste ? 'Ver a correção questão a questão' : 'Rever as questões' }}</a>
    </div>
    @include('concursos.material._revisar_resumo', [
        'revErradas' => $itens->where('acertou', false)->pluck('id')->values()->all(),
        'revQuestoes' => $itens->pluck('id')->values()->all(),
    ])

    <form class="nova" method="POST" action="{{ route('concursos.material.rodada.refazer', [$material, $rodada]) }}" data-nova>
        @csrf
        <label>Nova rodada com
            <select name="quais">
                <option value="erradas">as que errei nesta{{ $teste ? ' (e as em branco)' : '' }}</option>
                @if ($naoFeitas)<option value="erradas_nf" selected>as que errei + as que não fiz ({{ ($teste ? $erradas + $faltam : $erradas) + $naoFeitas }})</option>@endif
                <option value="todas">todas desta rodada ({{ $n }})</option>
                @if ($caderno)
                    @if ($caderno['erradas'])<option value="erradas_tec">as erradas no TEC ({{ $caderno['erradas'] }})</option>@endif
                    @if ($caderno['certas'] > 0)<option value="certas_tec">as certas no TEC ({{ $caderno['certas'] }})</option>@endif
                    <option value="todas_caderno">todas do caderno ({{ $caderno['total'] }})</option>
                @endif
            </select>
        </label>
        <label>Modo
            <select name="modo" data-modo>
                <option value="estudo">Estudo · corrige na hora</option>
                <option value="teste" @selected($teste)>Teste · gabarito no fim</option>
            </select>
        </label>
        <label>Limite (min)
            <input type="number" name="limite" min="1" max="600" placeholder="sem limite" value="{{ $rodada->limite_min }}" data-limite>
        </label>
        <button class="btn" type="submit">Começar</button>
    </form>
</div>

@if ($estatisticas['tentativas'])
    <div class="card">@include('concursos.material._estatisticas', ['est' => $estatisticas])</div>
@endif
<div class="card rolar">
    <table class="res">
        <thead><tr><th>#</th><th>Assunto</th><th>Resultado</th><th class="opc">Marquei</th><th class="opc">Gabarito</th><th class="opc">Certeza</th><th class="opc">Tempo</th><th class="opc">Por que errei</th><th>Questão</th></tr></thead>
        <tbody>
            @foreach ($itens as $it)
                <tr>
                    <td class="n"><a href="{{ $it['ver'] }}" title="Abrir a questão nesta bateria">{{ $it['n'] }}</a></td>
                    <td><a class="ir" href="{{ $it['ver'] }}" title="Abrir a questão nesta bateria (comentários, anotações…)">{{ $it['assunto'] }}</a>
                        @if ($it['regra'])<small class="dito"><b>🧠 Regra:</b> {{ $it['regra'] }}</small>@endif
                        @if ($it['explicacao'])<small class="dito"><b>✍ Explicação:</b> {{ $it['explicacao'] }}</small>@endif
                    </td>
                    <td>
                        @if ($it['acertou'] === null)<span class="sit falta">{{ $teste ? 'em branco' : 'não fiz' }}</span>
                        @elseif ($it['acertou'])<span class="sit ok">✓ acertei</span>
                        @else<span class="sit no">✗ errei</span>@endif
                    </td>
                    <td class="opc">{{ $it['resposta'] ?? '—' }}</td>
                    <td class="opc">{{ $it['gabarito'] }}</td>
                    <td class="opc">{{ $it['certeza'] ?? '—' }}</td>
                    <td class="opc n">{{ $it['seg'] ? $dur($it['seg']) : '—' }}</td>
                    <td class="opc">
                        @if ($it['motivo_url'])
                            <select class="motivo-sel{{ $it['motivo_chave'] ? '' : ' vazio' }}" data-n="{{ $it['n'] }}" data-motivo-url="{{ $it['motivo_url'] }}" aria-label="Por que errei a questão {{ $it['n'] }}">
                                <option value="">—</option>
                                @foreach (\App\Models\Concursos\MaterialTentativa::MOTIVOS as $k => [$nome, $desc])
                                    <option value="{{ $k }}" title="{{ $desc }}" @selected($it['motivo_chave'] === $k)>{{ $nome }}</option>
                                @endforeach
                            </select>
                        @else{{ $it['motivo'] ?? ($it['acertou'] === false ? '—' : '') }}@endif
                    </td>
                    <td>@if ($it['favorita'])<span title="favorita" style="color:#b7791f">★</span> @endif @if ($it['tec'])<a href="{{ $it['tec'] }}" target="_blank" rel="noopener" title="Abrir no TEC">{{ $it['tec_n'] }}</a>@endif</td>
                </tr>
                @if ($it['confusao_url'])
                    <tr class="conf-linha" data-conf-linha="{{ $it['n'] }}" @if ($it['motivo_chave'] !== 'confusao' && !$it['achava'] && !$it['verdade']) hidden @endif>
                        <td></td>
                        <td colspan="8">
                            <div class="conf-campos" data-conf-url="{{ $it['confusao_url'] }}">
                                <div><label for="ach-{{ $it['n'] }}">Eu achava que…</label><textarea id="ach-{{ $it['n'] }}" data-conf="achava" rows="2" maxlength="2000">{{ $it['achava'] }}</textarea></div>
                                <div><label for="ver-{{ $it['n'] }}">Na verdade…</label><textarea id="ver-{{ $it['n'] }}" data-conf="verdade" rows="2" maxlength="2000">{{ $it['verdade'] }}</textarea></div>
                            </div>
                        </td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>
</div>

@if ($rodadas->count() > 1)
    <h2 class="sec">Rodadas deste caderno</h2>
    <div class="card rolar">
        <table class="res">
            <thead><tr><th>Quando</th><th>Questões</th><th>Resultado</th><th class="opc">Tempo</th><th></th></tr></thead>
            <tbody>
                @foreach ($rodadas as $r)
                    <tr>
                        <td class="n">{{ $r['quando']->format('d/m/Y H:i') }}</td>
                        <td>{{ $r['n'] }} · {{ $r['tipo'] }}{{ $r['teste'] ? ' · teste' : '' }}</td>
                        <td>@if ($r['teste'] && !$r['terminada'])em andamento@else{{ $r['certas'] }}/{{ $r['teste'] ? $r['n'] : $r['feitas'] }}{{ $r['terminada'] ? '' : ' · em andamento' }}@endif</td>
                        <td class="opc n">{{ $r['tempo'] !== null ? $dur($r['tempo']) : '—' }}</td>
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

@section('js')
<script>
(() => {
    const f = document.querySelector('[data-nova]');
    const modo = f?.querySelector('[data-modo]'), limite = f?.querySelector('[data-limite]');
    const ajustar = () => { if (limite) limite.disabled = modo.value !== 'teste'; };
    modo?.addEventListener('change', ajustar); ajustar();

    // "Por que errei" direto na tabela: salva ao trocar
    const token = @json(csrf_token());
    document.querySelectorAll('[data-motivo-url]').forEach(sel => {
        let antes = sel.value;
        sel.addEventListener('change', async () => {
            sel.classList.remove('salvo', 'falhou');
            const corpo = new FormData(); corpo.append('_token', token); if (sel.value) corpo.append('motivo', sel.value);
            try {
                const r = await fetch(sel.dataset.motivoUrl, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
                if (!r.ok) throw new Error(r.status);
                antes = sel.value;
                sel.classList.toggle('vazio', !sel.value);
                sel.classList.add('salvo');
                const linha = document.querySelector(`[data-conf-linha="${sel.dataset.n}"]`);
                if (linha && sel.value === 'confusao') { linha.hidden = false; linha.querySelector('textarea').focus(); }
                else if (linha && ![...linha.querySelectorAll('textarea')].some(t => t.value.trim())) linha.hidden = true;
            } catch (err) {
                sel.value = antes; sel.classList.add('falhou');
                alert('Não consegui salvar a causa do erro.');
            }
        });
    });

    // Confusão conceitual: "eu achava" / "na verdade" salvam ao sair do campo (Caderno de confusões)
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
            } catch (err) { campos.forEach(t => t.classList.add('falhou')); }
        });
    });
})();
</script>
@endsection
