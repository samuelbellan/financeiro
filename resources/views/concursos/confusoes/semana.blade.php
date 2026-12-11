@extends('concursos.layout')

@section('title', 'Releitura da semana')

@section('css')
    @include('concursos.material._estilo')
    .navega { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin: 0 0 16px; color: var(--muted); font-size: 14px; }
    .navega .btn { padding: 4px 10px; font-size: 13px; }
    .progresso { flex: 1; min-width: 160px; display: flex; align-items: center; gap: 8px; }
    .progresso .barra { flex: 1; height: 6px; border-radius: 99px; background: var(--line); overflow: hidden; max-width: 220px; }
    .progresso .barra i { display: block; height: 100%; background: var(--ok); transition: width .3s; }
    .leitura { max-width: 760px; }
    .materia-h { font-size: 17px; margin: 26px 0 10px; }
    .item { padding: 16px 18px; margin-bottom: 12px; transition: opacity .2s; }
    .item.lida { opacity: .55; }
    .item .meta { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; font-size: 13px; color: var(--muted); margin-bottom: 10px; }
    .item .meta a { color: var(--accent); text-decoration: none; font-weight: 600; }
    .item .meta label { margin-left: auto; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; font-weight: 600; color: var(--ink); }
    .frase { font-size: 16.5px; line-height: 1.55; margin: 0 0 8px; padding-left: 12px; border-left: 3px solid; white-space: pre-line; }
    .frase small { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 2px; }
    .frase.ach { border-color: var(--no); }
    .frase.ach small { color: var(--no); }
    .frase.ver { border-color: var(--ok); margin-bottom: 0; }
    .frase.ver small { color: var(--ok); }
    .frase .falta { color: var(--muted); font-style: italic; }
    .vazio { padding: 28px; text-align: center; color: var(--muted); }
@endsection

@section('content')
<div class="cabeca">
    <h1>Releitura da semana</h1>
    <a class="btn" href="{{ route('concursos.confusoes.index') }}">Caderno de confusões</a>
</div>
<div class="navega">
    <a class="btn" href="{{ route('concursos.confusoes.semana', ['semana' => $atras + 1]) }}" aria-label="Semana anterior">←</a>
    <span>{{ $inicio->format('d/m') }} a {{ $fim->format('d/m/Y') }}{{ $atras === 0 ? ' (esta semana)' : '' }}</span>
    @if ($atras > 0)<a class="btn" href="{{ route('concursos.confusoes.semana', ['semana' => $atras - 1]) }}" aria-label="Próxima semana">→</a>@endif
    @if ($n)
        <span class="progresso"><span class="barra"><i data-barra style="width: {{ round(100 * $lidas / $n) }}%"></i></span><span data-contador>{{ $lidas }} de {{ $n }} relidas</span></span>
    @endif
</div>

<div class="leitura">
    @forelse ($porMateria as $materia => $itens)
        <h2 class="materia-h">{{ $materia }}</h2>
        @foreach ($itens as $it)
            <div class="card item{{ $it['relida_em'] ? ' lida' : '' }}" data-item>
                <div class="meta">
                    @if ($it['assunto'])<span>{{ $it['assunto'] }}</span>·@endif
                    <span>{{ ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'][$it['quando']->dayOfWeek] }} {{ $it['quando']->format('d/m') }}</span>·
                    <a href="{{ $it['questao'] }}" target="_blank" rel="noopener">questão ↗</a>
                    <label><input type="checkbox" data-relida="{{ $it['relida'] }}" @checked($it['relida_em'])> li</label>
                </div>
                <p class="frase ach"><small>Eu achava que</small>@if ($it['achava']){{ $it['achava'] }}@else<span class="falta">não anotei — <a href="{{ route('concursos.confusoes.index', ['pendentes' => 1]) }}">anotar</a></span>@endif</p>
                <p class="frase ver"><small>Na verdade</small>@if ($it['verdade']){{ $it['verdade'] }}@else<span class="falta">não anotei</span>@endif</p>
            </div>
        @endforeach
    @empty
        <div class="card vazio">Nenhuma confusão anotada nesta semana.</div>
    @endforelse
</div>
@endsection

@section('js')
<script>
(() => {
    const token = @json(csrf_token());
    const total = {{ $n }};
    const contar = () => {
        const lidas = document.querySelectorAll('[data-relida]:checked').length;
        const c = document.querySelector('[data-contador]'), b = document.querySelector('[data-barra]');
        if (c) c.textContent = `${lidas} de ${total} relidas`;
        if (b) b.style.width = (total ? Math.round(100 * lidas / total) : 0) + '%';
    };
    document.querySelectorAll('[data-relida]').forEach(chk => chk.addEventListener('change', async () => {
        const item = chk.closest('[data-item]');
        item.classList.toggle('lida', chk.checked); contar();
        const corpo = new FormData(); corpo.append('_token', token); corpo.append('lida', chk.checked ? '1' : '0');
        try {
            const r = await fetch(chk.dataset.relida, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw new Error(r.status);
        } catch (err) {
            chk.checked = !chk.checked; item.classList.toggle('lida', chk.checked); contar();
            alert('Não consegui marcar como lida.');
        }
    }));
})();
</script>
@endsection
