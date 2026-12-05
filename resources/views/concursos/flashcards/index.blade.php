@extends('concursos.layout')

@section('title', 'Flashcards')

@section('head')
    @vite(['resources/js/concursos/flashcards.js'])
@endsection

@section('css')
    :root {
        --fc-heat-0: #ebedf0; --fc-heat-1: #c6dbfd; --fc-heat-2: #8db3f9;
        --fc-heat-3: #4f86f7; --fc-heat-4: #1e4fc2; --fc-heat-5: #10307a;
    }
    :root[data-theme=dark] {
        --fc-heat-0: #222836; --fc-heat-1: #1c3461; --fc-heat-2: #24498f;
        --fc-heat-3: #3466cc; --fc-heat-4: #6e9cf8; --fc-heat-5: #b4cefc;
    }
    .fc-subtabs {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 6px;
        margin: 0 0 16px;
        background: var(--card);
        padding: 5px;
        border-radius: 12px;
        border: 1px solid var(--line);
    }
    .fc-subtabs button {
        border: 0;
        background: transparent;
        padding: 9px 8px;
        border-radius: 8px;
        font: 600 14px/1.2 Inter, system-ui, sans-serif;
        color: var(--muted);
        cursor: pointer;
        transition: background .15s, color .15s;
    }
    .fc-subtabs button:hover { color: var(--ink); }
    .fc-subtabs button.active {
        background: var(--accent);
        color: var(--accent-ink);
    }
    .fc-title { margin: 0 0 4px; font-size: 17px; font-weight: 700; }
    .fc-resume {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 10px 14px;
        margin-bottom: 14px;
        background: var(--accent-soft);
        border: 1px solid color-mix(in srgb, var(--accent) 35%, transparent);
    }
    .fc-resume-actions { display: flex; gap: 8px; }
    .fc-error {
        background: var(--no-soft);
        border: 1px solid color-mix(in srgb, var(--no) 40%, transparent);
        color: var(--no);
        padding: 10px 14px;
        border-radius: 10px;
        font-size: 14px;
        margin-bottom: 14px;
    }
    .fc-toast {
        background: var(--accent-soft);
        border: 1px solid color-mix(in srgb, var(--accent) 35%, transparent);
        color: var(--ink);
        padding: 8px 14px;
        border-radius: 10px;
        font-size: 13px;
        margin-bottom: 12px;
        text-align: center;
    }
    .fc-quick-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 12px;
    }
    .fc-streak-pill {
        background: var(--warn-soft);
        border: 1px solid color-mix(in srgb, var(--warn) 40%, transparent);
        color: var(--warn);
        padding: 5px 12px;
        border-radius: 999px;
        font-size: 13px;
        font-weight: 700;
        white-space: nowrap;
    }
    .fc-kpis {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
        margin: 12px 0;
    }
    .fc-kpi {
        background: var(--bg);
        border: 1px solid var(--line);
        border-radius: 10px;
        padding: 10px 8px;
        text-align: center;
    }
    .fc-kpi strong { display: block; font-size: 19px; line-height: 1.25; font-variant-numeric: tabular-nums; }
    .fc-kpi span { font-size: 12px; color: var(--muted); }
    .c-new { color: var(--accent); }
    .c-learn { color: var(--warn); }
    .c-due { color: var(--ok); }

    .fc-mode-row, .fc-origin-row {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin: 10px 0;
    }
    .fc-chip {
        border: 1px solid var(--line);
        background: var(--card);
        color: var(--muted);
        padding: 6px 12px;
        border-radius: 999px;
        font: 600 13px/1.2 Inter, system-ui, sans-serif;
        cursor: pointer;
    }
    .fc-chip:hover { color: var(--ink); border-color: color-mix(in srgb, var(--accent) 40%, var(--line)); }
    .fc-chip.active {
        background: var(--accent);
        border-color: var(--accent);
        color: var(--accent-ink);
    }
    .fc-quick-btns {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 8px;
        margin-top: 12px;
    }
    .fc-go-btn { padding: 10px 8px; font-size: 14px; }
    .fc-filters { margin: 14px 0; }
    .fc-search {
        width: 100%;
        padding: 10px 14px;
        border-radius: 10px;
        border: 1px solid var(--line);
        background: var(--card);
        color: var(--ink);
        font: inherit;
        font-size: 15px;
    }
    .fc-list { display: flex; flex-direction: column; gap: 10px; }
    .fc-materia { padding: 14px 16px; margin: 0; }
    .fc-materia-row { display: flex; align-items: center; gap: 10px; }
    .fc-materia-toggle {
        flex: 1;
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 10px;
        background: transparent;
        border: 0;
        padding: 0;
        text-align: left;
        color: inherit;
        cursor: pointer;
    }
    .fc-chevron { display: inline-block; transition: transform .15s ease; color: var(--muted); font-size: 14px; }
    .fc-chevron.open { transform: rotate(90deg); }
    .fc-materia-info { min-width: 0; display: flex; flex-direction: column; }
    .fc-materia-info strong { font-size: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fc-anki-counts {
        display: flex;
        gap: 9px;
        font-weight: 700;
        font-size: 13px;
        font-variant-numeric: tabular-nums;
        flex-shrink: 0;
    }
    .fc-mastery-bar {
        height: 5px;
        background: var(--line);
        border-radius: 999px;
        overflow: hidden;
        margin-top: 10px;
    }
    .fc-mastery-bar > div {
        height: 100%;
        background: var(--ok);
        border-radius: 999px;
        transition: width .25s ease;
    }
    .fc-assuntos {
        margin-top: 12px;
        padding-top: 10px;
        border-top: 1px solid var(--line);
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    .fc-assunto-row {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 10px;
        border-radius: 10px;
        background: var(--bg);
    }
    .fc-assunto-name {
        flex: 1;
        min-width: 0;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 7px;
        flex-wrap: wrap;
    }
    .fc-src-badge {
        font-size: 11px;
        font-weight: 700;
        padding: 2px 7px;
        border-radius: 999px;
        text-transform: uppercase;
        letter-spacing: .03em;
    }
    .fc-src-badge.src-esquematizaai { background: var(--accent-soft); color: var(--accent); }
    .fc-src-badge.src-x_resumos { background: color-mix(in srgb, #9b5de5 18%, transparent); color: #9b5de5; }
    .fc-src-badge.src-manual { background: var(--ok-soft); color: var(--ok); }
    .fc-src-badge.src-onde_erro { background: var(--no-soft); color: var(--no); }
    .btn.fc-sm { padding: 6px 12px; font-size: 13px; border-radius: 8px; }

    /* Player Anki */
    .fc-player-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .fc-progress-wrap { flex: 1; min-width: 0; }
    .fc-progress-meta {
        display: flex;
        justify-content: space-between;
        gap: 8px;
        font-size: 13px;
        color: var(--muted);
        margin-bottom: 5px;
    }
    .fc-progress-meta span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .fc-progress-track { height: 7px; background: var(--line); border-radius: 999px; overflow: hidden; }
    .fc-progress-fill { height: 100%; background: var(--accent); transition: width .2s ease; }
    .fc-card { padding: 22px; min-height: 240px; }
    .fc-card-head { display: flex; flex-direction: column; gap: 8px; margin-bottom: 12px; }
    .fc-crumb { font-size: 13px; color: var(--muted); display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
    .fc-crumb-mat { font-weight: 700; color: var(--accent); }
    .fc-badges { display: flex; flex-wrap: wrap; gap: 6px; }
    .fc-pill {
        font-size: 12px;
        font-weight: 700;
        padding: 2px 9px;
        border-radius: 999px;
        background: var(--bg);
        border: 1px solid var(--line);
        color: var(--muted);
    }
    .fc-pill.state-new { color: var(--accent); border-color: color-mix(in srgb, var(--accent) 40%, transparent); }
    .fc-pill.state-learning, .fc-pill.state-relearning { color: var(--warn); border-color: color-mix(in srgb, var(--warn) 40%, transparent); }
    .fc-pill.state-review { color: var(--ok); border-color: color-mix(in srgb, var(--ok) 40%, transparent); }
    .fc-pill.leech { color: var(--no); border-color: color-mix(in srgb, var(--no) 50%, transparent); }
    .fc-topico {
        font-size: 13px;
        font-style: italic;
        color: var(--muted);
        margin-bottom: 12px;
        padding-bottom: 8px;
        border-bottom: 1px dashed var(--line);
    }
    .fc-front { font-size: 17px; line-height: 1.6; word-break: break-word; }
    .fc-cloze-blank {
        display: inline-block;
        background: var(--accent-soft);
        color: var(--accent);
        border: 1px dashed var(--accent);
        border-radius: 6px;
        padding: 0 8px;
        font-weight: 700;
    }
    .fc-cloze-ans {
        display: inline-block;
        background: var(--ok-soft);
        color: var(--ok);
        border-radius: 6px;
        padding: 0 7px;
        font-weight: 700;
    }
    .fc-divider { border: 0; border-top: 1px solid var(--line); margin: 18px 0; }
    .fc-answer-banner {
        padding: 12px 16px;
        border-radius: 10px;
        background: var(--accent-soft);
        border-left: 4px solid var(--accent);
        font-weight: 700;
        font-size: 16px;
        margin-bottom: 14px;
    }
    .fc-answer-banner.is-certo {
        background: var(--ok-soft);
        border-left-color: var(--ok);
        color: var(--ok);
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .fc-answer-banner.is-errado {
        background: var(--no-soft);
        border-left-color: var(--no);
        color: var(--no);
        text-transform: uppercase;
        letter-spacing: .04em;
    }
    .fc-verso { font-size: 15px; line-height: 1.6; word-break: break-word; }
    .fc-img {
        max-width: 100%;
        height: auto;
        border-radius: 8px;
        margin: 10px 0;
        background: #ffffff;
        padding: 4px;
        border: 1px solid var(--line);
    }
    .fc-dica-box {
        margin-top: 12px;
        padding: 10px 14px;
        border-radius: 10px;
        background: var(--warn-soft);
        border: 1px solid color-mix(in srgb, var(--warn) 35%, transparent);
        font-size: 14px;
        line-height: 1.5;
    }
    .fc-extra-toggle { margin-top: 14px; }
    .fc-saiba {
        margin-top: 14px;
        border: 1px solid var(--line);
        border-radius: 10px;
        padding: 10px 14px;
        background: var(--bg);
    }
    .fc-saiba summary { cursor: pointer; font-size: 14px; font-weight: 700; color: var(--accent); }
    .fc-saiba-body { margin-top: 10px; font-size: 14px; line-height: 1.55; }
    .fc-controls {
        margin-top: 14px;
        position: sticky;
        bottom: 12px;
        background: var(--bg);
        padding: 6px 0;
    }
    .fc-reveal-btn { width: 100%; padding: 14px; font-size: 16px; }
    .fc-rating-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; }
    .fc-rate {
        border: 1px solid var(--line);
        border-radius: 12px;
        padding: 12px 8px;
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 3px;
        background: var(--card);
        color: var(--ink);
        font: inherit;
        cursor: pointer;
        transition: transform .1s ease, border-color .15s, box-shadow .15s;
    }
    .fc-rate:hover:not(:disabled) { box-shadow: 0 4px 12px rgba(0, 0, 0, .08); }
    .fc-rate:active:not(:disabled) { transform: scale(.97); }
    .fc-rate strong { font-size: 15px; }
    .fc-rate-int { font-size: 12px; color: var(--muted); font-weight: 600; }
    .fc-rate.r1 { border-color: color-mix(in srgb, var(--no) 55%, transparent); }
    .fc-rate.r1 strong { color: var(--no); }
    .fc-rate.r2 { border-color: color-mix(in srgb, var(--warn) 55%, transparent); }
    .fc-rate.r2 strong { color: var(--warn); }
    .fc-rate.r3 { border-color: color-mix(in srgb, var(--ok) 55%, transparent); }
    .fc-rate.r3 strong { color: var(--ok); }
    .fc-rate.r4 { border-color: color-mix(in srgb, var(--accent) 55%, transparent); }
    .fc-rate.r4 strong { color: var(--accent); }
    .fc-kbd { font-size: 11px; opacity: .65; padding: 1px 6px; border-radius: 4px; border: 1px solid currentColor; }

    /* Sessão concluída */
    .fc-done { text-align: center; padding: 28px 20px; }
    .fc-done-emoji { font-size: 42px; margin-bottom: 8px; }
    .fc-done-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; margin: 20px 0; }
    .fc-done-stats strong { display: block; font-size: 22px; }
    .fc-done-stats span { font-size: 13px; color: var(--muted); }
    .fc-done-actions { display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }

    /* Métricas Anki */
    .fc-stacked-bar {
        display: flex;
        height: 14px;
        border-radius: 999px;
        overflow: hidden;
        background: var(--line);
        margin: 12px 0;
    }
    .seg-mature { background: #16a34a; }
    .seg-young { background: #4ade80; }
    .seg-learn { background: #f59e0b; }
    .seg-new { background: #3b82f6; }
    .seg-susp { background: #9ca3af; }
    .seg-leech { background: #e5484d; }
    .fc-legend { display: flex; flex-wrap: wrap; gap: 10px 16px; font-size: 13px; }
    .fc-legend .dot { display: inline-block; width: 10px; height: 10px; border-radius: 50%; margin-right: 5px; }
    .fc-chart-box { position: relative; height: 210px; margin-top: 10px; }
    .fc-chart-box.sm { height: 220px; }
    .fc-heatmap { display: grid; grid-template-columns: repeat(18, 1fr); gap: 4px; margin-top: 12px; }
    .fc-heat { aspect-ratio: 1; border-radius: 4px; background: var(--fc-heat-0); }
    .fc-heat.h1 { background: var(--fc-heat-1); }
    .fc-heat.h2 { background: var(--fc-heat-2); }
    .fc-heat.h3 { background: var(--fc-heat-3); }
    .fc-heat.h4 { background: var(--fc-heat-4); }
    .fc-heat.h5 { background: var(--fc-heat-5); }

    .fc-mat-rank { display: flex; flex-direction: column; gap: 12px; margin-top: 12px; }
    .fc-rank-head { display: flex; justify-content: space-between; font-size: 14px; }
    .fc-leeches { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
    .fc-leech-item { padding: 10px 12px; border-radius: 10px; background: var(--bg); border: 1px solid var(--line); font-size: 14px; }
    .fc-form { display: flex; flex-direction: column; gap: 12px; margin-top: 12px; }
    .fc-form label { display: flex; flex-direction: column; gap: 5px; font-size: 14px; font-weight: 600; }
    .fc-form input, .fc-form select, .fc-form textarea {
        padding: 10px 12px;
        border-radius: 10px;
        border: 1px solid var(--line);
        background: var(--bg);
        color: var(--ink);
        font: inherit;
        font-weight: 400;
    }
    .center { text-align: center; }

    @media (max-width: 580px) {
        .fc-kbd { display: none; }
        .fc-kpis { grid-template-columns: repeat(2, 1fr); }
        .fc-quick-btns { grid-template-columns: repeat(2, 1fr); }
        .fc-rating-grid { grid-template-columns: repeat(2, 1fr); }
    }
@endsection

@section('content')
<div class="top">
    <h1>Flashcards</h1>
</div>

<div id="concursos-flashcards-app"
     data-base-url="{{ url('/concursos/flashcards') }}"
     data-csrf="{{ csrf_token() }}">
    <section class="card center">
        <p class="muted">Carregando flashcards...</p>
    </section>
</div>
@endsection
