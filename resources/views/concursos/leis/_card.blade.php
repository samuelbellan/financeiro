{{-- Card de uma lei na página de Leis (catálogo do material ou favorita). --}}
@php
    $urlLei = route('concursos.leis.show', $l['chave']);
    $stats ??= [];
    $ementa = $l['ementa'] ?? null;
@endphp
<div class="card lei"
     data-chave="{{ $l['chave'] }}"
     data-sigla="{{ $l['sigla'] }}"
     data-nome="{{ $l['nome'] }}"
     data-grupo="{{ $nomeGrupo ?? '' }}"
     data-prefixo="{{ $l['prefixo'] ?? '' }}"
     data-url="{{ $urlLei }}">
    <div class="lei-topo">
        <span class="lei-sigla">{{ $l['sigla'] }}</span>
        <div class="lei-acoes">
            @if (!empty($tag))<span class="lei-tag">{{ $tag }}</span>@endif
            <button type="button" class="fav @if ($fav) ativo @endif" data-fav="{{ $l['chave'] }}" data-sigla="{{ $l['sigla'] }}" data-nome="{{ $l['nome'] }}" data-url="{{ $urlLei }}" data-ementa="{{ $ementa }}" aria-label="Favoritar {{ $l['sigla'] }}">{{ $fav ? '★' : '☆' }}</button>
        </div>
    </div>
    <a class="lei-link" href="{{ $urlLei }}">{{ $l['nome'] }}</a>
    @if ($ementa && $ementa !== $l['nome'])<p class="lei-ementa">{{ $ementa }}</p>@endif
    @if ($stats || (isset($l['baixada']) && !$l['baixada']) || !empty($l['revogada']))
        <div class="lei-meta">
            @if ($stats)<span class="estudo">{{ implode(' · ', $stats) }}</span>@endif
            @if (!empty($l['revogada']))<span class="revogada">Revogada</span>@endif
            @if (isset($l['baixada']) && !$l['baixada'])<span class="nuvem">☁ baixa ao abrir</span>@endif
        </div>
    @endif
</div>
