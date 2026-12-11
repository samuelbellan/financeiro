@extends('concursos.layout')

@section('title', 'Revisões')

@section('css')
    @include('concursos.material._estilo')
    .intro { margin: 0 0 20px; }
    .acompanhar { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; padding: 12px 16px; margin-bottom: 16px; border-radius: 12px; background: var(--accent-soft); }
    .acompanhar[hidden] { display: none; }
    .acompanhar span { color: var(--muted); font-size: 13px; }
    .acompanhar .acoes { display: flex; gap: 8px; }

    /* listas de cadernos */
    .fila { padding: 8px; margin-bottom: 20px; }
    .fila .secao-titulo { padding: 10px 10px 0; align-items: center; }
    .fila-item { display: flex; align-items: center; gap: 12px; padding: 10px; border-radius: 10px; text-decoration: none; color: var(--ink); transition: background-color .15s; }
    .fila-item:hover, .fila-item:focus-visible { background: var(--accent-soft); outline: none; }
    .fila-item .etq { min-width: 56px; justify-content: center; }
    .fila-texto { flex: 1; min-width: 0; }
    .fila-texto b { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fila-texto span { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 13px; color: var(--muted); }
    .ponto-cor { width: 8px; height: 8px; border-radius: 50%; flex: none; }
    .fila-ir { font-size: 13px; font-weight: 600; color: var(--accent); white-space: nowrap; transition: transform .2s var(--mola); }
    .fila-item:hover .fila-ir { transform: translateX(4px); }
    .fila-vazia { padding: 6px 10px 10px; color: var(--muted); font-size: 14px; }
    .seg > i { transform-origin: left; animation: crescer .7s cubic-bezier(.2,.7,.2,1) both .1s; }
    @keyframes crescer { from { transform: scaleX(0); } }

    /* semana */
    .semana { padding: 16px 18px; margin-top: 20px; }
    .semana .secao-titulo { align-items: center; }
    .semana .btn { padding: 4px 10px; font-size: 13px; }
    .dias { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; }
    .dia { display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 8px 2px; border-radius: 10px; border: 1px solid var(--line); font-size: 12px; color: var(--muted); }
    .dia b { font-size: 18px; line-height: 1.2; color: var(--ink); font-variant-numeric: tabular-nums; }
    .dia.feito { background: var(--ok-soft); border-color: transparent; }
    .dia.feito b { color: var(--ok); }
    .dia.hoje { outline: 2px solid var(--accent); outline-offset: 1px; }
    .dia.futuro { opacity: .5; }
    .registro { list-style: none; margin: 14px 0 0; padding: 0; font-size: 14px; }
    .registro li { display: flex; gap: 10px; padding: 8px 0; border-top: 1px solid var(--line); }
    .registro .quando { flex: none; width: 70px; font-weight: 600; }
    .registro ul { list-style: none; margin: 0; padding: 0; flex: 1; min-width: 0; }
    .registro ul li { display: flex; align-items: center; gap: 8px; border: 0; padding: 1px 0; }
    .registro ul .nome { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .registro ul .num { white-space: nowrap; font-variant-numeric: tabular-nums; color: var(--muted); }
    @media (max-width: 680px) { .registro ul .tipo { display: none; } }

    /* escolha da bateria */
    dialog.escolher { width: min(480px, calc(100vw - 24px)); border: 1px solid var(--line); border-radius: 16px; background: var(--card); color: var(--ink); padding: 20px; box-shadow: 0 24px 64px rgba(0,0,0,.3); }
    dialog.escolher::backdrop { background: rgba(10,12,18,.45); }
    dialog.escolher h2 { font-size: 17px; margin: 0 0 14px; line-height: 1.3; }
    dialog.escolher fieldset { border: 0; padding: 0; margin: 0 0 14px; display: grid; gap: 6px; }
    dialog.escolher legend { font-size: 13px; font-weight: 600; color: var(--muted); padding: 0; margin-bottom: 6px; }
    dialog.escolher .op { display: flex; align-items: flex-start; gap: 10px; border: 1px solid var(--line); border-radius: 10px; padding: 9px 12px; cursor: pointer; transition: border-color .15s, background-color .15s; }
    dialog.escolher .op:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
    dialog.escolher .op:has(input:disabled) { opacity: .45; cursor: not-allowed; }
    dialog.escolher .op input { margin-top: 4px; accent-color: var(--accent); }
    dialog.escolher .op b { display: block; font-size: 15px; }
    dialog.escolher .op small { color: var(--muted); font-size: 12.5px; }
    dialog.escolher .limite { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--muted); margin: -4px 0 14px 34px; }
    dialog.escolher .limite input { width: 90px; border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; padding: 5px 8px; font: inherit; }
    dialog.escolher .limite[hidden], dialog.escolher .acoes a[hidden] { display: none; }
    dialog.escolher .acoes { display: flex; gap: 8px; justify-content: flex-end; align-items: center; flex-wrap: wrap; }
    dialog.escolher .acoes a { margin-right: auto; font-size: 13px; }

    .livro-card { animation: surgir .4s var(--mola) both; transition: border-color .15s, box-shadow .2s, transform .2s; }
    .livro-card:hover { transform: translateY(-2px); box-shadow: 0 8px 22px rgba(16,24,40,.08); }

    /* estante */
    .estante { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .livro-card { display: flex; flex-direction: column; gap: 10px; margin: 0; text-decoration: none; color: inherit; border-left: 4px solid var(--cor); padding: 18px 20px; }
    .livro-card h3 { font-size: 16px; margin: 0; color: var(--ink); line-height: 1.35; }
    .livro-card .desc { font-size: 13px; color: var(--muted); margin: -6px 0 0; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    .livro-card .etqs { display: flex; gap: 6px; flex-wrap: wrap; }
    .livro-card .rodape { display: flex; justify-content: space-between; font-size: 13px; color: var(--muted); margin-top: auto; }
    .livro-vazio { grid-column: 1 / -1; }
    .livro-card .acoes-card { display: flex; gap: 8px; }
    .livro-card .acoes-card .btn { flex: 1; text-align: center; }

    /* desempenho por matéria */
    .desemp { padding: 16px 18px; }
    .rolar { overflow-x: auto; }
    .tab-desemp { width: 100%; border-collapse: collapse; font-size: 14px; }
    .tab-desemp th, .tab-desemp td { text-align: left; padding: 7px 6px; border-top: 1px solid var(--line); white-space: nowrap; }
    .tab-desemp th { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .03em; border-top: 0; }
    .tab-desemp .n { text-align: right; font-variant-numeric: tabular-nums; }
    .tab-desemp a { color: var(--ink); font-weight: 600; text-decoration: none; }
    .tab-desemp a:hover { color: var(--accent); }
    .tab-desemp .ponto-cor { display: inline-block; }
    .bom { color: var(--ok); } .medio { color: var(--warn); } .ruim { color: var(--no); font-weight: 700; }
    .desemp { margin-bottom: 20px; }
    @media (max-width: 680px) { .tab-desemp .opc { display: none; } }

    @media (max-width: 680px) { .estante { grid-template-columns: minmax(0, 1fr); } .fila-ir { display: none; } }
@endsection

@section('content')
@php
    $tom = fn (?int $v) => $v === null ? '' : ($v >= 80 ? 'bom' : ($v >= 60 ? 'medio' : 'ruim'));
    $etq = fn (?int $v) => $v === null ? 'neutra' : ($v >= 80 ? 'dom' : ($v >= 60 ? 'rev' : 'err'));
    $quando = fn ($d) => $d ? ($d->isToday() ? 'hoje' : ($d->isYesterday() ? 'ontem' : $d->format('d/m'))) : '—';
    $abrir = fn (array $c, string $situacao) => route('concursos.material.refazer', [$c['material'], 'caderno_tec' => $c['id'], 'situacao' => $situacao, 'iniciar' => 1]);
    // Clicar num caderno abre a escolha (quais questões e o modo); o href fica para quem abre em outra aba.
    $escolha = fn (array $c, ?string $resultado = null) => json_encode([
        'url' => route('concursos.material.refazer', $c['material']), 'id' => $c['id'], 'nome' => $c['nome'],
        'erradas' => $c['erradas'], 'certas' => $c['feitas'] - $c['erradas'], 'total' => $c['total'], 'resultado' => $resultado,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
@endphp
<div class="cabeca"><h1>Revisões</h1>
    <form method="POST" action="{{ route('concursos.tec.vigia') }}" target="_blank" title="Baixa do TEC os cadernos finalizados que ainda não estão no app e importa as questões (precisa do Chrome deste PC, logado no TEC, com a extensão do vigia)">
        @csrf
        <button class="btn" type="submit">Buscar cadernos novos do TEC</button>
    </form>
    <a class="btn" href="{{ route('concursos.material.preparo') }}" title="Comentários e trechos errados das questões em lote (Antigravity ou API de madrugada)">Comentários em lote</a>
</div>
@include('concursos.material._em_andamento')
@if ($releitura)
    <div class="acompanhar">
        <div><b>☕ Domingo: meia hora de releitura</b><br><span>{{ $releitura }} {{ $releitura === 1 ? 'confusão anotada' : 'confusões anotadas' }} nesta semana ainda sem reler.</span></div>
        <div class="acoes"><a class="btn main" href="{{ route('concursos.confusoes.semana') }}">Reler agora</a></div>
    </div>
@endif
<div class="acompanhar" data-acompanhar hidden>
    <div><b>📖 Você está com <q data-ac-titulo></q> aberta</b><br><span data-ac-info></span></div>
    <div class="acoes">
        <a class="btn" data-ac-abrir href="#">Só abrir nessa questão</a>
        <a class="btn main" data-ac-seguir href="#">Acompanhar</a>
    </div>
</div>

<section class="card fila" aria-labelledby="adicionados-titulo">
    <div class="secao-titulo"><h2 id="adicionados-titulo">Últimos cadernos adicionados</h2></div>
    @forelse ($adicionados as $c)
        @php $aberta = $emAndamento->firstWhere('caderno_tec', $c['id']); @endphp
        <a class="fila-item" href="{{ $aberta['url'] ?? $abrir($c, $c['feitas'] ? 'erradas_tec' : 'todas') }}" @unless ($aberta) data-escolher="{{ $escolha($c) }}" @endunless>
            <span class="etq neutra" title="questões no caderno">{{ $c['total'] }} q</span>
            <span class="fila-texto">
                <b>{{ $c['nome'] }}</b>
                <span><i class="ponto-cor" style="background: {{ $c['material']->cor() }}"></i>{{ $c['material']->titulo }} · adicionado {{ $quando($c['adicionado']) }} · {{ $c['feitas'] ? $c['tec_pct'] . '% no TEC' : 'para fazer no app' }}</span>
            </span>
            <span class="fila-ir">{{ $aberta ? 'Continuar →' : 'Abrir →' }}</span>
        </a>
    @empty
        <div class="fila-vazia">Nenhum caderno do TEC ainda.</div>
    @endforelse
</section>

<section class="card fila" aria-labelledby="feitos-titulo">
    <div class="secao-titulo"><h2 id="feitos-titulo">Últimos cadernos feitos</h2></div>
    @forelse ($feitos as $c)
        @php $u = $c['ultimo']; @endphp
        @php $continuar = $u['rodada'] && !$u['terminada']; @endphp
        <a class="fila-item" href="{{ $u['rodada'] ? route($u['terminada'] ? 'concursos.material.rodada.resultado' : 'concursos.material.rodada', [$c['material'], $u['rodada']]) : $abrir($c, 'erradas_tec') }}"
           @unless ($continuar) data-escolher="{{ $escolha($c, $u['rodada'] ? route('concursos.material.rodada.resultado', [$c['material'], $u['rodada']]) : null) }}" @endunless>
            <span class="etq {{ $etq($u['pct']) }}" title="acerto">{{ $u['pct'] === null ? '—' : $u['pct'] . '%' }}</span>
            <span class="fila-texto">
                <b>{{ $c['nome'] }}</b>
                <span><i class="ponto-cor" style="background: {{ $c['material']->cor() }}"></i>{{ $c['material']->titulo }} · {{ $quando($u['quando']) }} no {{ $u['onde'] }} · {{ $u['feitas'] }}/{{ $u['de'] }} questões</span>
            </span>
            <span class="fila-ir">{{ $continuar ? 'Continuar →' : 'Fazer →' }}</span>
        </a>
    @empty
        <div class="fila-vazia">Nenhum caderno feito ainda.</div>
    @endforelse
</section>

@if ($materiais->isNotEmpty() && $desempenho->isNotEmpty())
    <section class="card desemp" aria-labelledby="desemp-titulo">
        <div class="secao-titulo"><h2 id="desemp-titulo">Desempenho por matéria</h2><span class="muted small">TEC = acerto no caderno (quando as certas foram importadas) · App = acerto nas vezes que refez aqui</span></div>
        <div class="rolar">
            <table class="tab-desemp">
                <thead><tr><th>Matéria</th><th class="n">Questões</th><th class="n">TEC</th><th class="n">Refeitas</th><th class="n opc">Tentativas</th><th class="n">App</th><th class="n">Ainda erro</th><th class="n opc">Errei 2+</th><th class="n opc">Chutes</th><th class="n opc">Última</th></tr></thead>
                <tbody>
                    @foreach ($materiais as $m)
                        @continue(!isset($desempenho[$m->id]))
                        @php $d = $desempenho[$m->id]; @endphp
                        <tr>
                            <td><i class="ponto-cor" style="background: {{ $m->cor() }}"></i> <a href="{{ route('concursos.material.refazer', $m) }}">{{ $m->titulo }}</a></td>
                            <td class="n">{{ $d['total'] }}</td>
                            <td class="n">@if ($d['tec_pct'] !== null)<b class="{{ $tom($d['tec_pct']) }}">{{ $d['tec_pct'] }}%</b>@else<span class="muted" title="só as erradas foram importadas">{{ $d['tec_erradas'] }} ✗</span>@endif</td>
                            <td class="n">{{ $d['feitas'] }}<span class="muted">/{{ $d['total'] }}</span></td>
                            <td class="n opc">{{ $d['tentativas'] }}</td>
                            <td class="n">@if ($d['app_pct'] !== null)<b class="{{ $tom($d['app_pct']) }}">{{ $d['app_pct'] }}%</b>@else<span class="muted">—</span>@endif</td>
                            <td class="n {{ $d['errando'] ? 'ruim' : '' }}">{{ $d['errando'] }}</td>
                            <td class="n opc {{ $d['reincidentes'] ? 'ruim' : '' }}">{{ $d['reincidentes'] }}</td>
                            <td class="n opc {{ $d['chutes'] ? 'medio' : '' }}">{{ $d['chutes'] }}</td>
                            <td class="n opc">{{ $quando($d['ultima']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

<div class="secao-titulo"><h2>Matérias</h2>@if ($materiais->isNotEmpty())<span class="muted small">{{ $materiais->count() }}</span>@endif</div>
<div class="estante">
    @forelse ($materiais as $m)
        @php
            $c = $contagens[$m->id] ?? [];
            $err = $c['errando'] ?? 0; $rev = $c['revisando'] ?? 0; $dom = $c['dominado'] ?? 0;
            $total = $err + $rev + $dom;
        @endphp
        <div class="card livro-card" style="--cor: {{ $m->cor() }}">
            <h3><a href="{{ route('concursos.material.refazer', $m) }}" style="color:inherit;text-decoration:none">{{ $m->titulo }}</a></h3>
            @if ($m->descricao)<p class="desc">{{ $m->descricao }}</p>@endif
            <div class="seg" role="img" aria-label="{{ $err }} ainda erro, {{ $rev }} revisando, {{ $dom }} dominados">
                @if ($total)
                    <i class="err" style="width: {{ $err / $total * 100 }}%"></i><i class="rev" style="width: {{ $rev / $total * 100 }}%"></i><i class="dom" style="width: {{ $dom / $total * 100 }}%"></i>
                @endif
            </div>
            <div class="etqs">
                <span class="etq err">{{ $err }} ainda erro</span>
                <span class="etq rev">{{ $rev }} revisando</span>
                <span class="etq dom">{{ $dom }} dominadas</span>
            </div>
            <div class="rodape">
                <span>{{ $total }} questões · {{ $total ? round($dom / $total * 100) : 0 }}% dominadas</span>
                @if ($c['hoje'] ?? 0)<span>{{ $c['hoje'] }} para hoje</span>@endif
            </div>
            <div class="acoes-card">
                <a class="btn" href="{{ route('concursos.material.refazer', $m) }}">Questões</a>
                @if ($c['hoje'] ?? 0)<a class="btn main" href="{{ route('concursos.material.refazer', [$m, 'situacao' => 'fila', 'iniciar' => 1]) }}">Revisar {{ $c['hoje'] }}</a>@endif
            </div>
        </div>
    @empty
        <div class="card muted livro-vazio">Nenhuma matéria ainda. Crie um livro na aba <a href="{{ route('concursos.material.index') }}">Resumos</a>.</div>
    @endforelse
</div>

<section class="card semana" id="semana" aria-labelledby="semana-titulo">
    <div class="secao-titulo">
        <h2 id="semana-titulo">{{ $semana['atras'] ? 'Semana' : 'Esta semana' }} · {{ $semana['inicio']->format('d/m') }} a {{ $semana['fim']->format('d/m') }}</h2>
        <span class="muted small">{{ $semana['ativos'] }}/7 dias · {{ $semana['questoes'] }} questões</span>
        <a class="btn" href="{{ route('concursos.revisoes', ['semana' => $semana['atras'] + 1]) }}#semana" aria-label="Semana anterior">←</a>
        @if ($semana['atras'])<a class="btn" href="{{ route('concursos.revisoes', $semana['atras'] > 1 ? ['semana' => $semana['atras'] - 1] : []) }}#semana" aria-label="Semana seguinte">→</a>@endif
    </div>
    <div class="dias">
        @foreach ($semana['dias'] as $d)
            <div class="dia {{ $d['questoes'] ? 'feito' : '' }} {{ $d['data']->isToday() ? 'hoje' : '' }} {{ $d['data']->isFuture() ? 'futuro' : '' }}">
                <span>{{ $d['nome'] }} {{ $d['data']->format('d') }}</span>
                <b>{{ $d['questoes'] ?: '·' }}</b>
                <span class="visually-hidden">questões</span>
            </div>
        @endforeach
    </div>
    <ul class="registro">
        @foreach ($semana['dias'] as $d)
            @continue(!$d['atividades'])
            <li>
                <span class="quando">{{ $d['nome'] }} {{ $d['data']->format('d/m') }}</span>
                <ul>
                    @foreach ($d['atividades'] as $a)
                        <li>
                            <i class="ponto-cor" style="background: {{ $a['material']?->cor() ?? 'var(--muted)' }}"></i>
                            <span class="nome" title="{{ $a['titulo'] }}">{{ $a['titulo'] }} <span class="muted tipo">· {{ $a['tipo'] }}</span></span>
                            <span class="num">{{ $a['questoes'] }} q @if ($a['pct'] !== null)· <b class="{{ $tom($a['pct']) }}">{{ $a['pct'] }}%</b>@endif</span>
                        </li>
                    @endforeach
                </ul>
            </li>
        @endforeach
    </ul>
</section>

<dialog class="escolher" data-escolha aria-labelledby="escolha-titulo">
    <form method="GET" data-escolha-form>
        <h2 id="escolha-titulo" data-escolha-nome></h2>
        <input type="hidden" name="caderno_tec">
        <input type="hidden" name="iniciar" value="1">
        <fieldset>
            <legend>Quais questões</legend>
            <label class="op"><input type="radio" name="situacao" value="erradas_tec"><span><b>Erradas no TEC</b><small data-n="erradas"></small></span></label>
            <label class="op"><input type="radio" name="situacao" value="certas_tec"><span><b>Certas no TEC</b><small data-n="certas"></small></span></label>
            <label class="op"><input type="radio" name="situacao" value="todas"><span><b>Todas do caderno</b><small data-n="total"></small></span></label>
        </fieldset>
        <fieldset>
            <legend>Modo</legend>
            <label class="op"><input type="radio" name="modo" value="estudo" checked><span><b>Resolução normal</b><small>corrige questão a questão</small></span></label>
            <label class="op"><input type="radio" name="modo" value="teste"><span><b>Teste</b><small>gabarito só na entrega, com cronômetro</small></span></label>
            <div class="limite" data-limite-box hidden>Limite <input type="number" name="limite" min="1" max="600" placeholder="sem" disabled> min</div>
            <label class="op"><input type="radio" name="modo" value="ver"><span><b>Só visualizar as resolvidas</b><small>com o resultado, as anotações e a caneta, sem responder de novo</small></span></label>
        </fieldset>
        <div class="acoes">
            <a data-escolha-resultado hidden>Ver o resultado da última rodada</a>
            <button type="button" class="btn" data-escolha-fechar>Cancelar</button>
            <button type="submit" class="btn main">Começar</button>
        </div>
    </form>
</dialog>
@endsection

@section('js')
<script>
(async () => {
    // Rodada aberta em outro aparelho (o PC): oferece abrir aqui na mesma questão e ir junto.
    const box = document.querySelector('[data-acompanhar]');
    let meu = '';
    try { meu = localStorage.getItem('aparelho-id') || ''; } catch (err) { /* sem armazenamento */ }
    let d = null;
    try { const r = await fetch(@json(route('concursos.acompanhar')), { headers: { 'Accept': 'application/json' } }); d = r.ok ? (await r.json()).ativa : null; } catch (err) { return; }
    if (!d || d.aparelho === meu) return;
    const ha = d.ha_seg < 60 ? 'agora há pouco' : `há ${Math.round(d.ha_seg / 60)} min`;
    box.querySelector('[data-ac-titulo]').textContent = d.titulo || 'uma rodada';
    box.querySelector('[data-ac-info]').textContent = `${d.materia} · questão ${d.pos} de ${d.total} · em outro aparelho, ${ha}. Gostaria de acompanhar?`;
    const url = (extra) => { const u = new URL(d.url, location.origin); u.searchParams.set('q', d.questao); if (extra) u.searchParams.set('seguir', '1'); return u.toString(); };
    box.querySelector('[data-ac-abrir]').href = url(false);
    box.querySelector('[data-ac-seguir]').href = url(true);
    box.hidden = false;
    document.querySelector(`[data-andamento-rodada="${d.rodada}"]`)?.remove(); // já está no aviso de cima
    const lista = document.querySelector('.em-andamento');
    if (lista && !lista.querySelector('[data-andamento-rodada]')) lista.remove();
})();
(() => {
    const dlg = document.querySelector('[data-escolha]'), form = dlg.querySelector('form');
    const limite = form.querySelector('[name=limite]'), limiteBox = dlg.querySelector('[data-limite-box]');
    const ajustar = () => { const t = form.modo.value === 'teste'; limiteBox.hidden = !t; limite.disabled = !t; };
    form.addEventListener('change', ajustar);
    dlg.querySelector('[data-escolha-fechar]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    const qtd = n => n === 1 ? '1 questão' : `${n} questões`;
    document.addEventListener('click', e => {
        const a = e.target.closest('[data-escolher]');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
        e.preventDefault();
        const c = JSON.parse(a.dataset.escolher);
        form.action = c.url;
        form.caderno_tec.value = c.id;
        dlg.querySelector('[data-escolha-nome]').textContent = c.nome;
        ['erradas', 'certas', 'total'].forEach(k => {
            dlg.querySelector(`[data-n="${k}"]`).textContent = c[k] ? qtd(c[k]) : (k === 'total' ? '' : 'nenhuma neste caderno');
            form.querySelector(`[name=situacao][value="${k === 'erradas' ? 'erradas_tec' : k === 'certas' ? 'certas_tec' : 'todas'}"]`).disabled = !c[k];
        });
        form.querySelector(`[name=situacao][value="${c.erradas ? 'erradas_tec' : 'todas'}"]`).checked = true;
        const res = dlg.querySelector('[data-escolha-resultado]');
        res.hidden = !c.resultado; if (c.resultado) res.href = c.resultado;
        ajustar();
        dlg.showModal();
    });
})();
</script>
@endsection
