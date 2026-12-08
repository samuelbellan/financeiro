{{-- Aba "O que realmente cai": análise das questões de prova do capítulo (MaterialCapitulo::o_que_cai). --}}
@php
    $partes = $oQueCai['partes'] ?? [];
    // Texto curto do JSON: só **negrito** e quebra de linha.
    $md = fn ($t) => nl2br(preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', e((string) $t)), false);
    // Nível pela fatia das questões ou pela distância do tema mais cobrado (caderno grande espalha tudo).
    $nivel = fn ($pct, $rel) => ($pct >= 40 || $rel >= 75) ? ['Cai muito', 'muito'] : (($pct >= 20 || $rel >= 35) ? ['Cai bem', 'bem'] : ['Às vezes', 'vezes']);
    $fontes = collect($partes)->pluck('fonte_titulo')->filter()->unique()->values();
    // Exemplo é texto ou {rotulo, chaves}; com questão no banco o chip abre a questão no modal.
    $oqcIds ??= [];
    $refazer = route('concursos.material.refazer', $capitulo->material_id);
    // Chaves das questões no material → URL da tela refazer (no modal); null se nenhuma existe no banco.
    $idsDe = fn ($chaves) => collect(is_array($chaves) ? $chaves : [])->map(fn ($c) => $oqcIds[$c] ?? null)->filter()->unique()->values();
    $urlIds = fn ($ids) => $ids->isEmpty() ? null : $refazer . '?' . http_build_query(['ids' => $ids->implode(','), 'situacao' => 'todas', 'iniciar' => 1, 'qtd' => 200]);
    $urlQ = fn ($ex) => $urlIds($idsDe(is_array($ex) ? ($ex['chaves'] ?? []) : []));
@endphp
<section class="o-que-cai" id="painel-cai" role="tabpanel" aria-labelledby="aba-cai">
    <header class="oqc-topo">
        <h1>O que realmente cai</h1>
        <p class="muted">
            {{ array_sum(array_map(fn ($p) => (int) ($p['total'] ?? 0), $partes)) }} questões de prova analisadas
            @if ($fontes->isNotEmpty()) · {{ $fontes->implode(' · ') }} @endif
        </p>
        @if (count($partes) > 1)
            <nav class="oqc-indice" aria-label="Assuntos deste capítulo">
                @foreach ($partes as $i => $p)
                    <a class="btn mini fantasma" href="#oqc-{{ $i + 1 }}">{{ $p['titulo'] ?? 'Parte ' . ($i + 1) }} <small>({{ $p['total'] ?? 0 }})</small></a>
                @endforeach
            </nav>
        @endif
    </header>

    @foreach ($partes as $i => $p)
        @php
            $total = max(1, (int) ($p['total'] ?? 0));
            $temas = collect($p['temas'] ?? [])->sortByDesc('qtd')->values();
            $maior = max(1, (int) $temas->max('qtd'));
        @endphp
        <article class="oqc-parte" id="oqc-{{ $i + 1 }}">
            <h2>{{ $p['titulo'] ?? '' }} @if (!empty($p['norma']))<span class="etq neutra">{{ $p['norma'] }}</span>@endif</h2>
            @if (!empty($p['em_uma_frase']))<p class="oqc-frase">{!! $md($p['em_uma_frase']) !!}</p>@endif
            @php $idsParte = $idsDe($p['questoes'] ?? []); @endphp
            @if ($idsParte->isNotEmpty() || !empty($p['fora_do_assunto']))
                <div class="oqc-acoes">
                    @if ($idsParte->isNotEmpty())
                        <button type="button" class="btn mini" data-oqc-questoes="{{ $urlIds($idsParte) }}" data-rotulo="{{ $p['titulo'] ?? 'Caderno' }} · todas">▶ Fazer todas as {{ $idsParte->count() }} questões do caderno</button>
                    @endif
                    @if (!empty($p['fora_do_assunto']))<small class="muted">{{ $p['fora_do_assunto'] }}</small>@endif
                </div>
            @endif

            <h3>Incidência por tema <small class="muted">· em quantas das {{ $p['total'] ?? 0 }} questões o tema aparece; barra comparada ao tema mais cobrado</small></h3>
            <ol class="oqc-ranking">
                @foreach ($temas as $t)
                    @php $pct = (int) round(100 * ($t['qtd'] ?? 0) / $total); $rel = (int) round(100 * ($t['qtd'] ?? 0) / $maior); [$rot, $cls] = $nivel($pct, $rel); @endphp
                    <li>
                        <a href="#oqc-{{ $i + 1 }}-t{{ $loop->iteration }}">{{ $t['titulo'] }}</a>
                        <span class="oqc-barra" aria-hidden="true"><i class="{{ $cls }}" style="width: {{ max(4, $rel) }}%"></i></span>
                        <span class="oqc-num">{{ $t['qtd'] ?? 0 }}/{{ $p['total'] ?? 0 }}</span>
                        <span class="oqc-nivel {{ $cls }}">{{ $rot }}</span>
                    </li>
                @endforeach
            </ol>

            @foreach ($temas as $t)
                @php $pct = (int) round(100 * ($t['qtd'] ?? 0) / $total); $rel = (int) round(100 * ($t['qtd'] ?? 0) / $maior); [$rot, $cls] = $nivel($pct, $rel); @endphp
                <section class="card oqc-tema" id="oqc-{{ $i + 1 }}-t{{ $loop->iteration }}">
                    <h4><span class="oqc-nivel {{ $cls }}">{{ $rot }} · {{ $t['qtd'] ?? 0 }}/{{ $p['total'] ?? 0 }}</span> {{ $t['titulo'] }}</h4>
                    @if (!empty($t['regra']))<div class="oqc-regra">{!! $md($t['regra']) !!}</div>@endif
                    @if (!empty($t['macete']))<p class="oqc-macete"><b>Macete:</b> {!! $md($t['macete']) !!}</p>@endif
                    @if (!empty($t['como_cai']))
                        <p class="oqc-rot">Como a banca pergunta</p>
                        <ul class="oqc-como">@foreach ($t['como_cai'] as $c)<li>{!! $md($c) !!}</li>@endforeach</ul>
                    @endif
                    @php
                        // Sem lista própria, o tema junta as questões dos chips de exemplo.
                        $idsTema = $idsDe($t['questoes'] ?? collect($t['exemplos'] ?? [])->flatMap(fn ($e) => is_array($e) ? ($e['chaves'] ?? []) : [])->all());
                    @endphp
                    @if ($idsTema->isNotEmpty())
                        <p class="oqc-acoes"><button type="button" class="btn mini" data-oqc-questoes="{{ $urlIds($idsTema) }}" data-rotulo="{{ $t['titulo'] }}">▶ Fazer as {{ $idsTema->count() }} {{ $idsTema->count() === 1 ? 'questão' : 'questões' }} deste tema</button></p>
                    @endif
                    @if (!empty($t['resolvido']))
                        @php $r = $t['resolvido']; $urlR = $urlIds($idsDe(array_filter([$r['chave'] ?? null]))); @endphp
                        <details class="oqc-resolvido">
                            <summary>Exemplo resolvido passo a passo @if (!empty($r['rotulo']))<small>· {{ $r['rotulo'] }}</small>@endif</summary>
                            @if (!empty($r['enunciado']))<p class="oqc-res-enun">{!! $md($r['enunciado']) !!}</p>@endif
                            @if ($urlR)<p class="oqc-res-tente"><button type="button" class="etq neutra oqc-q" data-oqc-questoes="{{ $urlR }}" data-rotulo="{{ $r['rotulo'] ?? 'Exemplo' }}">Tentar a questão antes de ler a resolução</button></p>@endif
                            @if (!empty($r['passos']))
                                <ol class="oqc-passos">@foreach ($r['passos'] as $passo)<li>{!! $md($passo) !!}</li>@endforeach</ol>
                            @endif
                            @if (!empty($r['resposta']))<p class="oqc-res-resp">{!! $md($r['resposta']) !!}</p>@endif
                        </details>
                    @endif
                    @if (!empty($t['exemplos']))
                        <p class="oqc-exemplos">@foreach ($t['exemplos'] as $ex)
                            @php $rotulo = is_array($ex) ? ($ex['rotulo'] ?? '') : $ex; $url = $urlQ($ex); @endphp
                            @if ($url)<button type="button" class="etq neutra oqc-q" data-oqc-questoes="{{ $url }}" data-rotulo="{{ $rotulo }}" title="Abrir a questão">{{ $rotulo }}</button>@else<span class="etq neutra">{{ $rotulo }}</span>@endif
                        @endforeach</p>
                    @endif
                </section>
            @endforeach

            @if (!empty($p['pegadinhas']))
                <h3>Pegadinhas <small class="muted">· o que a banca escreve × o que a norma diz</small></h3>
                <ul class="oqc-pegadinhas">
                    @foreach ($p['pegadinhas'] as $pg)
                        <li class="card">
                            <p class="oqc-errado"><span aria-label="Errado">✗</span><span>{!! $md($pg['errado'] ?? '') !!}</span></p>
                            <p class="oqc-certo"><span aria-label="Certo">✓</span><span>{!! $md($pg['certo'] ?? '') !!}</span></p>
                            @if (!empty($pg['fonte']))<p class="oqc-fonte">{{ $pg['fonte'] }}</p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif

            @if (!empty($p['bancas']))
                <h3>Estilo das bancas</h3>
                <dl class="oqc-bancas">
                    @foreach ($p['bancas'] as $b)<dt>{{ $b['banca'] ?? '' }}</dt><dd>{!! $md($b['estilo'] ?? '') !!}</dd>@endforeach
                </dl>
            @endif

            @if (!empty($p['desatualizadas']))
                <details class="oqc-velhas">
                    <summary>Questões com gabarito de norma antiga ({{ count($p['desatualizadas']) }})</summary>
                    <ul>@foreach ($p['desatualizadas'] as $d)<li>{!! $md($d) !!}</li>@endforeach</ul>
                </details>
            @endif
        </article>
    @endforeach
</section>
