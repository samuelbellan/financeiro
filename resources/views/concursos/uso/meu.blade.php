@extends('concursos.layout')

@section('title', 'Meu uso')

@php
    use App\Services\Concursos\MeuUso;

    $escala = $u['escala'];
    $areas = MeuUso::AREAS;
    $slot = array_flip(array_keys($areas)); // área => posição fixa na paleta

    // 5h36 · 42 min · 40s
    $h = function (int $s, bool $curto = false) {
        if ($s < 60) return $s > 0 ? $s . 's' : '0 min';
        $m = intdiv($s + 30, 60);
        if ($m < 60) return $m . ' min';
        return intdiv($m, 60) . 'h' . str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
    };
    $pct = fn ($a, $b) => $b ? (int) round(100 * $a / $b) : 0;
    $link = fn (string $esc, $data) => route('concursos.meu-uso', ['escala' => $esc, 'data' => $data->toDateString()]);

    // Variação contra o período anterior.
    $delta = function ($atual, $antes, string $tipo = 'pct') {
        if ($atual === null || $antes === null) return null;
        if ($tipo === 'pp') { $d = $atual - $antes; return ['txt' => ($d > 0 ? '+' : '') . $d . ' p.p.', 'sobe' => $d > 0, 'igual' => $d == 0]; }
        if (!$antes) return $atual ? ['txt' => 'novo', 'sobe' => true, 'igual' => false] : null;
        $d = (int) round(100 * ($atual - $antes) / $antes);
        return ['txt' => ($d > 0 ? '+' : '') . $d . '%', 'sobe' => $d > 0, 'igual' => $d === 0];
    };
    $nomeAnterior = $u['comparaParcial']
        ? ['dia' => 'ontem até esta hora', 'semana' => 'o mesmo trecho da semana passada', 'mes' => 'o mesmo trecho do mês passado'][$escala]
        : ['dia' => 'o dia anterior', 'semana' => 'a semana anterior', 'mes' => 'o mês anterior'][$escala];

    $ini = $u['ini']->locale('pt_BR');
    $titulo = match ($escala) {
        'dia' => $u['ehAtual'] ? 'Hoje, ' . $ini->isoFormat('D [de] MMMM') : ucfirst($ini->isoFormat('dddd, D [de] MMMM')),
        'semana' => $ini->isoFormat('D MMM') . ' – ' . $u['fim']->locale('pt_BR')->isoFormat('D MMM YYYY'),
        default => ucfirst($ini->isoFormat('MMMM [de] YYYY')),
    };

    $a = $u['atual']; $p = $u['anterior'];
    $baldes = $u['baldes'];
    $maxBalde = max(1, collect($baldes)->max('tela_s'));
    // Passo do eixo: o menor "redondo" que caiba em até 4 linhas.
    $passos = [300, 600, 900, 1800, 3600, 7200, 10800, 14400, 21600, 28800];
    $passo = collect($passos)->first(fn ($s) => $maxBalde / $s <= 4) ?? 36000;
    $topo = max($passo, (int) ceil($maxBalde / $passo) * $passo);
    $maxQ = max(1, collect($baldes)->max('questoes'));

    $diasBase = max(1, $escala === 'dia' ? 1 : ($u['diasCorridos'] ?: 1));
    $t = $u['telas']; $q = $u['questoes']; $f = $u['flash']; $c = $u['crono'];
@endphp

@section('css')
    /* Paleta categórica fixa por área (a cor segue a área, nunca a posição na lista). */
    .viz { --s0: #257de0; --s1: #f47230; --s2: #00b894; --s3: #f2a600; --s4: #ee7fac; --s5: #008a17; --s6: #6a4ce2; --seq: #257de0; }
    :root[data-theme=dark] .viz { --s0: #338ced; --s1: #e76624; --s2: #00a888; --s3: #d28e05; --s4: #e24d8b; --s5: #0aac23; --s6: #9887ef; --seq: #338ced; }
    .a0 { --c: var(--s0); } .a1 { --c: var(--s1); } .a2 { --c: var(--s2); } .a3 { --c: var(--s3); } .a4 { --c: var(--s4); } .a5 { --c: var(--s5); } .a6 { --c: var(--s6); }

    .wrap { max-width: 1040px; }
    h2 { font-size: 16px; margin: 0; }
    .card { animation: surgir .35s var(--mola) both; }
    .card-h { display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
    .card-h .sub { color: var(--muted); font-size: 13px; }
    .card-h .dir { margin-left: auto; }
    .num { font-variant-numeric: tabular-nums; }

    /* topo: escala + navegação */
    .cab { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 18px; }
    .cab h1 { font-size: 22px; margin: 0; letter-spacing: -.01em; }
    .cab .quando { color: var(--muted); font-size: 14px; font-weight: 500; }
    .seg { display: inline-flex; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 3px; gap: 2px; }
    .seg a { padding: 6px 14px; border-radius: 9px; text-decoration: none; color: var(--muted); font-weight: 600; font-size: 14px; transition: background-color .15s, color .15s; }
    .seg a[aria-current=true] { background: var(--accent); color: var(--accent-ink); }
    .nav { display: inline-flex; align-items: center; gap: 6px; margin-left: auto; }
    .nav a, .nav span.off { width: 34px; height: 34px; display: grid; place-items: center; border-radius: 10px; border: 1px solid var(--line); background: var(--card); color: var(--ink); text-decoration: none; font-weight: 700; }
    .nav span.off { opacity: .35; }
    .nav a.hoje { width: auto; padding: 0 12px; font-size: 13px; }

    /* KPIs */
    .kpis { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-bottom: 16px; }
    .kpi { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 16px; position: relative; overflow: hidden; animation: surgir .35s var(--mola) both; }
    .kpi .r { font-size: 13px; color: var(--muted); font-weight: 600; display: flex; align-items: center; gap: 6px; }
    .kpi .v { font-size: 30px; font-weight: 700; line-height: 1.15; margin: 6px 0 4px; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
    .kpi .v small { font-size: 15px; font-weight: 600; color: var(--muted); letter-spacing: 0; }
    .kpi .x { font-size: 13px; color: var(--muted); }
    .kpi .ic { width: 26px; height: 26px; border-radius: 8px; display: grid; place-items: center; font-size: 14px; background: var(--accent-soft); }
    .delta { display: inline-flex; align-items: center; gap: 3px; font-weight: 700; font-size: 12px; padding: 2px 7px; border-radius: 99px; background: var(--line); color: var(--muted); }
    .delta.sobe { background: var(--ok-soft); color: var(--ok); }
    .delta.desce { background: var(--no-soft); color: var(--no); }
    .mini { display: flex; height: 6px; border-radius: 99px; overflow: hidden; gap: 2px; margin-top: 10px; background: var(--line); }
    .mini > span { display: block; height: 100%; }
    .fogo { font-size: 30px; }

    /* gráfico principal: barras empilhadas por área */
    .legenda { display: flex; flex-wrap: wrap; gap: 6px 14px; font-size: 13px; color: var(--muted); }
    .legenda span { display: inline-flex; align-items: center; gap: 6px; }
    .legenda i, .pt { width: 10px; height: 10px; border-radius: 3px; background: var(--c); display: inline-block; flex: none; }
    .grafico { position: relative; display: grid; grid-template-columns: 44px 1fr; gap: 6px; margin-top: 8px; }
    .eixo { position: relative; height: 220px; font-size: 11px; color: var(--muted); }
    .eixo span { position: absolute; right: 0; transform: translateY(50%); font-variant-numeric: tabular-nums; }
    .plot { position: relative; height: 220px; }
    .plot .gl { position: absolute; left: 0; right: 0; border-top: 1px dashed var(--line); }
    .plot .gl.base { border-top-style: solid; }
    .barras { position: absolute; inset: 0; display: grid; gap: 3px; align-items: end; }
    .col { height: 100%; display: flex; flex-direction: column-reverse; gap: 2px; justify-content: flex-start; border-radius: 6px; text-decoration: none; position: relative; outline-offset: 2px; }
    .col:hover, .col:focus-visible { background: color-mix(in srgb, var(--accent) 8%, transparent); }
    .col .sg { background: var(--c); width: 62%; margin: 0 auto; min-height: 2px; }
    .col .sg:last-child { border-radius: 4px 4px 0 0; }
    .col.vazia::after { content: ''; position: absolute; bottom: 0; left: 35%; right: 35%; height: 2px; border-radius: 2px; background: var(--line); }
    .col.futuro { opacity: .35; }
    .rotulos { display: grid; gap: 3px; margin-left: 50px; font-size: 11px; color: var(--muted); text-align: center; margin-top: 6px; font-variant-numeric: tabular-nums; }
    .rotulos span.fds { color: color-mix(in srgb, var(--muted) 60%, transparent); }
    .rotulos span.hoje { color: var(--accent); font-weight: 700; }
    .qrow { display: grid; gap: 3px; margin-left: 50px; height: 44px; align-items: end; margin-top: 10px; }
    .qcol { display: flex; flex-direction: column-reverse; gap: 2px; height: 100%; justify-content: flex-start; align-items: center; }
    .qcol .ok, .qcol .no { width: 62%; min-height: 0; }
    .qcol .ok { background: var(--ok); border-radius: 0; }
    .qcol .no { background: var(--no); border-radius: 3px 3px 0 0; }
    .qcol .ok:last-child { border-radius: 3px 3px 0 0; }
    .qlabel { display: flex; align-items: center; gap: 10px; font-size: 12px; color: var(--muted); margin: 14px 0 0 50px; }
    .qlabel i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }

    /* linha do tempo do dia */
    .linha { position: relative; height: 46px; background: color-mix(in srgb, var(--line) 45%, transparent); border-radius: 10px; margin-top: 4px; }
    .linha .bl { position: absolute; top: 6px; bottom: 6px; background: var(--c); border-radius: 6px; min-width: 4px; box-shadow: 0 0 0 2px var(--card); }
    .linha .cr { position: absolute; bottom: -10px; height: 5px; background: var(--ink); opacity: .55; border-radius: 3px; }
    .horas { display: flex; justify-content: space-between; font-size: 11px; color: var(--muted); margin-top: 14px; font-variant-numeric: tabular-nums; }
    .sess { display: grid; grid-template-columns: 110px 1fr auto; gap: 10px; padding: 10px 0; border-top: 1px solid var(--line); font-size: 14px; align-items: center; }
    .sess:first-of-type { border-top: 0; }
    .sess .tl { font-size: 13px; color: var(--muted); }
    .tag { font-size: 11px; color: var(--muted); border: 1px solid var(--line); border-radius: 99px; padding: 1px 7px; margin-left: 4px; white-space: nowrap; }

    /* mapa de calor e calendário */
    .calor { display: grid; grid-template-columns: 30px repeat(24, minmax(0, 1fr)); gap: 3px; font-size: 11px; color: var(--muted); }
    .calor .cel { aspect-ratio: 1; border-radius: 4px; background: color-mix(in srgb, var(--seq) var(--i), color-mix(in srgb, var(--line) 55%, var(--card))); }
    .calor .lh { text-align: left; white-space: nowrap; overflow: visible; font-variant-numeric: tabular-nums; }
    .calor .ld { display: flex; align-items: center; }
    .escala-cor { display: flex; align-items: center; gap: 4px; font-size: 11px; color: var(--muted); }
    .escala-cor i { width: 14px; height: 10px; border-radius: 3px; display: inline-block; }
    .cal { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; }
    .cal .dow { font-size: 11px; color: var(--muted); text-align: center; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; }
    .cal a, .cal .vazio { border-radius: 10px; min-height: 62px; padding: 6px 8px; text-decoration: none; color: var(--ink); display: flex; flex-direction: column; justify-content: space-between;
        background: color-mix(in srgb, var(--seq) var(--i, 0%), color-mix(in srgb, var(--line) 40%, var(--card))); transition: transform .12s var(--mola); }
    .cal a:hover { transform: translateY(-2px); }
    .cal a.forte { color: #fff; }
    .cal a.hoje { box-shadow: 0 0 0 2px var(--accent); }
    .cal a.futuro { opacity: .4; pointer-events: none; }
    .cal .vazio { background: transparent; }
    .cal .d { font-size: 12px; font-weight: 700; }
    .cal .t { font-size: 11px; font-weight: 600; font-variant-numeric: tabular-nums; opacity: .9; }

    /* listas com barras */
    .grade { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 16px; }
    .grade > .card { margin-bottom: 0; }
    .grade + .card, .grade + .grade { margin-top: 16px; }
    .hb { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 4px 10px; padding: 7px 0; font-size: 14px; align-items: center; }
    .hb .nm { display: flex; align-items: center; gap: 8px; min-width: 0; }
    .hb .nm span.tx { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .hb .vl { font-variant-numeric: tabular-nums; font-weight: 600; white-space: nowrap; }
    .hb .vl small { color: var(--muted); font-weight: 500; }
    .hb .tr { grid-column: 1 / -1; height: 6px; border-radius: 99px; background: color-mix(in srgb, var(--line) 70%, transparent); overflow: hidden; }
    .hb .tr > span { display: block; height: 100%; border-radius: 99px; background: var(--c, var(--accent)); }
    .hb a { color: inherit; text-decoration: none; }
    .hb a:hover { color: var(--accent); }
    .pilha { display: flex; height: 14px; border-radius: 99px; overflow: hidden; gap: 2px; margin: 4px 0 14px; }
    .pilha > span { background: var(--c); }
    .vazio-msg { color: var(--muted); font-size: 14px; padding: 8px 0; }

    table.q { width: 100%; border-collapse: collapse; font-size: 14px; }
    table.q th { font-size: 11px; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); font-weight: 600; text-align: left; padding: 0 6px 8px; }
    table.q td { padding: 9px 6px; border-top: 1px solid var(--line); vertical-align: middle; }
    table.q .n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .ac { display: flex; align-items: center; gap: 8px; min-width: 120px; }
    .ac .b { flex: 1; display: flex; height: 8px; gap: 2px; border-radius: 99px; overflow: hidden; background: var(--line); }
    .ac .b .ok { background: var(--ok); } .ac .b .no { background: var(--no); }
    .ac .p { font-variant-numeric: tabular-nums; font-weight: 700; width: 38px; text-align: right; font-size: 13px; }

    .chips { display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 10px; }
    .chip { border: 1px solid var(--line); border-radius: 12px; padding: 10px 12px; }
    .chip .v { font-size: 22px; font-weight: 700; font-variant-numeric: tabular-nums; line-height: 1.2; }
    .chip .r { font-size: 12px; color: var(--muted); }

    /* dica flutuante */
    #dica { position: fixed; z-index: 50; pointer-events: none; background: var(--ink); color: var(--bg); font-size: 12px; line-height: 1.45; padding: 8px 10px; border-radius: 10px;
            box-shadow: 0 8px 24px rgba(0,0,0,.18); white-space: pre-line; max-width: 260px; opacity: 0; transform: translateY(4px); transition: opacity .12s, transform .12s; }
    #dica.on { opacity: 1; transform: none; }
    #dica b { font-weight: 700; }

    @media (max-width: 640px) {
        .kpis { grid-template-columns: 1fr 1fr; gap: 10px; } .kpi { padding: 12px; } .kpi:last-child { grid-column: 1 / -1; }
        .kpi .v { font-size: 24px; }
        .nav { margin-left: 0; }
        .calor { grid-template-columns: 26px repeat(24, minmax(0, 1fr)); gap: 2px; }
        .sess { grid-template-columns: 88px 1fr; } .sess .dur { grid-column: 2; }
        .rotulos { font-size: 9px; }
    }
@endsection

@section('content')
<div class="viz">
    <div class="cab">
        <div>
            <h1>Meu uso</h1>
            <div class="quando">{{ $titulo }}</div>
        </div>
        <nav class="seg" aria-label="Escala">
            @foreach (MeuUso::ESCALAS as $k => $nome)
                <a href="{{ $link($k, $u['ehAtual'] ? now(config('concursos.fuso'))->startOfDay() : $u['ini']) }}" @if ($k === $escala) aria-current="true" @endif>{{ $nome }}</a>
            @endforeach
        </nav>
        <nav class="nav" aria-label="Período">
            <a href="{{ $link($escala, $u['anteriorRef']) }}" title="Período anterior" aria-label="Período anterior">‹</a>
            @if ($u['proximoRef'])
                <a href="{{ $link($escala, $u['proximoRef']) }}" title="Próximo período" aria-label="Próximo período">›</a>
            @else
                <span class="off" aria-hidden="true">›</span>
            @endif
            @unless ($u['ehAtual'])<a class="hoje" href="{{ route('concursos.meu-uso', ['escala' => $escala]) }}">{{ ['dia' => 'Hoje', 'semana' => 'Esta semana', 'mes' => 'Este mês'][$escala] }}</a>@endunless
        </nav>
    </div>

    {{-- ===== KPIs ===== --}}
    @php
        $dT = $delta($a['tela_s'], $p['tela_s']);
        $dQ = $delta($a['questoes'], $p['questoes']);
        $dA = $delta($a['acerto'], $p['acerto'], 'pp');
        $dC = $delta($a['crono_s'], $p['crono_s']);
        $badge = fn ($d) => $d ? '<span class="delta ' . ($d['igual'] ? '' : ($d['sobe'] ? 'sobe' : 'desce')) . '" title="Comparado com ' . e($nomeAnterior) . '">' . ($d['igual'] ? '=' : ($d['sobe'] ? '▲' : '▼')) . ' ' . e($d['txt']) . '</span>' : '';
    @endphp
    <p class="muted small" style="margin:-8px 2px 10px">Setas comparam com {{ $nomeAnterior }}.</p>
    <div class="kpis">
        <div class="kpi">
            <div class="r"><span class="ic">🖥️</span> Tempo de tela</div>
            <div class="v">{{ $h($a['tela_s']) }}</div>
            <div class="x">{!! $badge($dT) !!} vs {{ $h($p['tela_s']) }}</div>
            @if ($a['tela_s'])
                <div class="mini" aria-hidden="true">
                    @foreach ($t['por_area'] as $ar => $s)<span class="a{{ $slot[$ar] }}" style="background:var(--c);width:{{ max(1, $pct($s, $t['total_s'])) }}%"></span>@endforeach
                </div>
            @endif
        </div>
        <div class="kpi">
            <div class="r"><span class="ic">✍️</span> Questões feitas</div>
            <div class="v">{{ $a['questoes'] }}</div>
            <div class="x">{!! $badge($dQ) !!} vs {{ $p['questoes'] }}@if ($q['total']) · <b style="color:var(--ok)">{{ $q['acertos'] }} ✓</b> <b style="color:var(--no)">{{ $q['erros'] }} ✗</b>@endif</div>
            @if ($q['total'])
                <div class="mini" aria-hidden="true"><span style="background:var(--ok);width:{{ $pct($q['acertos'], $q['total']) }}%"></span><span style="background:var(--no);flex:1"></span></div>
            @endif
        </div>
        <div class="kpi">
            <div class="r"><span class="ic">🎯</span> Acerto</div>
            <div class="v">{{ $a['acerto'] !== null ? $a['acerto'] . '%' : '—' }}</div>
            <div class="x">{!! $badge($dA) !!} vs {{ $p['acerto'] !== null ? $p['acerto'] . '%' : '—' }}</div>
            @if ($q['tempo_medio'])<div class="x" style="margin-top:6px">⏱ {{ $h($q['tempo_medio']) }} por questão · melhor sequência {{ $q['melhor_seq'] }} ✓</div>@endif
        </div>
        <div class="kpi">
            <div class="r"><span class="ic">⏲️</span> Cronometrado</div>
            <div class="v">{{ $h($a['crono_s']) }}</div>
            <div class="x">{!! $badge($dC) !!} vs {{ $h($p['crono_s']) }}</div>
            <div class="x" style="margin-top:6px">timer do /estudos{{ $c['por_tipo'] ? ' · mais em ' . mb_strtolower(array_key_first($c['por_tipo'])) : '' }}</div>
        </div>
        <div class="kpi">
            @if ($escala === 'dia')
                <div class="r"><span class="ic">🔥</span> Sequência</div>
                <div class="v">{{ $u['sequencia']['dias'] }} <small>{{ $u['sequencia']['dias'] === 1 ? 'dia' : 'dias' }} seguidos</small></div>
                <div class="x">@if ($t['primeiro'])das {{ $t['primeiro']->format('H:i') }} às {{ $t['ultimo']->format('H:i') }} · {{ count($t['sessoes']) }} {{ count($t['sessoes']) === 1 ? 'sessão' : 'sessões' }}@else{{ $u['sequencia']['hoje'] ? 'já estudou hoje' : 'abra uma tela hoje para manter' }}@endif</div>
            @else
                <div class="r"><span class="ic">📅</span> Dias ativos</div>
                <div class="v">{{ $u['diasAtivos'] }}<small>/{{ $u['diasCorridos'] }}</small></div>
                <div class="x">média {{ $h(intdiv($a['tela_s'], $diasBase)) }} de tela e {{ round($a['questoes'] / $diasBase, 1) }} questões/dia · 🔥 {{ $u['sequencia']['dias'] }} dias seguidos</div>
            @endif
        </div>
    </div>

    {{-- ===== Gráfico principal ===== --}}
    <div class="card">
        <div class="card-h">
            <h2>{{ $escala === 'dia' ? 'Tempo de tela por hora' : 'Tempo de tela por dia' }}</h2>
            <span class="sub">por área do módulo{{ $escala !== 'dia' ? ' · toque num dia para abrir' : '' }}</span>
            <div class="legenda dir">
                @foreach ($areas as $k => $nome)
                    @if (($t['por_area'][$k] ?? 0) > 0)<span class="a{{ $slot[$k] }}"><i></i>{{ $nome }}</span>@endif
                @endforeach
            </div>
        </div>
        @php $nb = count($baldes); @endphp
        <div class="grafico">
            <div class="eixo" aria-hidden="true">
                @for ($v = 0; $v <= $topo; $v += $passo)
                    <span style="bottom: {{ 100 * $v / $topo }}%">{{ $v >= 3600 ? ($v / 3600) . 'h' : ($v / 60) . 'm' }}</span>
                @endfor
            </div>
            <div class="plot">
                @for ($v = 0; $v <= $topo; $v += $passo)
                    <div class="gl {{ $v === 0 ? 'base' : '' }}" style="bottom: {{ 100 * $v / $topo }}%"></div>
                @endfor
                <div class="barras" style="grid-template-columns: repeat({{ $nb }}, 1fr)">
                    @foreach ($baldes as $b)
                        @php
                            $dica = '<b>' . e($b['longo']) . '</b>' . "\n" . 'Tela: ' . $h($b['tela_s']);
                            foreach ($areas as $k => $nome) { if (($b['areas'][$k] ?? 0) > 0) $dica .= "\n" . '• ' . e($nome) . ': ' . $h($b['areas'][$k]); }
                            if ($b['questoes']) $dica .= "\n" . 'Questões: ' . $b['questoes'] . ' (' . $pct($b['acertos'], $b['questoes']) . '% acerto)';
                            if ($b['crono_s']) $dica .= "\n" . 'Cronometrado: ' . $h($b['crono_s']);
                            if ($b['flash']) $dica .= "\n" . 'Flashcards: ' . $b['flash'];
                            $tag = $escala === 'dia' ? 'div' : 'a';
                        @endphp
                        <{{ $tag }} class="col {{ $b['tela_s'] ? '' : 'vazia' }} {{ !empty($b['futuro']) ? 'futuro' : '' }}" @if ($tag === 'a') href="{{ $link('dia', $b['inicio']) }}" @else tabindex="0" @endif data-dica="{{ $dica }}" aria-label="{{ $b['longo'] }}: {{ $h($b['tela_s']) }}">
                            @foreach ($areas as $k => $nome)
                                @if (($b['areas'][$k] ?? 0) > 0)
                                    <span class="sg a{{ $slot[$k] }}" style="height: {{ 100 * $b['areas'][$k] / $topo }}%"></span>
                                @endif
                            @endforeach
                        </{{ $tag }}>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="rotulos" style="grid-template-columns: repeat({{ $nb }}, 1fr)" aria-hidden="true">
            @foreach ($baldes as $i => $b)
                <span @class(['fds' => !empty($b['fds']), 'hoje' => !empty($b['hoje'])])>{{ $escala === 'dia' ? ($i % 3 === 0 ? $b['rotulo'] : '') : $b['rotulo'] }}</span>
            @endforeach
        </div>
        @if ($q['total'])
            <div class="qlabel"><i style="background:var(--ok)"></i>acertos <i style="background:var(--no)"></i>erros — questões {{ $escala === 'dia' ? 'por hora' : 'por dia' }} (máx. {{ $maxQ }})</div>
            <div class="qrow" style="grid-template-columns: repeat({{ $nb }}, 1fr)">
                @foreach ($baldes as $b)
                    <div class="qcol" data-dica="<b>{{ e($b['longo']) }}</b>&#10;{{ $b['questoes'] }} questões · {{ $b['acertos'] }} ✓ {{ $b['questoes'] - $b['acertos'] }} ✗">
                        @if ($b['acertos'])<span class="ok" style="height: {{ 100 * $b['acertos'] / $maxQ }}%"></span>@endif
                        @if ($b['questoes'] - $b['acertos'])<span class="no" style="height: {{ 100 * ($b['questoes'] - $b['acertos']) / $maxQ }}%"></span>@endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ===== Dia: linha do tempo das sessões | Semana/Mês: calendário e mapa de calor ===== --}}
    @if ($escala === 'dia')
        <div class="card">
            <div class="card-h"><h2>Linha do tempo</h2><span class="sub">sessões de estudo (pausas de até {{ MeuUso::PAUSA_SESSAO_MIN }} min contam na mesma) · maior: {{ $h($t['maior_sessao_s']) }}</span></div>
            @php $s0 = $u['ini']->getTimestamp(); $dur = 86400; @endphp
            <div class="linha">
                @foreach ($t['sessoes'] as $s)
                    @php
                        $l = 100 * max(0, $s['inicio']->getTimestamp() - $s0) / $dur;
                        $w = 100 * max(60, min($s0 + $dur, $s['fim']->getTimestamp()) - max($s0, $s['inicio']->getTimestamp())) / $dur;
                        $dd = '<b>' . $s['inicio']->format('H:i') . '–' . $s['fim']->format('H:i') . '</b> · ' . $h($s['s']) . ' à vista';
                        foreach ($s['areas'] as $k => $v) { if ($v > 0) $dd .= "\n• " . e($areas[$k]) . ': ' . $h($v); }
                    @endphp
                    <span class="bl a{{ $slot[$s['area']] }}" style="left: {{ $l }}%; width: {{ $w }}%" data-dica="{{ $dd }}"></span>
                @endforeach
            </div>
            <div class="horas" aria-hidden="true">@foreach ([0, 3, 6, 9, 12, 15, 18, 21, 24] as $hh)<span>{{ sprintf('%02d', $hh) }}h</span>@endforeach</div>
            <div style="margin-top:14px">
                @forelse (array_reverse($t['sessoes']) as $s)
                    <div class="sess">
                        <div><b class="num">{{ $s['inicio']->format('H:i') }}–{{ $s['fim']->format('H:i') }}</b><div class="tl">{{ $s['dispositivo'] === 'celular' ? '📱 celular' : '💻 computador' }}</div></div>
                        <div>
                            <div class="pilha" style="margin:0 0 6px;height:8px">@foreach ($s['areas'] as $k => $v)@if ($v > 0)<span class="a{{ $slot[$k] }}" style="flex: {{ $v }}"></span>@endif @endforeach</div>
                            <div class="tl">{{ implode(' · ', array_slice($s['telas'], 0, 6)) }}{{ count($s['telas']) > 6 ? ' …' : '' }}</div>
                        </div>
                        <div class="dur num" style="font-weight:700">{{ $h($s['s']) }}</div>
                    </div>
                @empty
                    <p class="vazio-msg">Nenhuma tela aberta neste dia.</p>
                @endforelse
            </div>
        </div>
    @else
        <div class="grade">
            @if ($escala === 'mes')
                @php $maxDia = max(1, collect($baldes)->max('tela_s')); @endphp
                <div class="card">
                    <div class="card-h"><h2>Calendário</h2><span class="sub">cor = tempo de tela no dia</span></div>
                    <div class="cal">
                        @foreach (['seg', 'ter', 'qua', 'qui', 'sex', 'sáb', 'dom'] as $dw)<div class="dow">{{ $dw }}</div>@endforeach
                        @for ($i = 1; $i < $u['ini']->isoWeekday(); $i++)<div class="vazio"></div>@endfor
                        @foreach ($baldes as $b)
                            @php $int = $b['tela_s'] ? 12 + (int) round(78 * $b['tela_s'] / $maxDia) : 0; @endphp
                            <a href="{{ $link('dia', $b['inicio']) }}" style="--i: {{ $int }}%" @class(['forte' => $int >= 55, 'hoje' => $b['hoje'], 'futuro' => $b['futuro']])
                               data-dica="<b>{{ e($b['longo']) }}</b>&#10;Tela: {{ $h($b['tela_s']) }}&#10;Questões: {{ $b['questoes'] }}{{ $b['questoes'] ? ' (' . $pct($b['acertos'], $b['questoes']) . '%)' : '' }}&#10;Cronometrado: {{ $h($b['crono_s']) }}">
                                <span class="d">{{ $b['rotulo'] }}</span>
                                <span class="t">{{ $b['tela_s'] ? $h($b['tela_s']) : '' }}@if ($b['questoes'])<br>{{ $b['questoes'] }}q @endif</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="card">
                @php $maxC = max(1, max($t['calor'] ?: [0])); @endphp
                <div class="card-h"><h2>Quando você estuda</h2><span class="sub">tempo de tela por dia da semana e hora</span></div>
                <div class="calor">
                    <span></span>
                    @for ($hh = 0; $hh < 24; $hh++)<span class="lh">{{ $hh % 3 === 0 ? $hh . 'h' : '' }}</span>@endfor
                    @foreach (['Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb', 'Dom'] as $i => $dw)
                        <span class="ld">{{ $dw }}</span>
                        @for ($hh = 0; $hh < 24; $hh++)
                            @php $v = $t['calor'][($i + 1) . '-' . $hh] ?? 0; @endphp
                            <span class="cel" style="--i: {{ $v ? 15 + (int) round(85 * $v / $maxC) : 0 }}%" @if ($v) data-dica="<b>{{ $dw }}, {{ sprintf('%02d', $hh) }}h</b>&#10;{{ $h($v) }} de tela" @endif></span>
                        @endfor
                    @endforeach
                </div>
                <div class="escala-cor" style="margin-top:10px;justify-content:flex-end">menos
                    @foreach ([0, 25, 50, 75, 100] as $i)<i style="background: color-mix(in srgb, var(--seq) {{ $i }}%, color-mix(in srgb, var(--line) 55%, var(--card)))"></i>@endforeach mais
                </div>
                @php
                    $porHora = [];
                    foreach ($t['calor'] as $k => $v) { $hh = (int) explode('-', $k)[1]; $porHora[$hh] = ($porHora[$hh] ?? 0) + $v; }
                    arsort($porHora); $pico = array_key_first($porHora);
                    $porDw = [];
                    foreach ($t['calor'] as $k => $v) { $dw = (int) explode('-', $k)[0]; $porDw[$dw] = ($porDw[$dw] ?? 0) + $v; }
                    arsort($porDw); $diaPico = array_key_first($porDw);
                @endphp
                @if ($pico !== null)
                    <p class="muted small" style="margin:10px 0 0">Pico às <b>{{ sprintf('%02d', $pico) }}h</b>; dia que mais rende: <b>{{ ['', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado', 'domingo'][$diaPico] }}</b>. Maior sessão: <b>{{ $h($t['maior_sessao_s']) }}</b> · {{ count($t['sessoes']) }} sessões.</p>
                @endif
            </div>
        </div>
    @endif

    {{-- ===== Onde foi o tempo ===== --}}
    <div class="grade" @if ($escala !== 'dia') style="margin-top:16px" @endif>
        <div class="card">
            <div class="card-h"><h2>Tempo por área</h2><span class="sub">{{ $h($t['total_s']) }} · {{ $t['aberturas'] }} telas abertas</span></div>
            @if ($t['total_s'])
                <div class="pilha">@foreach ($t['por_area'] as $k => $s)<span class="a{{ $slot[$k] }}" style="flex: {{ $s }}" data-dica="<b>{{ $areas[$k] }}</b>&#10;{{ $h($s) }} · {{ $pct($s, $t['total_s']) }}%"></span>@endforeach</div>
                @foreach ($t['por_area'] as $k => $s)
                    <div class="hb a{{ $slot[$k] }}">
                        <div class="nm"><i class="pt"></i><span class="tx">{{ $areas[$k] }}</span></div>
                        <div class="vl">{{ $h($s) }} <small>{{ $pct($s, $t['total_s']) }}%</small></div>
                    </div>
                @endforeach
                @if (count($t['dispositivos']) > 0)
                    @php $tot = max(1, array_sum($t['dispositivos'])); @endphp
                    <p class="muted small" style="margin:12px 0 0">💻 computador {{ $pct($t['dispositivos']['computador'] ?? 0, $tot) }}% · 📱 celular {{ $pct($t['dispositivos']['celular'] ?? 0, $tot) }}%</p>
                @endif
            @else
                <p class="vazio-msg">Sem tempo de tela registrado neste período.</p>
            @endif
        </div>

        <div class="card">
            <div class="card-h"><h2>Telas mais usadas</h2><span class="sub">tempo à vista · vezes abertas</span></div>
            @php $maxTela = max(1, collect($t['por_tela'])->max('s')); @endphp
            @forelse (array_slice($t['por_tela'], 0, 10) as $tl)
                <div class="hb a{{ $slot[$tl['area']] }}">
                    <div class="nm"><i class="pt"></i><span class="tx">{{ $tl['tela'] }}</span></div>
                    <div class="vl">{{ $h($tl['s']) }} <small>· {{ $tl['vezes'] }}×{{ $tl['vezes'] > 1 && $tl['s'] ? ' · ~' . $h(intdiv($tl['s'], $tl['vezes'])) . ' cada' : '' }}</small></div>
                    <div class="tr"><span style="width: {{ max(1, 100 * $tl['s'] / $maxTela) }}%"></span></div>
                </div>
            @empty
                <p class="vazio-msg">Nada ainda.</p>
            @endforelse
        </div>
    </div>

    @if ($t['capitulos'])
        <div class="card" style="margin-top:16px">
            <div class="card-h"><h2>Capítulos que você mais leu</h2><span class="sub">tempo com o capítulo à vista</span></div>
            @php $maxCap = max(1, collect($t['capitulos'])->max('s')); @endphp
            @foreach ($t['capitulos'] as $cp)
                <div class="hb" style="--c: {{ $cp['cor'] }}">
                    <div class="nm"><i class="pt"></i><a class="tx" href="{{ $cp['url'] }}" title="{{ $cp['titulo'] }}">{{ $cp['titulo'] }}</a> <span class="tag">{{ $cp['livro'] }}</span></div>
                    <div class="vl">{{ $h($cp['s']) }}</div>
                    <div class="tr"><span style="width: {{ max(1, 100 * $cp['s'] / $maxCap) }}%"></span></div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- ===== Questões ===== --}}
    <div class="grade" style="margin-top:16px">
        <div class="card">
            <div class="card-h"><h2>Questões por matéria</h2><span class="sub">{{ $q['total'] }} feitas{{ $q['tempo_total'] ? ' · ' . $h($q['tempo_total']) . ' resolvendo' : '' }}</span></div>
            @if ($q['por_livro'])
                <table class="q">
                    <thead><tr><th>Matéria</th><th class="n">Feitas</th><th>Acerto</th><th class="n">Tempo/q</th></tr></thead>
                    <tbody>
                    @foreach ($q['por_livro'] as $l)
                        @php $pc = $pct($l['ok'], $l['n']); @endphp
                        <tr>
                            <td><span style="display:inline-flex;align-items:center;gap:8px"><i class="pt" style="--c: {{ $l['cor'] }}"></i>{{ $l['titulo'] }}</span></td>
                            <td class="n">{{ $l['n'] }}</td>
                            <td><div class="ac" data-dica="{{ $l['ok'] }} certas · {{ $l['n'] - $l['ok'] }} erradas"><div class="b"><span class="ok" style="width: {{ $pc }}%"></span><span class="no" style="flex:1"></span></div><span class="p">{{ $pc }}%</span></div></td>
                            <td class="n">{{ $l['tempo_medio'] ? $h($l['tempo_medio']) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <p class="vazio-msg">Nenhuma questão neste período.</p>
            @endif
        </div>

        <div class="card">
            <div class="card-h"><h2>Por que errei</h2><span class="sub">{{ $q['erros'] }} erros · {{ array_sum($q['motivos']) }} com motivo marcado</span></div>
            @php $maxM = max(1, max($q['motivos'] ?: [0])); @endphp
            @forelse ($q['motivos'] as $m => $n)
                <div class="hb" style="--c: var(--no)">
                    <div class="nm"><span class="tx">{{ $m }}</span></div>
                    <div class="vl">{{ $n }}</div>
                    <div class="tr"><span style="width: {{ 100 * $n / $maxM }}%"></span></div>
                </div>
            @empty
                <p class="vazio-msg">{{ $q['erros'] ? 'Nenhum motivo marcado nos erros deste período.' : 'Sem erros neste período.' }}</p>
            @endforelse
            @if ($f['total'])
                <div class="card-h" style="margin:18px 0 10px"><h2>Flashcards</h2><span class="sub">{{ $f['total'] }} revisões · {{ $h($f['tempo_s']) }}</span></div>
                <div class="pilha">
                    @foreach ($f['notas'] as $nome => $n)
                        @if ($n)<span style="flex: {{ $n }}; background: {{ ['Errei' => 'var(--no)', 'Difícil' => 'var(--warn)', 'Bom' => 'var(--accent)', 'Fácil' => 'var(--ok)'][$nome] }}" data-dica="<b>{{ $nome }}</b>&#10;{{ $n }} cards"></span>@endif
                    @endforeach
                </div>
                <p class="muted small" style="margin:0">@foreach ($f['notas'] as $nome => $n){{ $nome }} {{ $n }}@if (!$loop->last) · @endif @endforeach</p>
            @endif
        </div>
    </div>

    {{-- ===== Cronômetro e ações ===== --}}
    <div class="grade" style="margin-top:16px">
        <div class="card">
            <div class="card-h"><h2>Cronômetro do /estudos</h2><span class="sub">{{ $h($c['total_s']) }} cronometrados</span></div>
            @if ($c['por_materia'])
                @php $maxCr = max(1, collect($c['por_materia'])->max('s')); @endphp
                @foreach (array_slice($c['por_materia'], 0, 8) as $mt)
                    <div class="hb" style="--c: {{ $mt['cor'] }}">
                        <div class="nm"><i class="pt"></i><span class="tx">{{ $mt['nome'] }}</span></div>
                        <div class="vl">{{ $h($mt['s']) }} <small>{{ $pct($mt['s'], $c['total_s']) }}%</small></div>
                        <div class="tr"><span style="width: {{ 100 * $mt['s'] / $maxCr }}%"></span></div>
                    </div>
                @endforeach
                <p class="muted small" style="margin:12px 0 0">Por tipo: @foreach ($c['por_tipo'] as $tp => $s)<b>{{ $tp }}</b> {{ $h($s) }}@if (!$loop->last) · @endif @endforeach</p>
            @else
                <p class="vazio-msg">Nenhuma sessão cronometrada neste período.</p>
            @endif
        </div>

        <div class="card">
            <div class="card-h"><h2>O que você fez</h2><span class="sub">ações registradas no período</span></div>
            @if ($u['acoes'])
                <div class="chips">
                    @foreach ($u['acoes'] as $nome => $n)
                        <div class="chip"><div class="v">{{ number_format($n, 0, ',', '.') }}</div><div class="r">{{ $nome }}</div></div>
                    @endforeach
                </div>
            @else
                <p class="vazio-msg">Nenhuma ação neste período.</p>
            @endif
        </div>
    </div>

    <p class="muted small" style="margin:16px 2px 0">Tempo de tela = tempo com a página à vista no navegador (aba escondida ou app em segundo plano não conta). Cronometrado = sessões do timer do /estudos. Horários no fuso {{ config('concursos.fuso') }}.</p>
</div>

<div id="dica" role="tooltip"></div>
<script>
(function () {
    var dica = document.getElementById('dica'), alvo = null;
    function mostrar(el, x, y) {
        dica.innerHTML = el.getAttribute('data-dica');
        dica.classList.add('on');
        var r = dica.getBoundingClientRect();
        var left = Math.min(innerWidth - r.width - 8, Math.max(8, x + 14));
        var top = y - r.height - 12 < 8 ? y + 16 : y - r.height - 12;
        dica.style.left = left + 'px'; dica.style.top = top + 'px';
    }
    document.addEventListener('pointermove', function (e) {
        var el = e.target.closest && e.target.closest('[data-dica]');
        if (!el) { if (alvo) { dica.classList.remove('on'); alvo = null; } return; }
        alvo = el; mostrar(el, e.clientX, e.clientY);
    });
    document.addEventListener('focusin', function (e) {
        var el = e.target.closest && e.target.closest('[data-dica]');
        if (!el) return;
        var r = el.getBoundingClientRect(); mostrar(el, r.left + r.width / 2, r.top);
    });
    document.addEventListener('focusout', function () { dica.classList.remove('on'); });
    addEventListener('scroll', function () { dica.classList.remove('on'); }, { passive: true });
})();
</script>
@endsection
