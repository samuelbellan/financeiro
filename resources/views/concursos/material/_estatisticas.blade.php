{{-- Estatísticas da resolução no app ($est = EstatisticasResolucao::de). $favoritasUrl opcional. --}}
@php
    $dur = fn (?int $s) => \App\Services\Concursos\EstatisticasResolucao::duracao($s);
    $tomE = fn (?int $v) => $v === null ? '' : ($v >= 80 ? 'bom' : ($v >= 60 ? 'medio' : 'ruim'));
    $maxM = max(1, (int) $est['motivos']->max('n'));
@endphp
<style>
    .estat { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 18px 24px; }
    .estat h3 { font-size: 13px; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); margin: 0 0 8px; }
    .estat .linha { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 10px; align-items: center; font-size: 14px; padding: 3px 0; }
    .estat .linha .barra-m { grid-column: 1 / -1; height: 5px; border-radius: 99px; background: var(--line); overflow: hidden; }
    .estat .linha .barra-m i { display: block; height: 100%; background: var(--no); }
    .estat .n { font-variant-numeric: tabular-nums; color: var(--muted); white-space: nowrap; }
    .estat .n b.bom { color: var(--ok); } .estat .n b.medio { color: var(--warn); } .estat .n b.ruim { color: var(--no); }
    .estat .vazio { font-size: 13px; color: var(--muted); margin: 0; }
    .estat .dica-e { font-size: 12px; color: var(--muted); margin: 6px 0 0; }
</style>
<div class="estat">
    <div>
        <h3>Por que errei</h3>
        @forelse ($est['motivos'] as $m)
            <div class="linha" title="{{ $m['desc'] }}"><span>{{ $m['nome'] }}</span><span class="n">{{ $m['n'] }} · {{ round($m['n'] / max(1, $est['com_motivo']) * 100) }}%</span><span class="barra-m"><i style="width: {{ $m['n'] / $maxM * 100 }}%"></i></span></div>
        @empty
            <p class="vazio">Nenhuma causa marcada ainda. Depois de errar, escolha o motivo embaixo do resultado.</p>
        @endforelse
        @if ($est['erradas'] && $est['com_motivo'] < $est['erradas'])<p class="dica-e">{{ $est['erradas'] - $est['com_motivo'] }} de {{ $est['erradas'] }} erros sem causa marcada.</p>@endif
    </div>
    <div>
        <h3>Tempo por questão</h3>
        @if ($est['tempo']['n'])
            <div class="linha"><span>Média</span><span class="n"><b>{{ $dur($est['tempo']['media']) }}</b></span></div>
            <div class="linha"><span>Nas que acertei</span><span class="n">{{ $dur($est['tempo']['acertos']) }}</span></div>
            <div class="linha"><span>Nas que errei</span><span class="n">{{ $dur($est['tempo']['erros']) }}</span></div>
            <p class="dica-e">{{ $est['tempo']['n'] }} {{ $est['tempo']['n'] === 1 ? 'questão cronometrada' : 'questões cronometradas' }} · {{ $dur($est['tempo']['total']) }} no total</p>
        @else
            <p class="vazio">Ainda sem tempo medido. O cronômetro de cada questão aparece em cima dela.</p>
        @endif
    </div>
    <div>
        <h3>Certeza da resposta</h3>
        @forelse ($est['certezas'] as $c)
            <div class="linha"><span>{{ $c['nome'] }}</span><span class="n">{{ $c['n'] }} · <b class="{{ $tomE($c['pct']) }}">{{ $c['pct'] }}%</b> de acerto</span></div>
        @empty
            <p class="vazio">Sem respostas ainda.</p>
        @endforelse
    </div>
    <div>
        <h3>Certeza por alternativa</h3>
        @forelse ($est['selos'] as $s)
            <div class="linha"><span>{{ $s['nome'] }}</span><span class="n">{{ $s['n'] }} · <b class="{{ $tomE($s['pct']) }}">{{ $s['pct'] }}%</b> de acerto</span></div>
        @empty
            <p class="vazio">Nenhuma marcada. Use ✓ ? ✗ ao lado das alternativas antes de responder (opcional).</p>
        @endforelse
        @if ($est['com_selos'])<p class="dica-e">em {{ $est['com_selos'] }} {{ $est['com_selos'] === 1 ? 'resposta' : 'respostas' }} · "✗" conta como certo quando a alternativa era mesmo errada</p>@endif
        @isset($favoritasUrl)
            @if ($est['favoritas'])<p class="dica-e"><a href="{{ $favoritasUrl }}">★ {{ $est['favoritas'] }} {{ $est['favoritas'] === 1 ? 'favorita' : 'favoritas' }} →</a></p>@endif
        @endisset
    </div>
</div>
