{{--
    Tela inicial de Questões de uma matéria: fila de hoje, visão geral, pontos de atenção, montar
    revisão (filtros), desempenho por assunto / caderno / ponto e o histórico das já refeitas.
--}}
@php
    $p = $painel;
    $g = $geral;
    $url = fn (array $q = []) => route('concursos.material.refazer', [$material] + $q);
    $pct = fn (?int $v) => $v === null ? '—' : $v . '%';
    $tomPct = fn (?int $v) => $v === null ? '' : ($v >= 80 ? 'bom' : ($v >= 60 ? 'medio' : 'ruim'));
    $data = fn ($d) => $d ? ($d->isToday() ? 'hoje' : ($d->isYesterday() ? 'ontem' : $d->format('d/m/y'))) : '—';
    $revisarGrupo = fn (array $l, string $campo, $valor) => $url([$campo => $valor, 'situacao' => $l['errando'] ? 'errando' : 'todas', 'iniciar' => 1]);
@endphp
<style>
    .tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px; }
    .tile { background: var(--bg); border-radius: 10px; padding: 10px 12px; }
    .tile .v { font-size: 22px; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1.1; }
    .tile .r { font-size: 12px; color: var(--muted); margin-top: 2px; }
    .tile.bom .v { color: var(--ok); } .tile.medio .v { color: var(--warn); } .tile.ruim .v { color: var(--no); }
    h2.sec { font-size: 17px; margin: 22px 0 8px; display: flex; align-items: baseline; gap: 8px; }
    h2.sec small { font-size: 13px; font-weight: 500; color: var(--muted); }
    .seg { display: flex; height: 6px; border-radius: 99px; overflow: hidden; background: var(--line); min-width: 60px; }
    .seg > i { display: block; height: 100%; }
    .seg .e { background: var(--no); } .seg .r { background: var(--warn); } .seg .d { background: var(--ok); }
    .atencao { display: grid; gap: 2px; }
    .at-item { display: flex; gap: 12px; align-items: center; padding: 8px 6px; border-radius: 8px; }
    .at-item:hover { background: var(--bg); }
    .at-item .tx { flex: 1; min-width: 0; }
    .at-item .tx b { display: block; font-weight: 600; font-size: 14px; }
    .at-item .tx .tipo { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); margin-right: 6px; }
    .tags { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 3px; }
    .tag { font-size: 12px; font-weight: 600; border-radius: 99px; padding: 1px 8px; background: var(--no-soft); color: var(--no); white-space: nowrap; }
    .tag.warn { background: var(--warn-soft); color: var(--warn); }
    .tag.neutra { background: var(--bg); color: var(--muted); border: 1px solid var(--line); }
    .grau { font-size: 12px; font-weight: 800; width: 34px; height: 34px; border-radius: 50%; display: grid; place-items: center; flex: none; background: var(--no-soft); color: var(--no); }
    .grau.medio { background: var(--warn-soft); color: var(--warn); }
    .cads { display: grid; gap: 2px; }
    .cad-item { display: flex; gap: 12px; align-items: center; padding: 10px 6px; border-radius: 8px; border-bottom: 1px solid var(--line); }
    .cad-item:last-child { border-bottom: 0; }
    .cad-item[hidden] { display: none; }
    .cad-item:hover { background: var(--bg); }
    .cad-item .tx { flex: 1; min-width: 0; display: grid; gap: 5px; }
    .cad-item .tx b { font-weight: 600; font-size: 14px; }
    .cad-item .seg { max-width: 320px; }
    .cad-item .ult { font-size: 12px; }
    .cad-item a.tag { text-decoration: none; }
    .tag.ok { background: var(--ok-soft); color: var(--ok); }
    .cad-item .acoes { display: grid; gap: 4px; justify-items: end; flex: none; }
    .cad-item .acoes .links { display: flex; gap: 10px; font-size: 13px; }
    @media (max-width: 560px) { .cad-item { flex-wrap: wrap; } .cad-item .acoes { width: 100%; justify-items: start; } }
    .ab-desemp { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 10px; }
    .ab-desemp button { border: 1px solid var(--line); background: var(--card); color: var(--muted); border-radius: 999px; padding: 5px 12px; font: inherit; font-size: 13px; font-weight: 600; cursor: pointer; }
    .ab-desemp button.on { border-color: var(--accent); background: var(--accent); color: #fff; }
    table.cad th[data-ord] { cursor: pointer; user-select: none; white-space: nowrap; }
    table.cad th[data-ord]::after { content: ' ↕'; opacity: .35; }
    table.cad th.asc::after { content: ' ↑'; opacity: 1; } table.cad th.desc::after { content: ' ↓'; opacity: 1; }
    table.cad td.nome { min-width: 220px; }
    table.cad td.nome small { display: block; color: var(--muted); font-size: 12px; }
    .pct { font-weight: 700; font-variant-numeric: tabular-nums; }
    .pct.bom { color: var(--ok); } .pct.medio { color: var(--warn); } .pct.ruim { color: var(--no); }
    .seq { display: inline-flex; gap: 3px; vertical-align: middle; }
    .seq i { width: 10px; height: 10px; border-radius: 3px; display: block; background: var(--no); }
    .seq i.ok { background: var(--ok); }
    .est { font-size: 12px; font-weight: 700; border-radius: 99px; padding: 1px 8px; white-space: nowrap; }
    .est.errando { background: var(--no-soft); color: var(--no); } .est.revisando { background: var(--warn-soft); color: var(--warn); } .est.dominado { background: var(--ok-soft); color: var(--ok); }
    .busca { display: flex; gap: 8px; align-items: center; margin-bottom: 8px; flex-wrap: wrap; }
    .busca input { flex: 1; min-width: 180px; border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 10px; padding: 8px 10px; font: inherit; font-size: 14px; }
    .rolar.alto { max-height: 560px; overflow: auto; }
    .rolar.alto thead th { position: sticky; top: 0; background: var(--card); z-index: 1; }
    /* fieldset não encolhe sozinho (min-width: min-content): sem isto as datas vazam para a coluna ao lado */
    .filtros fieldset { border: 0; padding: 0; margin: 0; display: grid; gap: 4px; min-width: 0; }
    @media (min-width: 640px) { .filtros fieldset { grid-column: span 2; } }
    .filtros .duas input { width: 100%; }
    .filtros fieldset legend { font-size: 13px; font-weight: 600; color: var(--muted); padding: 0; margin-bottom: 4px; }
    .filtros .duas { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
    .filtros .atalhos { display: flex; gap: 4px; flex-wrap: wrap; }
    .quinzena { display: flex; align-items: center; gap: 10px 14px; flex-wrap: wrap; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--line); font-size: 14px; }
    .chk-explicar span { display: inline-flex; align-items: center; gap: 6px; font-weight: 500; }
    .quinzena > span { flex: 1; min-width: 220px; }
    .filtros .atalhos button { border: 0; background: none; color: var(--accent); font: inherit; font-size: 12px; cursor: pointer; padding: 0 4px 0 0; }
</style>

@if ($resumo->isEmpty())
    <div class="card muted">Este material ainda não tem questões. Importe com <code>php artisan concursos:importar-todas …</code>.</div>
@else
    {{-- Fila de hoje --}}
    <div class="card">
        <div class="hoje">
            <div><div class="big">{{ $p['hoje'] }}</div><div class="muted small">para revisar hoje</div></div>
            <div class="info">
                <span>Caixa 1 (erros recentes): <b>{{ $p['porCaixa'][1] }}</b> · caixa 2 (7 dias): <b>{{ $p['porCaixa'][2] }}</b> · caixa 3 (30 dias): <b>{{ $p['porCaixa'][3] }}</b></span>
                <span>Amanhã: <b>{{ $p['amanha'] }}</b> · próximos 7 dias: <b>{{ $p['semana'] }}</b></span>
            </div>
            @if ($p['hoje'])
                <a class="btn main" href="{{ $url(['situacao' => 'fila', 'iniciar' => 1]) }}">Revisar agora ({{ min(20, $p['hoje']) }})</a>
            @else
                <span class="muted">Nada vencido hoje.</span>
            @endif
        </div>
        <div class="chips">
            <a class="chip errando" href="{{ $url(['situacao' => 'errando', 'iniciar' => 1]) }}">{{ $p['estados']['errando'] }} ainda erro</a>
            <a class="chip revisando" href="{{ $url(['situacao' => 'revisando', 'iniciar' => 1]) }}">{{ $p['estados']['revisando'] }} revisando</a>
            <a class="chip dominado" href="{{ $url(['situacao' => 'dominado', 'iniciar' => 1]) }}">{{ $p['estados']['dominado'] }} dominadas</a>
            <span class="chip neutro">{{ $p['total'] }} questões</span>
        </div>
        @if ($p['quinzena'] ?? 0)
            <div class="quinzena">
                <span><b>🔁 Erros da quinzena:</b> {{ $p['quinzena'] }} {{ $p['quinzena'] === 1 ? 'questão errada' : 'questões erradas' }} nos últimos 15 dias (app ou TEC).
                    <span class="muted">Explique o gabarito antes de abrir o comentário.</span></span>
                <a class="btn" href="{{ $url(['situacao' => 'quinzena', 'explicar' => 1, 'qtd' => 200, 'iniciar' => 1]) }}">Refazer explicando</a>
            </div>
        @endif
    </div>

    {{-- Visão geral --}}
    <h2 class="sec">Visão geral</h2>
    <div class="card">
        <div class="tiles">
            <div class="tile"><div class="v">{{ $g['total'] }}</div><div class="r">questões importadas</div></div>
            <div class="tile {{ $g['tec_pct'] === null ? '' : $tomPct($g['tec_pct']) }}">
                <div class="v">{{ $pct($g['tec_pct']) }}</div>
                <div class="r">{{ $g['tec_pct'] === null ? $g['tec_erradas'] . ' erradas no TEC (só erros importados)' : 'acerto no TEC · ' . $g['tec_certas'] . ' ✓ ' . $g['tec_erradas'] . ' ✗' }}</div>
            </div>
            <div class="tile"><div class="v">{{ $g['feitas'] }}</div><div class="r">refeitas no app ({{ $g['total'] ? round($g['feitas'] / $g['total'] * 100) : 0 }}%)</div></div>
            <div class="tile"><div class="v">{{ $g['tentativas'] }}</div><div class="r">tentativas no app</div></div>
            <div class="tile {{ $tomPct($g['app_pct']) }}"><div class="v">{{ $pct($g['app_pct']) }}</div><div class="r">acerto no app{{ $g['tentativas'] ? ' · ' . $g['acertos'] . ' de ' . $g['tentativas'] : '' }}</div></div>
            <div class="tile {{ $g['reincidentes'] ? 'ruim' : '' }}"><div class="v">{{ $g['reincidentes'] }}</div><div class="r">errei 2+ vezes</div></div>
            <div class="tile {{ $g['chutes'] ? 'medio' : '' }}"><div class="v">{{ $g['chutes'] }}</div><div class="r">acertos no chute</div></div>
            <div class="tile"><div class="v" style="font-size:17px">{{ $data($g['ultima']) }}</div><div class="r">última vez no app</div></div>
        </div>
    </div>

    {{-- Cadernos de questões --}}
    @php $listaCadernos = $listaCadernos ?? collect(); @endphp
    @if ($listaCadernos->isNotEmpty())
        <h2 class="sec" id="cadernos">Cadernos de questões <small>{{ $listaCadernos->count() }} do TEC · revise as erradas, refaça ou faça um teste</small></h2>
        <div class="card">
            @if ($listaCadernos->count() > 6)
                <div class="busca"><input type="search" placeholder="Filtrar cadernos…" data-busca-cad></div>
            @endif
            <div class="cads rolar alto">
                @foreach ($listaCadernos as $c)
                    @php
                        $l = $c['linha']; $r = $c['rodada']; $t = max(1, $l['total']);
                        $cad = fn (string $sit, string $modo = 'estudo') => $url(['caderno_tec' => $c['id'], 'situacao' => $sit, 'modo' => $modo, 'iniciar' => 1]);
                    @endphp
                    <div class="cad-item" data-texto="{{ mb_strtolower($c['titulo']) }}">
                        <div class="tx">
                            <b>{{ $c['titulo'] }}</b>
                            <div class="tags">
                                <span class="tag neutra">{{ $c['total'] }} questões</span>
                                @if ($c['app'])
                                    <span class="tag neutra">para fazer no app</span>
                                @else
                                    @if ($c['erradas'])<span class="tag">{{ $c['erradas'] }} erradas no TEC</span>@endif
                                    @if ($c['certas'])<span class="tag ok">{{ $c['certas'] }} certas no TEC</span>@endif
                                @endif
                                @if ($l['feitas'])<span class="tag neutra">{{ $l['feitas'] }}/{{ $l['total'] }} refeitas · <span class="pct {{ $tomPct($l['app_pct']) }}">{{ $pct($l['app_pct']) }}</span> no app</span>@endif
                                @if ($l['errando'])<a class="tag" href="{{ $url(['caderno_tec' => $c['id'], 'situacao' => 'errando', 'iniciar' => 1]) }}" title="Questões deste caderno que ainda erro">{{ $l['errando'] }} ainda erro →</a>@endif
                            </div>
                            <div class="seg" title="{{ $l['errando'] }} ainda erro · {{ $l['revisando'] }} revisando · {{ $l['dominado'] }} dominadas"><i class="e" style="width:{{ $l['errando'] / $t * 100 }}%"></i><i class="r" style="width:{{ $l['revisando'] / $t * 100 }}%"></i><i class="d" style="width:{{ $l['dominado'] / $t * 100 }}%"></i></div>
                            @if ($r)
                                <div class="muted ult">
                                    {{ $r['aberta'] ? 'Rodada em andamento' : 'Última rodada' }} ({{ $r['tipo'] }}): {{ $r['feitas'] }}/{{ $r['de'] }}@if ($r['pct'] !== null) · <span class="pct {{ $tomPct($r['pct']) }}">{{ $r['pct'] }}%</span>@endif
                                    @if ($r['quando']) · {{ $data($r['quando']) }}@endif
                                    @unless ($r['aberta']) · <a href="{{ $r['url'] }}">ver resultado</a>@endunless
                                </div>
                            @endif
                        </div>
                        <div class="acoes">
                            @if ($r && $r['aberta'])
                                <a class="btn mini main" href="{{ $r['url'] }}">Continuar ({{ $r['feitas'] }}/{{ $r['de'] }})</a>
                            @elseif ($c['erradas'])
                                <a class="btn mini main" href="{{ $cad('erradas_tec') }}">Revisar erradas ({{ $c['erradas'] }})</a>
                            @else
                                <a class="btn mini main" href="{{ $cad('todas') }}">Fazer ({{ $c['total'] }})</a>
                            @endif
                            <div class="links">
                                @if ($rg = \App\Models\Concursos\RevisaoGuiada::porCaderno($material->id)[$c['id']] ?? null)<a href="{{ route('concursos.revisao-guiada.show', $rg) }}" title="A orientação de revisão deste caderno, passo a passo">📋 Revisão guiada{{ $rg->concluida_em ? ' ✓' : ' (' . $rg->progresso()['feitos'] . '/' . $rg->progresso()['total'] . ')' }}</a>@endif
                                @if ($c['erradas'] || $l['feitas'])<a href="{{ route('concursos.material.revisar-erros', [$material, $c['id']]) }}" title="Revisão da Guruja: os erros deste caderno primeiro, depois as questões dos mesmos assuntos (de outros cadernos) que você ainda erra">Erros + mesmo assunto</a>@endif
                                @if ($c['erradas'] || ($r && $r['aberta']))<a href="{{ $cad('todas') }}">Refazer tudo</a>@endif
                                <a href="{{ $cad('todas', 'teste') }}" title="Gabarito só no fim, com cronômetro">Teste</a>
                                @if (!$c['app'] || $l['feitas'])<a href="{{ $cad('todas', 'ver') }}" title="Só visualizar as já resolvidas, com o resultado">Ver</a>@endif
                                @php
                                    $promptAg = "Use a skill comentarios-pendentes no modo substituir para o caderno do TEC \"{$c['titulo']}\" (id {$c['id']}, {$c['total']} questões): "
                                        . "rode `php artisan concursos:preparo-lotes --caderno={$c['id']} --substituir`, responda todos os lotes gerados reescrevendo do zero o comentário de cada questão "
                                        . "(mesmo as que já têm), com a mesma qualidade e estrutura dos comentários atuais — **Gabarito**, **Fundamento** com a lei citada em >, "
                                        . "**Alternativas** (ou **Onde está o erro**/**Atenção** em Certo/Errado), **Por que a X engana** quando eu marquei outra e **Macete** — "
                                        . "usando o comentario_atual só como apoio e corrigindo o que estiver errado. Depois rode `php artisan concursos:preparo-lotes --importar` e me diga quantas foram refeitas.";
                                @endphp
                                <a href="#" data-copiar-prompt="{{ $promptAg }}" title="Copia o prompt para o Antigravity substituir os comentários das questões deste caderno">Prompt p/ Antigravity</a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Estatísticas da resolução --}}
    <h2 class="sec">Como estou resolvendo <small>causas dos erros, tempo e certeza, no app</small></h2>
    <div class="card">
        @include('concursos.material._estatisticas', ['est' => $estatisticas, 'favoritasUrl' => $url(['situacao' => 'favoritas', 'iniciar' => 1])])
    </div>

    {{-- Pontos de atenção --}}
    <h2 class="sec">Pontos de atenção <small>assuntos e pontos do resumo que mais pedem revisão</small></h2>
    <div class="card">
        @if ($atencao->isEmpty())
            <p class="muted small" style="margin:0">Nada crítico por aqui. Os assuntos aparecem quando você ainda erra várias, erra de novo no app ou acerta no chute.</p>
        @else
            <div class="atencao">
                @foreach ($atencao as $a)
                    @php $link = $revisarGrupo($a, $a['tipo'] === 'ponto' ? 'ponto' : 'assunto', $a['id']); @endphp
                    <div class="at-item">
                        <span class="grau {{ $a['atencao'] < 4 ? 'medio' : '' }}" title="peso de atenção">{{ (int) round($a['atencao']) }}</span>
                        <div class="tx">
                            <b><span class="tipo">{{ $a['tipo'] === 'ponto' ? 'Ponto' : 'Assunto' }}</span>{{ $a['titulo'] }}</b>
                            <div class="tags">
                                @foreach ($a['motivos'] as $m)<span class="tag {{ str_contains($m, 'chute') ? 'warn' : '' }}">{{ $m }}</span>@endforeach
                                <span class="tag neutra">{{ $a['total'] }} questões</span>
                            </div>
                        </div>
                        <a class="btn mini" href="{{ $link }}">Revisar</a>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Montar revisão --}}
    <h2 class="sec">Montar revisão <small>combine os filtros e comece</small></h2>
    <form class="card" method="GET" action="{{ route('concursos.material.refazer', $material) }}" id="montar">
        <input type="hidden" name="iniciar" value="1">
        <div class="filtros">
            <label>Assunto (TEC)
                <select name="assunto">
                    <option value="">Todos</option>
                    @foreach ($porAssunto as $a)<option value="{{ $a['id'] }}" @selected(($f['assunto'] ?? null) === $a['id'])>{{ $a['titulo'] }} ({{ $a['total'] }})</option>@endforeach
                </select>
            </label>
            <label>Seção (junta os cadernos de mesmo nº)
                <select name="secao">
                    <option value="">Todas</option>
                    @foreach ($resumo as $r)<option value="{{ $r['id'] }}" @selected(($f['secao'] ?? null) == $r['id'])>{{ $r['titulo'] }} ({{ $r['total'] }})</option>@endforeach
                </select>
            </label>
            @if ($cadernosTec->isNotEmpty())
            <label>Caderno do TEC
                <select name="caderno_tec">
                    <option value="">Todos</option>
                    @foreach ($cadernosTec as $c)<option value="{{ $c['id'] }}" @selected(($f['caderno_tec'] ?? null) === $c['id'])>{{ $c['titulo'] }} ({{ $c['total'] }}{{ $c['erradas'] ? ', ' . $c['erradas'] . ' erradas' : '' }}){{ $c['app'] ? ' · para fazer no app' : '' }}</option>@endforeach
                </select>
            </label>
            @endif
            @if ($capitulos->isNotEmpty())
            <label>Capítulo do livro
                <select name="capitulo">
                    <option value="">Todos</option>
                    @foreach ($capitulos as $c)<option value="{{ $c['id'] }}" @selected(($f['capitulo'] ?? null) == $c['id'])>{{ $c['titulo'] }} ({{ $c['n'] }})</option>@endforeach
                </select>
            </label>
            @endif
            <label>Ponto de erro
                <select name="ponto">
                    <option value="">Todos</option>
                    @foreach ($assuntos as $a)<option value="{{ $a['id'] }}" @selected(($f['ponto'] ?? null) == $a['id'])>{{ $a['titulo'] }} ({{ $a['n'] }})</option>@endforeach
                </select>
            </label>
            @if ($bancas->count() > 1)
            <label>Banca
                <select name="banca">
                    <option value="">Todas</option>
                    @foreach ($bancas as $b => $n)<option value="{{ $b }}" @selected(($f['banca'] ?? null) === $b)>{{ $b }} ({{ $n }})</option>@endforeach
                </select>
            </label>
            @endif
            <fieldset>
                <legend>Refeita no app entre</legend>
                <div class="duas">
                    <input type="date" name="de" value="{{ $f['de'] ?? '' }}" aria-label="De">
                    <input type="date" name="ate" value="{{ $f['ate'] ?? '' }}" aria-label="Até">
                </div>
                <div class="atalhos">
                    <button type="button" data-periodo="0">hoje</button>
                    <button type="button" data-periodo="7">7 dias</button>
                    <button type="button" data-periodo="30">30 dias</button>
                    <button type="button" data-periodo="">limpar</button>
                </div>
            </fieldset>
            <fieldset>
                <legend>Resolvida no TEC entre</legend>
                <div class="duas">
                    <input type="date" name="tec_de" value="{{ $f['tec_de'] ?? '' }}" aria-label="De" @disabled(!$temDataTec)>
                    <input type="date" name="tec_ate" value="{{ $f['tec_ate'] ?? '' }}" aria-label="Até" @disabled(!$temDataTec)>
                </div>
                @unless ($temDataTec)
                    <span class="muted" style="font-size:12px;font-weight:400">Sem datas ainda: rode o favorito do vigia logado no TEC.</span>
                @endunless
            </fieldset>
            <label>Situação
                <select name="situacao">
                    @foreach (\App\Http\Controllers\Concursos\RefazerController::SITUACOES as $k => $nome)<option value="{{ $k }}" @selected($f['situacao'] === $k)>{{ $nome }}</option>@endforeach
                </select>
            </label>
            <label>Ordem
                <select name="ordem">
                    <option value="caderno" @selected($f['ordem'] === 'caderno')>Do caderno</option>
                    <option value="aleatoria" @selected($f['ordem'] === 'aleatoria')>Aleatória</option>
                </select>
            </label>
            <label>Quantas
                <input type="number" name="qtd" min="1" max="200" value="{{ $f['qtd'] }}">
            </label>
            <label>Modo
                <select name="modo" data-modo>
                    <option value="estudo" @selected(($f['modo'] ?? 'estudo') === 'estudo')>Estudo · corrige na hora</option>
                    <option value="teste" @selected(($f['modo'] ?? null) === 'teste')>Teste · gabarito só no fim, com cronômetro</option>
                    <option value="ver" @selected(($f['modo'] ?? null) === 'ver')>Só visualizar as já resolvidas</option>
                </select>
            </label>
            <label>Limite do teste (min)
                <input type="number" name="limite" min="1" max="600" value="{{ $f['limite'] ?? '' }}" placeholder="sem limite" data-limite>
            </label>
            <label class="chk-explicar" title="Depois de responder, o comentário só abre depois de você escrever por que o gabarito é aquele (só no modo Estudo)">
                <span><input type="checkbox" name="explicar" value="1" @checked(request()->boolean('explicar'))> Explicar antes do comentário</span>
            </label>
            <button class="btn main" type="submit">Começar</button>
        </div>
    </form>
    @if (request()->boolean('iniciar'))
        <div class="card muted">Nenhuma questão com esses filtros. Tente “Todas” em Situação.</div>
    @endif

    {{-- Desempenho --}}
    <h2 class="sec">Desempenho <small>clique no título da coluna para ordenar</small></h2>
    <div class="card">
        <div class="ab-desemp" role="tablist">
            <button type="button" class="on" data-aba="assunto">Por assunto ({{ $porAssunto->count() }})</button>
            <button type="button" data-aba="caderno">Por caderno ({{ $resumo->count() }})</button>
            @if ($porPonto->isNotEmpty())<button type="button" data-aba="ponto">Por ponto do resumo ({{ $porPonto->count() }})</button>@endif
            @if ($porMes->isNotEmpty())<button type="button" data-aba="mes">Por mês no TEC ({{ $porMes->count() }})</button>@endif
        </div>
        @foreach (['assunto' => [$porAssunto, 'assunto'], 'caderno' => [$resumo, 'secao'], 'ponto' => [$porPonto, 'ponto'], 'mes' => [$porMes, 'mes']] as $aba => [$linhas, $campo])
            @continue($linhas->isEmpty())
            <div class="rolar alto" data-painel="{{ $aba }}" @if ($aba !== 'assunto') hidden @endif>
                <table class="cad ordenavel">
                    <thead><tr>
                        <th data-ord="t">{{ ['assunto' => 'Assunto', 'caderno' => 'Caderno', 'ponto' => 'Ponto do resumo', 'mes' => 'Mês em que resolvi no TEC'][$aba] }}</th>
                        <th class="n" data-ord="n">Questões</th>
                        <th class="opc">Situação</th>
                        <th class="n" data-ord="n" title="Acerto no TEC (quando as certas foram importadas) ou nº de erradas">TEC</th>
                        <th class="n" data-ord="n" title="Questões já refeitas no app">Refeitas</th>
                        <th class="n opc" data-ord="n">Tentativas</th>
                        <th class="n" data-ord="n" title="Acerto nas tentativas do app">Acerto app</th>
                        <th class="n" data-ord="n">Ainda erro</th>
                        <th class="n opc" data-ord="n" title="Peso de atenção">Atenção</th>
                        <th class="n opc" data-ord="n">Última</th>
                        <th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($linhas as $l)
                            @php
                                $t = max(1, $l['total']);
                                if ($campo === 'mes') {
                                    $ini = \Carbon\Carbon::createFromFormat('Y-m-d', $l['id'] . '-01');
                                    $linkGrupo = $url(['tec_de' => $ini->toDateString(), 'tec_ate' => $ini->copy()->endOfMonth()->toDateString(), 'situacao' => $l['errando'] ? 'errando' : 'todas', 'iniciar' => 1]);
                                } else {
                                    $linkGrupo = $revisarGrupo($l, $campo, $l['id']);
                                }
                            @endphp
                            <tr>
                                <td class="nome" data-v="{{ $campo === 'mes' ? $l['id'] : $l['titulo'] }}">{{ $l['titulo'] }}@if ($l['hoje'])<small>{{ $l['hoje'] }} na fila de hoje</small>@endif</td>
                                <td class="n" data-v="{{ $l['total'] }}">{{ $l['total'] }}</td>
                                <td class="opc"><div class="seg" title="{{ $l['errando'] }} ainda erro · {{ $l['revisando'] }} revisando · {{ $l['dominado'] }} dominadas"><i class="e" style="width:{{ $l['errando'] / $t * 100 }}%"></i><i class="r" style="width:{{ $l['revisando'] / $t * 100 }}%"></i><i class="d" style="width:{{ $l['dominado'] / $t * 100 }}%"></i></div></td>
                                <td class="n" data-v="{{ $l['tec_pct'] ?? -$l['tec_erradas'] }}">
                                    @if ($l['tec_pct'] !== null)<span class="pct {{ $tomPct($l['tec_pct']) }}">{{ $l['tec_pct'] }}%</span>@else<span class="muted">{{ $l['tec_erradas'] }} ✗</span>@endif
                                </td>
                                <td class="n" data-v="{{ $l['feitas'] }}">{{ $l['feitas'] }}<span class="muted">/{{ $l['total'] }}</span></td>
                                <td class="n opc" data-v="{{ $l['tentativas'] }}">{{ $l['tentativas'] }}</td>
                                <td class="n" data-v="{{ $l['app_pct'] ?? -1 }}"><span class="pct {{ $tomPct($l['app_pct']) }}">{{ $pct($l['app_pct']) }}</span></td>
                                <td class="n {{ $l['errando'] ? 'err' : '' }}" data-v="{{ $l['errando'] }}">{{ $l['errando'] }}</td>
                                <td class="n opc" data-v="{{ $l['atencao'] }}">{{ $l['atencao'] ? $l['atencao'] : '' }}</td>
                                <td class="n opc" data-v="{{ $l['ultima']?->timestamp ?? 0 }}">{{ $data($l['ultima']) }}</td>
                                <td class="n"><a href="{{ $linkGrupo }}">{{ $l['errando'] ? 'Refazer erradas' : 'Refazer' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    </div>

    {{-- Histórico --}}
    <h2 class="sec" id="historico">Já refeitas no app <small>{{ $historico->count() }} questões{{ $historico->count() >= 300 ? ' (as 300 mais recentes)' : '' }}</small></h2>
    <div class="card">
        @if ($historico->isEmpty())
            <p class="muted small" style="margin:0">Você ainda não refez nenhuma questão desta matéria no app.</p>
        @else
            <div class="busca">
                <input type="search" placeholder="Filtrar por assunto, caderno ou nº do TEC…" data-busca>
                <span class="muted small"><span class="seq"><i class="ok"></i></span> acertou · <span class="seq"><i></i></span> errou (passe o mouse para ver data e certeza)</span>
            </div>
            <div class="rolar alto">
                <table class="cad ordenavel" data-historico>
                    <thead><tr>
                        <th data-ord="t">Questão</th>
                        <th class="n" data-ord="n">Vezes</th>
                        <th>Sequência</th>
                        <th class="n" data-ord="n">Acerto</th>
                        <th class="n opc" data-ord="n">TEC</th>
                        <th class="n opc" data-ord="n">Primeira</th>
                        <th class="n" data-ord="n">Última</th>
                        <th data-ord="n">Situação</th>
                        <th></th>
                    </tr></thead>
                    <tbody>
                        @foreach ($historico as $h)
                            <tr data-texto="{{ mb_strtolower($h['assunto'] . ' ' . $h['caderno'] . ' ' . $h['tec']) }}">
                                <td class="nome" data-v="{{ $h['assunto'] }}">
                                    {{ $h['assunto'] }}
                                    <small>@if ($h['tec_url'])<a href="{{ $h['tec_url'] }}" target="_blank" rel="noopener">#{{ $h['tec'] }}</a> · @endif{{ $h['caderno'] }}</small>
                                </td>
                                <td class="n" data-v="{{ $h['vezes'] }}">{{ $h['vezes'] }}×</td>
                                <td><span class="seq">@foreach ($h['seq'] as $s)<i class="{{ $s['ok'] ? 'ok' : '' }}" title="{{ $s['titulo'] }}"></i>@endforeach</span></td>
                                <td class="n" data-v="{{ $h['pct'] }}"><span class="pct {{ $tomPct($h['pct']) }}">{{ $h['acertos'] }}/{{ $h['vezes'] }}</span></td>
                                <td class="n opc" data-v="{{ $h['data_tec']?->timestamp ?? ($h['resultado_tec'] === 'certa' ? 1 : 0) }}">{{ $h['resultado_tec'] === 'certa' ? '✓' : ($h['resultado_tec'] === 'errada' ? '✗' : '—') }}@if ($h['data_tec'])<small class="muted" style="display:block;font-size:12px">{{ $h['data_tec']->format('d/m/y') }}</small>@endif</td>
                                <td class="n opc" data-v="{{ $h['primeira']->timestamp }}">{{ $data($h['primeira']) }}</td>
                                <td class="n" data-v="{{ $h['ultima']->timestamp }}">{{ $data($h['ultima']) }}</td>
                                <td data-v="{{ ['errando' => 0, 'revisando' => 1, 'dominado' => 2][$h['estado']] }}">
                                    <span class="est {{ $h['estado'] }}">{{ \App\Models\Concursos\MaterialQuestao::ESTADOS[$h['estado']] }}</span>
                                    @if ($h['proxima'])<small class="muted" style="display:block;font-size:12px">caixa {{ $h['caixa'] }} · volta {{ $h['proxima']->isToday() || $h['proxima']->isPast() ? 'hoje' : $h['proxima']->format('d/m') }}</small>@endif
                                </td>
                                <td class="n"><a href="{{ $h['refazer'] }}">Refazer</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <script>
    (() => {
        // Abas do desempenho.
        document.querySelectorAll('[data-aba]').forEach(b => b.addEventListener('click', () => {
            document.querySelectorAll('[data-aba]').forEach(x => x.classList.toggle('on', x === b));
            document.querySelectorAll('[data-painel]').forEach(p => { p.hidden = p.dataset.painel !== b.dataset.aba; });
        }));

        // Ordenar tabelas clicando no cabeçalho.
        document.querySelectorAll('table.ordenavel').forEach(tab => {
            tab.querySelectorAll('th[data-ord]').forEach(th => th.addEventListener('click', () => {
                const col = [...th.parentNode.children].indexOf(th);
                const desc = !th.classList.contains('desc');
                tab.querySelectorAll('th').forEach(x => x.classList.remove('asc', 'desc'));
                th.classList.add(desc ? 'desc' : 'asc');
                const num = th.dataset.ord === 'n';
                const val = tr => tr.children[col]?.dataset.v ?? tr.children[col]?.textContent ?? '';
                const linhas = [...tab.tBodies[0].rows];
                linhas.sort((a, b) => {
                    const x = val(a), y = val(b);
                    const r = num ? (parseFloat(x) || 0) - (parseFloat(y) || 0) : x.localeCompare(y, 'pt-BR');
                    return desc ? -r : r;
                });
                tab.tBodies[0].append(...linhas);
            }));
        });

        // Busca no histórico.
        const busca = document.querySelector('[data-busca]');
        busca?.addEventListener('input', () => {
            const t = busca.value.trim().toLowerCase();
            document.querySelectorAll('[data-historico] tbody tr').forEach(tr => { tr.hidden = t && !tr.dataset.texto.includes(t); });
        });

        // Busca nos cadernos.
        const buscaCad = document.querySelector('[data-busca-cad]');
        buscaCad?.addEventListener('input', () => {
            const t = buscaCad.value.trim().toLowerCase();
            document.querySelectorAll('.cad-item').forEach(el => { el.hidden = t && !el.dataset.texto.includes(t); });
        });

        // Prompt do Antigravity para substituir os comentários do caderno.
        document.querySelectorAll('[data-copiar-prompt]').forEach(a => a.addEventListener('click', ev => {
            ev.preventDefault();
            navigator.clipboard.writeText(a.dataset.copiarPrompt).then(() => {
                const antes = a.textContent;
                a.textContent = 'Copiado ✓';
                setTimeout(() => { a.textContent = antes; }, 1800);
            }, () => prompt('Copie o prompt:', a.dataset.copiarPrompt));
        }));

        // Atalhos de período (refeita no app).
        const form = document.getElementById('montar');
        // Limite só vale no modo teste.
        const modo = form?.querySelector('[data-modo]'), limite = form?.querySelector('[data-limite]');
        const ajustarLimite = () => { if (limite) limite.disabled = modo.value !== 'teste'; };
        modo?.addEventListener('change', ajustarLimite); ajustarLimite();
        form?.querySelectorAll('[data-periodo]').forEach(b => b.addEventListener('click', () => {
            const de = form.querySelector('[name=de]'), ate = form.querySelector('[name=ate]');
            if (b.dataset.periodo === '') { de.value = ate.value = ''; return; }
            const iso = d => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10);
            const hoje = new Date();
            ate.value = iso(hoje);
            de.value = iso(new Date(hoje.getTime() - +b.dataset.periodo * 86400000));
            const sit = form.querySelector('[name=situacao]');
            if (sit.value === 'fila' || sit.value === 'nunca') sit.value = 'feitas';
        }));
    })();
    </script>
@endif
