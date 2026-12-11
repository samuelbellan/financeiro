@php $p = $r->progresso(); @endphp
<a class="card rev elevar" href="{{ route('concursos.revisao-guiada.show', $r) }}">
    <div class="tx">
        <b>{{ $r->titulo }}</b>
        <div class="meta">
            <span>{{ $r->material?->titulo ?? $r->disciplina ?? 'Sem matéria' }}</span>
            @if ($r->guruja_reforco_id)<span>· Guruja{{ $r->guruja_questoes ? ' · ' . $r->guruja_acertos . '/' . $r->guruja_questoes : '' }}{{ $r->guruja_concluido ? ' · ✓ concluído lá' : '' }}</span>@endif
            @if (!$r->material_id || !$r->caderno_tec)<span class="falta">· escolher o caderno</span>@endif
            <span>· {{ $r->created_at->timezone(config('concursos.fuso'))->format('d/m') }}</span>
        </div>
    </div>
    <div class="prog">{{ $p['feitos'] }}/{{ $p['total'] }} passos<div class="seg"><i class="dom" style="width: {{ $p['total'] ? $p['feitos'] / $p['total'] * 100 : 0 }}%"></i></div></div>
</a>
