{{-- Uma questão errada da bateria. $lado: com "eu achava / na verdade"; $comTempo: tempo e certeza em destaque. --}}
@php
    $lado = $lado ?? false;
    $pegadinha = $pegadinha ?? false;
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
    @if ($pegadinha)
        <div class="peg">
            <label>O que me pegou (a pegadinha, o termo ambíguo ou o detalhe)</label>
            <textarea rows="2" maxlength="4000" data-nota="{{ $e['nota_url'] }}" data-campo="pegadinha" placeholder="ex.: a vírgula antes do “e” com sujeitos diferentes">{{ $e['nota']['pegadinha'] ?? '' }}</textarea>
        </div>
    @endif
    @if ($lado)
        {{-- Com tentativa errada no app vai para o Caderno de confusões; erro só do TEC fica na revisão. --}}
        <div class="lado" @if ($e['conf_url']) data-lado="{{ $e['conf_url'] }}" @endif>
            <div class="a"><label>Eu achava que…</label><textarea rows="2" maxlength="2000" placeholder="o que eu entendi" @unless ($e['conf_url']) data-nota="{{ $e['nota_url'] }}" data-campo="achava" @endunless>{{ $e['conf_url'] ? ($e['achava'] ?? $e['nota']['achava'] ?? '') : ($e['nota']['achava'] ?? '') }}</textarea></div>
            <div class="v"><label>O correto é…</label><textarea rows="2" maxlength="2000" placeholder="o que é de verdade" @unless ($e['conf_url']) data-nota="{{ $e['nota_url'] }}" data-campo="verdade" @endunless>{{ $e['conf_url'] ? ($e['verdade'] ?? $e['nota']['verdade'] ?? '') : ($e['nota']['verdade'] ?? '') }}</textarea></div>
        </div>
        @if (!empty($e['nota']['pegadinha']))<p class="nota">O que me pegou: {{ $e['nota']['pegadinha'] }}</p>@endif
    @endif
</div>
