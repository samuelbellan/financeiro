{{-- Rodadas começadas e não terminadas (do banco): continuar de qualquer aparelho, mesmo depois que o "acompanhar" expirou. --}}
@if (!empty($emAndamento) && count($emAndamento))
    <section class="em-andamento" aria-labelledby="andamento-titulo">
        <b id="andamento-titulo">⏸ Em andamento</b>
        @foreach ($emAndamento as $r)
            <div class="andamento-linha" data-andamento-rodada="{{ $r['id'] }}">
            <a class="andamento-item" href="{{ $r['url'] }}">
                <span class="andamento-texto">
                    <b>{{ $r['titulo'] }}</b>
                    <span><i class="ponto-cor" style="background: {{ $r['cor'] }}"></i>{{ $r['materia'] }} · {{ $r['feitas'] }}/{{ $r['de'] }} {{ $r['teste'] ? 'marcadas (teste)' : 'respondidas' }} · parou {{ $r['quando']->isToday() ? 'hoje às ' . $r['quando']->format('H:i') : ($r['quando']->isYesterday() ? 'ontem às ' . $r['quando']->format('H:i') : $r['quando']->format('d/m')) }}</span>
                </span>
                <span class="andamento-ir">Continuar de onde parou →</span>
            </a>
            <form method="POST" action="{{ $r['descartar'] }}" class="andamento-descartar"
                  onsubmit="return confirm('Descartar esta sessão de estudo?

Ela sai de “Em andamento”. As respostas que você já deu continuam no histórico das questões.')">
                @csrf @method('DELETE')
                <button type="submit" title="Descartar sessão" aria-label="Descartar a sessão {{ $r['titulo'] }}">✕ Descartar</button>
            </form>
            </div>
        @endforeach
    </section>
    <style>
        .em-andamento { display: flex; flex-direction: column; gap: 4px; padding: 10px 12px; margin-bottom: 16px; border-radius: 12px; background: var(--accent-soft); }
        .em-andamento > b { font-size: 14px; padding: 0 4px; }
        .andamento-linha { display: flex; align-items: center; gap: 4px; }
        .andamento-linha > .andamento-item { flex: 1; min-width: 0; }
        .andamento-descartar { margin: 0; }
        .andamento-descartar button { border: 0; background: none; color: var(--muted); font: inherit; font-size: 12px; padding: 6px 8px; border-radius: 8px; cursor: pointer; white-space: nowrap; }
        .andamento-descartar button:hover, .andamento-descartar button:focus-visible { color: #c0392b; background: color-mix(in srgb, #c0392b 10%, transparent); outline: none; }
        .andamento-item { display: flex; align-items: center; gap: 12px; padding: 8px 4px; border-radius: 8px; text-decoration: none; color: var(--ink); }
        .andamento-item:hover, .andamento-item:focus-visible { background: color-mix(in srgb, var(--accent) 10%, transparent); outline: none; }
        .andamento-texto { flex: 1; min-width: 0; }
        .andamento-texto b { display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .andamento-texto span { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 13px; color: var(--muted); }
        .andamento-texto .ponto-cor { width: 8px; height: 8px; border-radius: 50%; flex: none; }
        .andamento-ir { font-size: 13px; font-weight: 600; color: var(--accent); white-space: nowrap; }
        @media (max-width: 560px) { .andamento-item { flex-wrap: wrap; } .andamento-ir { width: 100%; } }
    </style>
@endif
