{{-- Uma questão errada da bateria. $lado: com "eu achava / na verdade"; $comTempo: tempo e certeza em destaque. --}}
@php
    $lado = $lado ?? false;
    $comTempo = $comTempo ?? false;
    $seg = $e['tempo'];
    $tempoTxt = $seg === null ? null : ($seg >= 60 ? intdiv($seg, 60) . ' min ' . str_pad($seg % 60, 2, '0', STR_PAD_LEFT) . ' s' : $seg . ' s');
    $certezas = ['sei' => 'tinha certeza', 'acho' => 'achava', 'chute' => 'chutei'];
@endphp
<div class="erro{{ $e['confusao'] ? ' conf' : '' }}">
    <div class="en">{{ $e['enunciado'] }}</div>
    <div class="tags">
        @if ($comTempo && $tempoTxt)<span class="etq {{ $seg >= 180 ? 'err' : 'neutra' }}">⏱ {{ $tempoTxt }}</span>@endif
        @if ($comTempo && $e['certeza'])<span class="etq neutra">{{ $certezas[$e['certeza']] ?? $e['certeza'] }}</span>@endif
        @if ($e['motivo'])<span class="etq {{ $e['confusao'] ? 'err' : 'neutra' }}">{{ $e['motivo'] }}</span>@endif
        @if ($e['depois'] !== null)<span class="etq {{ $e['depois'] ? 'dom' : 'err' }}">{{ $e['depois'] ? '✓ acertei ao refazer' : '✗ errei de novo' }}</span>@endif
        @if ($e['capitulo'] && !$comTempo)<a href="{{ $e['capitulo']['url'] }}" target="_blank" rel="noopener" title="Capítulo do resumo">📘 {{ \Illuminate\Support\Str::limit($e['capitulo']['titulo'], 40) }}</a>@endif
        <a class="ab" href="{{ $e['questao'] }}" target="_blank" rel="noopener">Abrir a questão (comentário) ↗</a>
    </div>
    @if ($lado)
        @if ($e['conf_url'])
            <div class="lado" data-lado="{{ $e['conf_url'] }}">
                <div class="a"><label>Eu achava que…</label><textarea rows="2" maxlength="2000" placeholder="o que eu entendi">{{ $e['achava'] }}</textarea></div>
                <div class="v"><label>O correto é…</label><textarea rows="2" maxlength="2000" placeholder="o que é de verdade">{{ $e['verdade'] }}</textarea></div>
            </div>
        @else
            <p class="nota">Errada só no TEC: refaça no app para anotar o “eu achava / o correto”.</p>
        @endif
    @endif
</div>
