@extends('concursos.layout')

@php $ehAudio = $tipo === 'audio'; @endphp
@section('title', $ehAudio ? 'Áudios' : 'Vídeos')

@section('css')
    .wrap { max-width: 960px; padding-bottom: 150px; }
    .acoes-topo { display: flex; gap: 8px; flex-wrap: wrap; }
    .filtros { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
    .filtros select, .filtros input[type=search] { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 10px; padding: 9px 12px; font: inherit; font-size: 14px; }
    .filtros input[type=search] { flex: 1; min-width: 160px; }
    .filtros label.check { display: inline-flex; gap: 6px; align-items: center; font-size: 14px; color: var(--muted); }
    .chip-filtro { display: inline-flex; align-items: center; gap: 6px; background: var(--accent-soft); color: var(--accent); border-radius: 99px; padding: 5px 12px; font-size: 13px; font-weight: 600; text-decoration: none; }
    .vazio { text-align: center; padding: 48px 20px; color: var(--muted); }
    .vazio strong { display: block; color: var(--ink); font-size: 18px; margin-bottom: 6px; }

    .lista { display: flex; flex-direction: column; gap: 10px; }
    .item { display: flex; gap: 14px; align-items: center; background: var(--card); border: 1px solid var(--line); border-radius: 14px; padding: 12px 14px; animation: surgir .25s ease both; }
    .item.tocando { border-color: var(--accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--accent) 18%, transparent); }
    .item.feito .item-titulo { color: var(--muted); }
    .tocar { flex: none; width: 46px; height: 46px; border-radius: 50%; border: 0; background: var(--accent); color: var(--accent-ink); cursor: pointer; display: grid; place-items: center; transition: transform .12s var(--mola); }
    .tocar:active { transform: scale(.92); }
    .tocar svg { width: 20px; height: 20px; }
    .item-corpo { flex: 1; min-width: 0; }
    .item-titulo { font-weight: 600; margin: 0; overflow-wrap: anywhere; }
    .item-meta { font-size: 13px; color: var(--muted); display: flex; gap: 4px 10px; flex-wrap: wrap; margin-top: 2px; }
    .vinculos { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 6px; }
    .vinc { display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; border-radius: 99px; padding: 3px 10px; text-decoration: none; background: color-mix(in srgb, var(--cor, var(--accent)) 14%, var(--card)); color: color-mix(in srgb, var(--cor, var(--accent)) 80%, var(--ink)); max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .vinc::before { content: ''; width: 7px; height: 7px; border-radius: 50%; background: var(--cor, var(--accent)); flex: none; }
    .vinc.neutro { --cor: var(--muted); }
    .prog { height: 4px; background: var(--line); border-radius: 99px; overflow: hidden; margin-top: 8px; }
    .prog span { display: block; height: 100%; background: var(--accent); }
    .item-acoes { display: flex; gap: 4px; flex: none; }
    .icone { border: 0; background: transparent; color: var(--muted); cursor: pointer; border-radius: 8px; padding: 6px 8px; font: inherit; font-size: 13px; font-weight: 600; }
    .icone:hover { background: var(--bg); color: var(--ink); }
    .icone.perigo:hover { color: var(--no); }

    /* vídeos: grade de cartões e palco do player */
    .grade { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
    .cartao { background: var(--card); border: 1px solid var(--line); border-radius: 14px; overflow: hidden; display: flex; flex-direction: column; animation: surgir .25s ease both; }
    .cartao.tocando { border-color: var(--accent); }
    .miniatura { position: relative; aspect-ratio: 16/9; background: #0d1117 center/cover no-repeat; border: 0; padding: 0; cursor: pointer; display: grid; place-items: center; color: #fff; }
    .miniatura span { width: 54px; height: 54px; border-radius: 50%; background: rgba(0,0,0,.55); display: grid; place-items: center; }
    .miniatura svg { width: 22px; height: 22px; }
    .miniatura small { position: absolute; right: 8px; bottom: 6px; background: rgba(0,0,0,.65); padding: 1px 6px; border-radius: 6px; font-size: 12px; }
    .cartao .item-corpo { padding: 10px 12px 12px; }
    .cartao .item-acoes { padding: 0 8px 8px; justify-content: flex-end; }
    .palco { background: #000; border-radius: 14px; overflow: hidden; margin-bottom: 16px; position: relative; }
    .palco video, .palco iframe { display: block; width: 100%; aspect-ratio: 16/9; border: 0; background: #000; }
    .palco-info { background: var(--card); border: 1px solid var(--line); border-top: 0; border-radius: 0 0 14px 14px; padding: 10px 14px; margin: -16px 0 16px; }
    .palco-info p { margin: 4px 0 0; white-space: pre-wrap; font-size: 14px; color: var(--muted); }

    /* player de áudio fixo embaixo */
    .tocador { position: fixed; left: 0; right: 0; bottom: 0; z-index: 20; background: color-mix(in srgb, var(--card) 92%, transparent); backdrop-filter: blur(12px); border-top: 1px solid var(--line); padding: 10px 16px calc(10px + env(safe-area-inset-bottom)); }
    .tocador[hidden] { display: none; }
    .tocador-in { max-width: 960px; margin: 0 auto; display: grid; grid-template-columns: 1fr auto; gap: 6px 14px; align-items: center; }
    .tocador-titulo { font-weight: 600; font-size: 14px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .tocador-tempo { display: flex; align-items: center; gap: 8px; grid-column: 1 / -1; font-size: 12px; color: var(--muted); font-variant-numeric: tabular-nums; }
    .tocador-tempo input { flex: 1; accent-color: var(--accent); }
    .controles { display: flex; gap: 4px; align-items: center; }
    .ctl { border: 0; background: transparent; color: var(--ink); width: 40px; height: 40px; border-radius: 50%; cursor: pointer; display: grid; place-items: center; font: 700 12px/1 Inter, system-ui, sans-serif; }
    .ctl:hover { background: var(--bg); }
    .ctl[hidden] { display: none; }
    .ctl svg { width: 20px; height: 20px; }
    .ctl.grande { background: var(--accent); color: var(--accent-ink); width: 46px; height: 46px; }
    .ctl.vel { width: auto; padding: 0 10px; border-radius: 99px; border: 1px solid var(--line); height: 32px; }
    .ctl[aria-pressed=true] { color: var(--accent); }

    /* modo carro: tudo grande, um toque por ação */
    .carro { position: fixed; inset: 0; z-index: 50; background: #0b0e14; color: #fff; display: flex; flex-direction: column; padding: max(20px, env(safe-area-inset-top)) 20px max(20px, env(safe-area-inset-bottom)); }
    .carro[hidden] { display: none; }
    .carro-topo { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .carro-topo button { background: #1f2533; color: #fff; border: 0; border-radius: 99px; padding: 12px 20px; font: 700 16px/1 Inter, system-ui, sans-serif; cursor: pointer; }
    .carro-titulo { flex: 1; display: flex; flex-direction: column; justify-content: center; text-align: center; gap: 10px; }
    .carro-titulo strong { font-size: clamp(24px, 6vw, 44px); line-height: 1.15; }
    .carro-titulo span { color: #98a2b3; font-size: 18px; }
    .carro-barra { height: 10px; background: #1f2533; border-radius: 99px; overflow: hidden; margin: 0 0 8px; }
    .carro-barra span { display: block; height: 100%; background: #6f9bff; }
    .carro-tempo { display: flex; justify-content: space-between; color: #98a2b3; font-variant-numeric: tabular-nums; margin-bottom: 20px; }
    .carro-ctl { display: grid; grid-template-columns: 1fr 1fr 1.4fr 1fr 1fr; gap: 12px; align-items: center; }
    .carro-ctl button { aspect-ratio: 1; border-radius: 24px; border: 0; background: #1f2533; color: #fff; cursor: pointer; display: grid; place-items: center; font: 700 18px/1 Inter, system-ui, sans-serif; }
    .carro-ctl button svg { width: 40%; height: 40%; }
    .carro-ctl .play { background: #6f9bff; color: #0b0e14; border-radius: 50%; }

    /* diálogo de nova mídia / edição */
    dialog.form { border: 0; border-radius: 16px; padding: 0; width: min(560px, calc(100vw - 24px)); background: var(--card); color: var(--ink); box-shadow: 0 20px 60px rgba(0,0,0,.3); }
    dialog.form [hidden] { display: none !important; }
    dialog.form::backdrop { background: rgba(10,14,22,.55); }
    dialog.form form { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
    dialog.form h2 { margin: 0; font-size: 18px; }
    .campo { display: flex; flex-direction: column; gap: 4px; font-size: 14px; font-weight: 600; }
    .campo input, .campo select, .campo textarea { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 10px; padding: 9px 12px; font: inherit; font-weight: 400; }
    .campo small { font-weight: 400; color: var(--muted); }
    .linha2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
    .gravador { display: flex; flex-direction: column; align-items: center; gap: 12px; padding: 16px; background: var(--bg); border-radius: 12px; }
    .rec-tempo { font: 700 34px/1 Inter, system-ui, sans-serif; font-variant-numeric: tabular-nums; }
    .rec-botoes { display: flex; gap: 10px; }
    .rec { width: 64px; height: 64px; border-radius: 50%; border: 0; cursor: pointer; display: grid; place-items: center; background: var(--no); color: #fff; }
    .rec.parar { background: var(--ink); color: var(--card); }
    .rec svg { width: 26px; height: 26px; }
    .rec-luz { width: 10px; height: 10px; border-radius: 50%; background: var(--no); display: inline-block; margin-right: 6px; animation: piscar 1s infinite; }
    @keyframes piscar { 50% { opacity: .2; } }
    .onda { width: 100%; height: 48px; }
    .envio { height: 6px; background: var(--line); border-radius: 99px; overflow: hidden; }
    .envio span { display: block; height: 100%; width: 0; background: var(--accent); transition: width .2s; }
    .rodape-form { display: flex; gap: 8px; justify-content: flex-end; align-items: center; }
    .rodape-form .erro { color: var(--no); font-size: 13px; margin-right: auto; }
    .onde { display: flex; flex-direction: column; gap: 6px; font-size: 14px; }
    .onde label { display: flex; align-items: center; gap: 8px; }
    .onde input[type=text] { width: 80px; border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 8px; padding: 5px 8px; font: inherit; font-variant-numeric: tabular-nums; }
    .verif { padding: 20px; display: flex; flex-direction: column; gap: 12px; }
    .verif h2 { margin: 0; font-size: 18px; }
    .v-botoes { display: flex; gap: 8px; flex-wrap: wrap; }
    .v-resultado { font-size: 15px; line-height: 1.55; max-height: 60vh; overflow: auto; }
    .v-resultado:empty { display: none; }
    .v-resultado p { margin: 0 0 10px; }
    .v-resultado ul, .v-resultado ol { margin: 0 0 10px; padding-left: 20px; }
    .v-aviso { font-size: 13px; color: var(--muted); }
    .tempo { border: 0; background: var(--accent-soft); color: var(--accent); border-radius: 6px; padding: 1px 6px; font: inherit; font-weight: 700; font-size: 13px; cursor: pointer; font-variant-numeric: tabular-nums; }
    .carregando::after { content: ''; display: inline-block; width: 12px; height: 12px; margin-left: 8px; border: 2px solid currentColor; border-right-color: transparent; border-radius: 50%; animation: girar .7s linear infinite; vertical-align: -2px; }
    @keyframes girar { to { transform: rotate(360deg); } }
    @media (max-width: 560px) {
        .linha2 { grid-template-columns: 1fr; }
        .item { flex-wrap: wrap; }
        .item-acoes { width: 100%; justify-content: flex-end; margin-top: -6px; }
        .tocador-in { grid-template-columns: 1fr; }
        .controles { justify-content: space-between; }
    }
@endsection

@section('content')
<div class="top">
    <h1>{{ $ehAudio ? 'Áudios' : 'Vídeos' }} <span class="muted small">· {{ $midias->count() }}</span></h1>
    <div class="acoes-topo">
        @if ($ehAudio)
            <button type="button" class="btn" data-carro-abrir @disabled($midias->isEmpty()) title="Controles grandes para usar dirigindo">🚗 Modo carro</button>
            <button type="button" class="btn main" data-novo="gravacao">● Gravar</button>
        @endif
        <button type="button" class="btn @unless($ehAudio) main @endunless" data-novo="arquivo">Enviar arquivo</button>
        <button type="button" class="btn" data-novo="link">Adicionar link</button>
    </div>
</div>

<form class="filtros" method="get" role="search">
    <select name="material" aria-label="Matéria" onchange="this.form.capitulo && (this.form.capitulo.value=''); this.form.submit()">
        <option value="">Todas as matérias</option>
        @foreach ($materiais as $m)
            <option value="{{ $m['id'] }}" @selected(($filtros['material'] ?? null) == $m['id'])>{{ $m['titulo'] }}</option>
        @endforeach
    </select>
    @if ($capituloFiltro)
        <input type="hidden" name="capitulo" value="{{ $capituloFiltro->id }}">
        <a class="chip-filtro" href="{{ request()->fullUrlWithQuery(['capitulo' => null]) }}" title="Tirar filtro">{{ $capituloFiltro->titulo }} ✕</a>
    @endif
    @if ($filtros['questao'] ?? null)
        <input type="hidden" name="questao" value="{{ $filtros['questao'] }}">
        <a class="chip-filtro" href="{{ request()->fullUrlWithQuery(['questao' => null]) }}" title="Tirar filtro">Só da questão ✕</a>
    @endif
    <input type="search" name="q" value="{{ $filtros['q'] ?? '' }}" placeholder="Buscar pelo título ou descrição">
    <label class="check"><input type="checkbox" name="pendentes" value="1" @checked($filtros['pendentes'] ?? false) onchange="this.form.submit()"> {{ $ehAudio ? 'Não ouvidos' : 'Não vistos' }}</label>
</form>

@unless ($ehAudio)
    <div data-palco-wrap hidden>
        <div class="palco" data-palco></div>
        <div class="palco-info"><strong data-palco-titulo></strong><p data-palco-desc></p></div>
    </div>
@endunless

@if ($midias->isEmpty())
    <div class="card vazio">
        @if (array_filter($filtros))
            <strong>Nada com esses filtros.</strong>
            <a href="{{ route($ehAudio ? 'concursos.midias.audios' : 'concursos.midias.videos') }}">Ver tudo</a>
        @elseif ($ehAudio)
            <strong>Sua biblioteca de áudios está vazia.</strong>
            Grave você mesmo a explicação de um assunto, ou envie um áudio (aula, podcast), e ouça no carro.
        @else
            <strong>Sua biblioteca de vídeos está vazia.</strong>
            Envie um vídeo ou cole o link de uma aula do YouTube, ligando à matéria, ao assunto ou à questão.
        @endif
    </div>
@endif

<div class="{{ $ehAudio ? 'lista' : 'grade' }}" data-lista></div>

@if ($ehAudio)
    <audio data-audio preload="metadata"></audio>
    <div class="tocador" data-tocador hidden>
        <div class="tocador-in">
            <div style="min-width:0">
                <div class="tocador-titulo" data-t-titulo></div>
            </div>
            <div class="controles">
                <button type="button" class="ctl" data-acao="anterior" aria-label="Anterior"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 6h2v12H6zm3.5 6 8.5 6V6z"/></svg></button>
                <button type="button" class="ctl" data-acao="voltar" aria-label="Voltar 15 segundos">−15</button>
                <button type="button" class="ctl grande" data-acao="tocar" aria-label="Tocar ou pausar"><svg viewBox="0 0 24 24" fill="currentColor" data-icone-play><path d="M8 5v14l11-7z"/></svg></button>
                <button type="button" class="ctl" data-acao="avancar" aria-label="Avançar 30 segundos">+30</button>
                <button type="button" class="ctl" data-acao="proximo" aria-label="Próximo"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg></button>
                <button type="button" class="ctl" data-acao="inserir" title="Gravar mais a partir deste ponto" hidden><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 14a3 3 0 0 0 3-3V5a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3zm5-3a5 5 0 0 1-10 0H5a7 7 0 0 0 6 6.92V21h2v-3.08A7 7 0 0 0 19 11h-2z"/></svg></button>
                <button type="button" class="ctl vel" data-acao="velocidade" title="Velocidade">1×</button>
                <button type="button" class="ctl" data-acao="sequencia" aria-pressed="true" title="Tocar o próximo em seguida"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 1l4 4-4 4"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><path d="M7 23l-4-4 4-4"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/></svg></button>
            </div>
            <div class="tocador-tempo">
                <span data-t-atual>0:00</span>
                <input type="range" min="0" max="100" step="1" value="0" data-t-barra aria-label="Posição">
                <span data-t-total>0:00</span>
            </div>
        </div>
    </div>

    <div class="carro" data-carro hidden role="dialog" aria-label="Modo carro">
        <div class="carro-topo">
            <button type="button" data-acao="velocidade" data-carro-vel>1×</button>
            <button type="button" data-carro-fechar>Fechar</button>
        </div>
        <div class="carro-titulo"><strong data-c-titulo>—</strong><span data-c-sub></span></div>
        <div class="carro-barra"><span data-c-barra style="width:0"></span></div>
        <div class="carro-tempo"><span data-c-atual>0:00</span><span data-c-total>0:00</span></div>
        <div class="carro-ctl">
            <button type="button" data-acao="anterior" aria-label="Anterior"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 6h2v12H6zm3.5 6 8.5 6V6z"/></svg></button>
            <button type="button" data-acao="voltar" aria-label="Voltar 15 segundos">−15</button>
            <button type="button" class="play" data-acao="tocar" aria-label="Tocar ou pausar"><svg viewBox="0 0 24 24" fill="currentColor" data-icone-play><path d="M8 5v14l11-7z"/></svg></button>
            <button type="button" data-acao="avancar" aria-label="Avançar 30 segundos">+30</button>
            <button type="button" data-acao="proximo" aria-label="Próximo"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 18l8.5-6L6 6v12zM16 6v12h2V6h-2z"/></svg></button>
        </div>
    </div>
@endif

<dialog class="form" data-dialogo>
    <form method="dialog" data-form novalidate>
        <h2 data-form-titulo></h2>

        <div class="gravador" data-so="gravacao trecho">
            <canvas class="onda" data-onda width="480" height="48"></canvas>
            <div class="rec-tempo" data-rec-tempo>0:00</div>
            <div class="small muted" data-rec-status>Toque para começar a gravar.</div>
            <div class="rec-botoes">
                <button type="button" class="rec" data-rec aria-label="Gravar"><svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="7"/></svg></button>
            </div>
            <audio data-rec-previa controls hidden style="width:100%"></audio>
        </div>

        <div class="onde" data-so="trecho">
            <strong>Onde o trecho novo entra</strong>
            <label><input type="radio" name="onde" value="fim" checked> No fim da gravação <span class="muted" data-dur-total></span></label>
            <label><input type="radio" name="onde" value="ponto"> Inserir em <input type="text" data-posicao placeholder="m:ss" aria-label="Minuto e segundo"> <span class="muted small">(o que vem depois é empurrado para frente)</span></label>
        </div>

        <label class="campo" data-so="arquivo">Arquivo
            <input type="file" data-arquivo accept="{{ $ehAudio ? 'audio/*,video/mp4,video/webm,.m4a,.mp3,.ogg,.opus,.wav,.aac' : 'video/*' }}">
            <small>Arquivos grandes vão em partes; pode demorar um pouco.</small>
        </label>
        <label class="campo" data-so="link">Link
            <input type="url" name="url" placeholder="{{ $ehAudio ? 'https://… (mp3, podcast)' : 'https://www.youtube.com/watch?v=…' }}">
        </label>

        <label class="campo" data-meta>Título
            <input type="text" name="titulo" maxlength="200" required>
        </label>
        <label class="campo" data-meta>Descrição <small>(opcional)</small>
            <textarea name="descricao" rows="2" maxlength="5000"></textarea>
        </label>
        <div class="linha2" data-meta>
            <label class="campo">Matéria
                <select name="material_id" data-sel-material>
                    <option value="">— nenhuma —</option>
                    @foreach ($materiais as $m)
                        <option value="{{ $m['id'] }}">{{ $m['titulo'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="campo">Assunto (capítulo)
                <select name="capitulo_id" data-sel-capitulo disabled><option value="">— nenhum —</option></select>
            </label>
        </div>
        <label class="campo" data-meta>Questão <small>(do caderno de erros da matéria)</small>
            <select name="questao_id" data-sel-questao disabled><option value="">— nenhuma —</option></select>
        </label>

        <div class="envio" data-envio hidden><span></span></div>
        <div class="rodape-form">
            <span class="erro" data-erro role="alert"></span>
            <button type="button" class="btn" data-cancelar>Cancelar</button>
            <button type="submit" class="btn main" data-salvar>Salvar</button>
        </div>
    </form>
</dialog>

<dialog class="form" data-verif>
    <div class="verif">
        <h2>Verificar meu raciocínio</h2>
        <div class="small muted" data-v-titulo></div>
        <div class="v-aviso" data-v-base></div>
        <div class="v-botoes">
            <button type="button" class="btn main" data-v-escopo="trecho"></button>
            <button type="button" class="btn" data-v-escopo="tudo">A gravação inteira</button>
        </div>
        <div class="small muted" data-v-status></div>
        <div class="v-resultado" data-v-resultado></div>
        <div class="rodape-form">
            <span class="erro" data-v-erro role="alert"></span>
            <button type="button" class="btn" data-v-fechar>Fechar</button>
        </div>
    </div>
</dialog>
@endsection

@section('js')
<script>
(function () {
    'use strict';
    var TIPO = @json($tipo);
    var CSRF = @json(csrf_token());
    var URLS = {
        partes: @json(route('concursos.midias.partes', [], false)),
        store: @json(route('concursos.midias.store', [], false)),
        vinculos: @json(route('concursos.midias.vinculos', [], false)),
        base: @json(url('/concursos/midias')),
    };
    var itens = @json($itens);
    var padrao = { material_id: @json($filtros['material'] ?? null), capitulo_id: @json($filtros['capitulo'] ?? null), questao_id: @json($filtros['questao'] ?? null) };
    var PARTE = 8 * 1024 * 1024;
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };

    function req(url, metodo, corpo) {
        var opts = { method: metodo, headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }, credentials: 'same-origin' };
        if (corpo instanceof FormData) { opts.body = corpo; }
        else if (corpo) { opts.body = JSON.stringify(corpo); opts.headers['Content-Type'] = 'application/json'; }
        return fetch(url, opts).then(function (r) {
            return r.json().catch(function () { return {}; }).then(function (j) {
                if (!r.ok) {
                    var msg = j.message || ('Erro ' + r.status);
                    if (j.errors) { msg = Object.values(j.errors)[0][0]; }
                    throw new Error(msg);
                }
                return j;
            });
        });
    }
    function tempo(s) {
        s = Math.max(0, Math.floor(s || 0));
        var h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), ss = s % 60;
        return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(ss).padStart(2, '0');
    }
    function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
    function uuid() {
        if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
        return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function (c) { var r = Math.random() * 16 | 0; return (c === 'x' ? r : (r & 3 | 8)).toString(16); });
    }
    var ICONE_PLAY = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>';
    var ICONE_PAUSA = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>';

    // ---------- lista ----------
    var lista = $('[data-lista]');
    function vinculosHtml(it) {
        var h = '';
        if (it.material) { h += '<a class="vinc" style="--cor:' + esc(it.material.cor) + '" href="' + esc(it.material.url) + '">' + esc(it.material.titulo) + '</a>'; }
        if (it.capitulo) { h += '<a class="vinc" style="--cor:' + esc(it.material ? it.material.cor : '') + '" href="' + esc(it.capitulo.url) + '" title="Abrir o capítulo no resumo">' + esc(it.capitulo.titulo) + '</a>'; }
        if (it.questao) { h += '<a class="vinc neutro" href="' + esc(it.questao.url) + '" title="Refazer a questão">' + esc(it.questao.rotulo) + '</a>'; }
        return h ? '<div class="vinculos">' + h + '</div>' : '';
    }
    function metaHtml(it) {
        var partes = [];
        partes.push(it.origem === 'gravacao' ? '🎙 Minha gravação' : it.origem === 'link' ? '🔗 Link' : '📁 Arquivo');
        if (it.duracao) { partes.push(tempo(it.duracao)); }
        if (it.vezes) { partes.push((TIPO === 'audio' ? 'ouvido ' : 'visto ') + it.vezes + '×'); }
        if (it.verificacao) { partes.push('🧠 raciocínio verificado'); }
        if (it.concluida) { partes.push('✓ concluído'); }
        else if (it.posicao > 5) { partes.push('parou em ' + tempo(it.posicao)); }
        partes.push(it.criada);
        return '<div class="item-meta">' + partes.map(function (p) { return '<span>' + esc(p) + '</span>'; }).join('') + '</div>';
    }
    function progHtml(it) {
        if (!it.duracao || !it.posicao || it.concluida) { return ''; }
        return '<div class="prog"><span style="width:' + Math.min(100, it.posicao / it.duracao * 100).toFixed(1) + '%"></span></div>';
    }
    function acoesHtml(it) {
        return '<div class="item-acoes">' +
            (it.concluida ? '' : '<button type="button" class="icone" data-concluir="' + it.id + '" title="Marcar como ' + (TIPO === 'audio' ? 'ouvido' : 'visto') + '">✓</button>') +
            (it.editavel ? '<button type="button" class="icone" data-mais="' + it.id + '" title="Gravar mais no fim ou num ponto do áudio">+ Gravar</button>' +
                '<button type="button" class="icone" data-verificar="' + it.id + '" title="O Gemini ouve e diz se o raciocínio está certo">Verificar</button>' : '') +
            '<button type="button" class="icone" data-editar="' + it.id + '">Editar</button>' +
            '<button type="button" class="icone perigo" data-apagar="' + it.id + '">Excluir</button></div>';
    }
    function render() {
        lista.innerHTML = itens.map(function (it) {
            if (TIPO === 'audio') {
                return '<div class="item' + (it.concluida ? ' feito' : '') + '" data-id="' + it.id + '">' +
                    '<button type="button" class="tocar" data-tocar="' + it.id + '" aria-label="Tocar ' + esc(it.titulo) + '">' + ICONE_PLAY + '</button>' +
                    '<div class="item-corpo"><p class="item-titulo">' + esc(it.titulo) + '</p>' + metaHtml(it) + vinculosHtml(it) + progHtml(it) + '</div>' +
                    acoesHtml(it) + '</div>';
            }
            var capa = it.youtube ? ' style="background-image:url(https://i.ytimg.com/vi/' + esc(it.youtube) + '/hqdefault.jpg)"' : '';
            return '<div class="cartao' + (it.concluida ? ' feito' : '') + '" data-id="' + it.id + '">' +
                '<button type="button" class="miniatura" data-tocar="' + it.id + '"' + capa + ' aria-label="Assistir ' + esc(it.titulo) + '"><span>' + ICONE_PLAY + '</span>' +
                (it.duracao ? '<small>' + tempo(it.duracao) + '</small>' : '') + '</button>' +
                '<div class="item-corpo"><p class="item-titulo">' + esc(it.titulo) + '</p>' + metaHtml(it) + vinculosHtml(it) + progHtml(it) + '</div>' +
                acoesHtml(it) + '</div>';
        }).join('');
        marcarTocando();
    }
    function achar(id) { return itens.find(function (i) { return i.id === +id; }); }

    lista.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b) { return; }
        if (b.dataset.tocar) { tocar(achar(b.dataset.tocar), true); }
        else if (b.dataset.editar) { abrirForm('editar', achar(b.dataset.editar)); }
        else if (b.dataset.mais) { abrirForm('trecho', achar(b.dataset.mais)); }
        else if (b.dataset.verificar) { abrirVerif(achar(b.dataset.verificar)); }
        else if (b.dataset.concluir) {
            var it = achar(b.dataset.concluir);
            it.concluida = true; it.posicao = 0; render();
            req(URLS.base + '/' + it.id + '/progresso', 'POST', { posicao: 0, concluida: true });
        }
        else if (b.dataset.apagar) {
            var alvo = achar(b.dataset.apagar);
            if (!confirm('Excluir "' + alvo.titulo + '"? O arquivo é apagado de vez.')) { return; }
            req(URLS.base + '/' + alvo.id, 'DELETE').then(function () {
                if (atual && atual.id === alvo.id) { parar(); }
                itens = itens.filter(function (i) { return i !== alvo; }); render();
            }).catch(function (err) { alert(err.message); });
        }
    });

    // ---------- reprodução (comum) ----------
    var atual = null, ultimoEnvio = 0, contou = {};
    function salvarProgresso(el, extra) {
        if (!atual || !el) { return; }
        var dur = isFinite(el.duration) ? Math.round(el.duration) : null;
        var corpo = Object.assign({ posicao: Math.round(el.currentTime || 0), duracao: dur || undefined }, extra || {});
        atual.posicao = corpo.posicao;
        if (dur && !atual.duracao) { atual.duracao = dur; }
        fetch(URLS.base + '/' + atual.id + '/progresso', { method: 'POST', keepalive: true, credentials: 'same-origin',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify(corpo) }).catch(function () {});
    }
    function marcarTocando() {
        $$('[data-id]', lista).forEach(function (n) { n.classList.toggle('tocando', !!atual && +n.dataset.id === atual.id); });
        if (TIPO === 'audio') {
            var tocandoAgora = atual && !audio.paused;
            $$('[data-tocar]', lista).forEach(function (b) { b.innerHTML = tocandoAgora && +b.dataset.tocar === atual.id ? ICONE_PAUSA : ICONE_PLAY; });
        }
    }
    function iniciou(it) {
        if (contou[it.id]) { return; }
        contou[it.id] = true; it.vezes++;
        req(URLS.base + '/' + it.id + '/progresso', 'POST', { posicao: it.posicao || 0, iniciou: true }).catch(function () {});
    }

    // ---------- áudio ----------
    var audio = $('[data-audio]');
    var velocidades = [1, 1.25, 1.5, 1.75, 2, 0.75];
    var vel = 1, sequencia = true;
    try { vel = parseFloat(localStorage.getItem('concursos.midias.vel')) || 1; sequencia = localStorage.getItem('concursos.midias.seq') !== '0'; } catch (e) {}

    function tocar(it, alternar) {
        if (!it) { return; }
        if (TIPO === 'video') { return assistir(it); }
        if (it.youtube) { window.open(it.url, '_blank', 'noopener'); return; }
        if (atual && atual.id === it.id && alternar) { audio.paused ? audio.play() : audio.pause(); return; }
        if (atual) { salvarProgresso(audio); }
        atual = it;
        audio.src = it.src;
        audio.playbackRate = vel;
        var inicio = it.concluida ? 0 : (it.posicao || 0);
        var aplicarInicio = function () { if (inicio > 0 && (!isFinite(audio.duration) || inicio < audio.duration - 3)) { audio.currentTime = inicio; } };
        audio.addEventListener('loadedmetadata', aplicarInicio, { once: true });
        audio.play().catch(function () {});
        $('[data-tocador]').hidden = false;
        $('[data-t-titulo]').textContent = it.titulo;
        $('[data-c-titulo]').textContent = it.titulo;
        $('[data-c-sub]').textContent = [it.material && it.material.titulo, it.capitulo && it.capitulo.titulo].filter(Boolean).join(' · ');
        $('[data-carro-abrir]') && ($('[data-carro-abrir]').disabled = false);
        $('[data-acao=inserir]').hidden = !it.editavel;
        sessaoMidia(it);
        marcarTocando();
    }
    function parar() { if (audio) { audio.pause(); audio.removeAttribute('src'); audio.load(); } atual = null; if ($('[data-tocador]')) { $('[data-tocador]').hidden = true; } }
    function vizinho(passo) {
        if (!atual) { return itens[0]; }
        var i = itens.findIndex(function (x) { return x.id === atual.id; });
        for (var j = i + passo; j >= 0 && j < itens.length; j += passo) { if (!itens[j].youtube) { return itens[j]; } }
        return null;
    }
    function acao(nome) {
        if (nome === 'tocar') { atual ? (audio.paused ? audio.play() : audio.pause()) : tocar(itens.find(function (i) { return !i.concluida && !i.youtube; }) || itens[0]); }
        else if (nome === 'voltar') { audio.currentTime = Math.max(0, audio.currentTime - 15); }
        else if (nome === 'avancar') { audio.currentTime = Math.min(isFinite(audio.duration) ? audio.duration : 1e9, audio.currentTime + 30); }
        else if (nome === 'proximo') { var p = vizinho(1); if (p) { tocar(p); } }
        else if (nome === 'anterior') { if (audio.currentTime > 5) { audio.currentTime = 0; } else { var a = vizinho(-1); if (a) { tocar(a); } } }
        else if (nome === 'inserir') { if (atual && atual.editavel) { abrirForm('trecho', atual, audio.currentTime); } }
        else if (nome === 'velocidade') {
            vel = velocidades[(velocidades.indexOf(vel) + 1) % velocidades.length] || 1;
            audio.playbackRate = vel;
            try { localStorage.setItem('concursos.midias.vel', vel); } catch (e) {}
            pintarVel();
        }
        else if (nome === 'sequencia') {
            sequencia = !sequencia;
            try { localStorage.setItem('concursos.midias.seq', sequencia ? '1' : '0'); } catch (e) {}
            $('[data-acao=sequencia]').setAttribute('aria-pressed', String(sequencia));
        }
    }
    function pintarVel() { $$('[data-acao=velocidade]').forEach(function (b) { b.textContent = String(vel).replace('.', ',') + '×'; }); }
    function duracaoAtual() { return isFinite(audio.duration) && audio.duration > 0 ? audio.duration : (atual && atual.duracao) || 0; }
    function sessaoMidia(it) {
        if (!('mediaSession' in navigator)) { return; }
        navigator.mediaSession.metadata = new MediaMetadata({
            title: it.titulo,
            artist: [it.material && it.material.titulo, it.capitulo && it.capitulo.titulo].filter(Boolean).join(' · ') || 'Estudos',
            album: it.origem === 'gravacao' ? 'Minhas gravações' : 'Biblioteca de áudios',
        });
    }

    if (TIPO === 'audio') {
        pintarVel();
        $('[data-acao=sequencia]').setAttribute('aria-pressed', String(sequencia));
        $$('[data-acao]').forEach(function (b) { b.addEventListener('click', function () { acao(b.dataset.acao); }); });
        var barra = $('[data-t-barra]'), arrastando = false;
        barra.addEventListener('input', function () { arrastando = true; $('[data-t-atual]').textContent = tempo(barra.value / 1000 * duracaoAtual()); });
        barra.addEventListener('change', function () { audio.currentTime = barra.value / 1000 * duracaoAtual(); arrastando = false; });
        barra.max = 1000;
        audio.addEventListener('timeupdate', function () {
            var d = duracaoAtual(), t = audio.currentTime;
            if (!arrastando) { barra.value = d ? Math.round(t / d * 1000) : 0; $('[data-t-atual]').textContent = tempo(t); }
            $('[data-t-total]').textContent = tempo(d);
            $('[data-c-atual]').textContent = tempo(t);
            $('[data-c-total]').textContent = '−' + tempo(Math.max(0, d - t));
            $('[data-c-barra]').style.width = d ? (t / d * 100).toFixed(2) + '%' : '0';
            if (Date.now() - ultimoEnvio > 10000) { ultimoEnvio = Date.now(); salvarProgresso(audio); }
            if ('mediaSession' in navigator && navigator.mediaSession.setPositionState && d) {
                try { navigator.mediaSession.setPositionState({ duration: d, playbackRate: audio.playbackRate, position: Math.min(t, d) }); } catch (e) {}
            }
        });
        audio.addEventListener('play', function () {
            iniciou(atual);
            $$('[data-icone-play]').forEach(function (s) { s.innerHTML = '<path d="M6 5h4v14H6zm8 0h4v14h-4z"/>'; });
            marcarTocando();
        });
        audio.addEventListener('pause', function () {
            $$('[data-icone-play]').forEach(function (s) { s.innerHTML = '<path d="M8 5v14l11-7z"/>'; });
            salvarProgresso(audio); marcarTocando();
        });
        audio.addEventListener('ended', function () {
            atual.concluida = true;
            salvarProgresso(audio, { posicao: 0, concluida: true });
            atual.posicao = 0;
            var prox = sequencia ? vizinho(1) : null;
            render();
            if (prox) { tocar(prox); } else { marcarTocando(); }
        });
        audio.addEventListener('error', function () { if (atual) { alert('Não deu para tocar "' + atual.titulo + '".'); } });
        // Controles do volante / fone bluetooth / tela bloqueada.
        if ('mediaSession' in navigator) {
            var ms = navigator.mediaSession, set = function (a, f) { try { ms.setActionHandler(a, f); } catch (e) {} };
            set('play', function () { acao('tocar'); });
            set('pause', function () { audio.pause(); });
            set('previoustrack', function () { acao('anterior'); });
            set('nexttrack', function () { acao('proximo'); });
            set('seekbackward', function () { acao('voltar'); });
            set('seekforward', function () { acao('avancar'); });
            set('seekto', function (d) { if (d.seekTime != null) { audio.currentTime = d.seekTime; } });
        }
        // Modo carro: tela cheia de botões grandes e tela sempre acesa.
        var trava = null, carro = $('[data-carro]');
        $('[data-carro-abrir]').addEventListener('click', function () {
            carro.hidden = false;
            if (!atual) { acao('tocar'); }
            if (navigator.wakeLock) { navigator.wakeLock.request('screen').then(function (t) { trava = t; }).catch(function () {}); }
        });
        $('[data-carro-fechar]').addEventListener('click', function () { carro.hidden = true; if (trava) { trava.release(); trava = null; } });
        window.addEventListener('pagehide', function () { if (atual && !audio.paused) { salvarProgresso(audio); } });
    }

    // ---------- vídeo ----------
    var palcoWrap = $('[data-palco-wrap]'), video = null;
    function assistir(it) {
        if (atual && video) { salvarProgresso(video); }
        atual = it;
        var palco = $('[data-palco]');
        palco.innerHTML = '';
        video = null;
        if (it.youtube) {
            var f = document.createElement('iframe');
            f.src = 'https://www.youtube-nocookie.com/embed/' + encodeURIComponent(it.youtube) + '?autoplay=1&rel=0&start=' + (it.concluida ? 0 : (it.posicao || 0));
            f.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
            f.allowFullscreen = true;
            palco.appendChild(f);
            iniciou(it);
        } else {
            video = document.createElement('video');
            video.controls = true; video.playsInline = true; video.preload = 'metadata';
            video.src = it.src;
            var inicio = it.concluida ? 0 : (it.posicao || 0);
            video.addEventListener('loadedmetadata', function () { if (inicio > 0 && inicio < video.duration - 3) { video.currentTime = inicio; } }, { once: true });
            video.addEventListener('play', function () { iniciou(it); });
            video.addEventListener('pause', function () { salvarProgresso(video); });
            video.addEventListener('timeupdate', function () { if (Date.now() - ultimoEnvio > 10000) { ultimoEnvio = Date.now(); salvarProgresso(video); } });
            video.addEventListener('ended', function () { it.concluida = true; salvarProgresso(video, { posicao: 0, concluida: true }); it.posicao = 0; render(); });
            palco.appendChild(video);
            video.play().catch(function () {});
        }
        $('[data-palco-titulo]').textContent = it.titulo;
        $('[data-palco-desc]').textContent = it.descricao || '';
        palcoWrap.hidden = false;
        palcoWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
        marcarTocando();
    }
    if (TIPO === 'video') { window.addEventListener('pagehide', function () { if (video && !video.paused) { salvarProgresso(video); } }); }

    // ---------- formulário: gravar, enviar, link, editar ----------
    var dlg = $('[data-dialogo]'), form = $('[data-form]'), modo = null, editando = null, ocupado = false;
    var selMat = $('[data-sel-material]'), selCap = $('[data-sel-capitulo]'), selQ = $('[data-sel-questao]');
    var cacheVinc = {}, vincAtual = null;

    function carregarVinculos(materialId, capId, qId) {
        selCap.innerHTML = '<option value="">— nenhum —</option>';
        selQ.innerHTML = '<option value="">— nenhuma —</option>';
        selCap.disabled = selQ.disabled = true;
        vincAtual = null;
        if (!materialId) { return Promise.resolve(); }
        var p = cacheVinc[materialId] || (cacheVinc[materialId] = req(URLS.vinculos + '?material=' + materialId, 'GET'));
        return p.then(function (v) {
            vincAtual = v;
            v.capitulos.forEach(function (c) { selCap.add(new Option((c.sub ? '— ' : '') + c.titulo, c.id)); });
            selCap.disabled = !v.capitulos.length;
            selCap.value = capId || '';
            preencherQuestoes(qId);
        }).catch(function () { delete cacheVinc[materialId]; });
    }
    function preencherQuestoes(qId) {
        selQ.innerHTML = '<option value="">— nenhuma —</option>';
        if (!vincAtual) { return; }
        var cap = +selCap.value || null;
        var qs = vincAtual.questoes.filter(function (q) { return !cap || q.capitulo_id === cap || q.id === +qId; });
        qs.slice(0, 800).forEach(function (q) { selQ.add(new Option(q.rotulo, q.id)); });
        selQ.disabled = !qs.length;
        selQ.value = qId || '';
    }
    selMat.addEventListener('change', function () { carregarVinculos(selMat.value); });
    selCap.addEventListener('change', function () { preencherQuestoes(selQ.value); });

    function mostrar(m) {
        $$('[data-so]', form).forEach(function (n) { n.hidden = n.dataset.so.split(' ').indexOf(m) < 0; });
        $$('[data-meta]', form).forEach(function (n) { n.hidden = m === 'trecho'; });
    }
    function abrirForm(m, it, posicao) {
        modo = m; editando = it || null;
        if (m === 'trecho' && atual && !audio.paused) { audio.pause(); } // o microfone pegaria o som
        form.reset();
        $('[data-erro]').textContent = '';
        $('[data-envio]').hidden = true;
        $('[data-salvar]').disabled = false;
        $('[data-form-titulo]').textContent = { gravacao: 'Nova gravação', trecho: 'Gravar mais · ' + (it ? it.titulo : ''), arquivo: TIPO === 'audio' ? 'Enviar áudio' : 'Enviar vídeo', link: 'Adicionar link', editar: 'Editar' }[m];
        mostrar(m === 'editar' ? null : m);
        resetGravador();
        var v = it ? { material_id: it.material_id, capitulo_id: it.capitulo_id, questao_id: it.questao_id } : padrao;
        if (it) { form.titulo.value = it.titulo; form.descricao.value = it.descricao || ''; }
        else if (m === 'gravacao') { form.titulo.value = 'Gravação de ' + new Date().toLocaleDateString('pt-BR') + ' ' + new Date().toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' }); }
        selMat.value = v.material_id || '';
        carregarVinculos(v.material_id, v.capitulo_id, v.questao_id);
        dlg.showModal();
        if (m === 'link') { form.url.focus(); }
        if (m === 'trecho') {
            var p = posicao != null ? posicao : (atual && atual.id === it.id ? audio.currentTime : (it.posicao || 0));
            $('[data-posicao]').value = tempo(p);
            form.onde.value = posicao != null ? 'ponto' : 'fim';
            $('[data-dur-total]').textContent = it.duracao ? '(' + tempo(it.duracao) + ')' : '';
            $('[data-rec-status]').textContent = 'Toque para gravar o trecho novo.';
        }
    }
    $('[data-posicao]').addEventListener('focus', function () { form.onde.value = 'ponto'; });
    function lerTempo(t) {
        var p = String(t || '').trim().split(':').map(function (x) { return parseInt(x, 10); });
        if (!p.length || p.some(isNaN)) { return null; }
        return p.reduce(function (acc, x) { return acc * 60 + x; }, 0);
    }
    $$('[data-novo]').forEach(function (b) { b.addEventListener('click', function () { abrirForm(b.dataset.novo); }); });
    $('[data-cancelar]').addEventListener('click', function () { fechar(); });
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); fechar(); });
    function fechar() {
        if (ocupado) { return; }
        if (gravando() && !confirm('Descartar a gravação?')) { return; }
        if (blob && (modo === 'gravacao' || modo === 'trecho') && !confirm('A gravação ainda não foi salva. Descartar?')) { return; }
        resetGravador(); dlg.close();
    }

    // arquivo escolhido: título e duração automáticos
    var arquivoDur = null;
    $('[data-arquivo]').addEventListener('change', function () {
        var f = this.files[0]; arquivoDur = null;
        if (!f) { return; }
        if (!form.titulo.value) { form.titulo.value = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' '); }
        var el = document.createElement(f.type.indexOf('video') === 0 ? 'video' : 'audio'), u = URL.createObjectURL(f);
        el.preload = 'metadata';
        el.onloadedmetadata = function () { if (isFinite(el.duration)) { arquivoDur = Math.round(el.duration); } URL.revokeObjectURL(u); };
        el.onerror = function () { URL.revokeObjectURL(u); };
        el.src = u;
    });

    // gravador
    var rec = null, stream = null, pedacos = [], blob = null, recMime = '', segundos = 0, relogio = null, ctxAudio = null, analisador = null, quadro = null, travaRec = null;
    var querPrevia = false, aoParar = null;
    var ICONE_REC = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="7"/></svg>';
    function gravando() { return rec && rec.state !== 'inactive'; }
    function resetGravador() {
        if (gravando()) { try { rec.stop(); } catch (e) {} }
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
        clearInterval(relogio); cancelAnimationFrame(quadro);
        if (ctxAudio) { ctxAudio.close().catch(function () {}); }
        if (travaRec) { travaRec.release().catch(function () {}); travaRec = null; }
        rec = stream = blob = ctxAudio = analisador = aoParar = null; pedacos = []; segundos = 0; querPrevia = false;
        $('[data-rec-tempo]').textContent = '0:00';
        $('[data-rec-status]').textContent = 'Toque para começar a gravar.';
        $('[data-rec]').hidden = false;
        $('[data-rec]').innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="12" r="7"/></svg>';
        $('[data-rec]').setAttribute('aria-label', 'Gravar');
        var pv = $('[data-rec-previa]'); pv.hidden = true; if (pv.src) { URL.revokeObjectURL(pv.src); pv.removeAttribute('src'); }
        var c = $('[data-onda]'); c.getContext('2d').clearRect(0, 0, c.width, c.height);
    }
    function onda() {
        var c = $('[data-onda]'), g = c.getContext('2d'), dados = new Uint8Array(analisador.fftSize);
        var cor = getComputedStyle(document.documentElement).getPropertyValue('--accent').trim() || '#3b6fe0';
        (function passo() {
            analisador.getByteTimeDomainData(dados);
            g.clearRect(0, 0, c.width, c.height); g.lineWidth = 2; g.strokeStyle = cor; g.beginPath();
            for (var i = 0; i < dados.length; i++) { var x = i / dados.length * c.width, y = dados[i] / 255 * c.height; i ? g.lineTo(x, y) : g.moveTo(x, y); }
            g.stroke();
            quadro = requestAnimationFrame(passo);
        })();
    }
    function mostrarPrevia() {
        var pv = $('[data-rec-previa]');
        if (pv.src) { URL.revokeObjectURL(pv.src); }
        pv.src = URL.createObjectURL(new Blob(pedacos, { type: recMime || 'audio/webm' })); pv.hidden = false;
    }
    $('[data-rec]').addEventListener('click', function () {
        var botao = this;
        if (rec && rec.state === 'recording') {
            // Pausar já mostra a prévia: dá para ouvir, gravar mais (● de novo) ou salvar.
            rec.pause(); clearInterval(relogio);
            querPrevia = true; try { rec.requestData(); } catch (e) {}
            setTimeout(function () { if (querPrevia) { querPrevia = false; mostrarPrevia(); } }, 400);
            $('[data-rec-status]').textContent = 'Pausado. Ouça a prévia e salve, ou toque ● para gravar mais.';
            botao.innerHTML = ICONE_REC; botao.setAttribute('aria-label', 'Gravar mais'); return;
        }
        if (rec && rec.state === 'paused') {
            var pv = $('[data-rec-previa]'); pv.pause(); pv.hidden = true;
            rec.resume(); contar(); $('[data-rec-status]').innerHTML = '<span class="rec-luz"></span>Gravando…'; botao.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>'; botao.setAttribute('aria-label', 'Pausar'); return;
        }
        if (!navigator.mediaDevices || !window.MediaRecorder) { $('[data-erro]').textContent = 'Este navegador não grava áudio. Abra pelo endereço https do app.'; return; }
        navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } }).then(function (s) {
            stream = s;
            recMime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'].find(function (t) { return MediaRecorder.isTypeSupported(t); }) || '';
            var esteRec = rec = new MediaRecorder(s, recMime ? { mimeType: recMime, audioBitsPerSecond: 64000 } : undefined);
            recMime = rec.mimeType || recMime;
            rec.ondataavailable = function (e) {
                if (rec !== esteRec) { return; }
                if (e.data && e.data.size) { pedacos.push(e.data); }
                if (querPrevia) { querPrevia = false; mostrarPrevia(); }
            };
            rec.onstop = function () {
                if (rec !== esteRec) { return; } // descartada (resetGravador)
                blob = new Blob(pedacos, { type: recMime || 'audio/webm' });
                if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); }
                cancelAnimationFrame(quadro);
                if (travaRec) { travaRec.release().catch(function () {}); travaRec = null; }
                if (aoParar) { var f = aoParar; aoParar = null; f(blob); }
            };
            rec.start(1000);
            try { ctxAudio = new (window.AudioContext || window.webkitAudioContext)(); analisador = ctxAudio.createAnalyser(); analisador.fftSize = 1024; ctxAudio.createMediaStreamSource(s).connect(analisador); onda(); } catch (e) {}
            if (navigator.wakeLock) { navigator.wakeLock.request('screen').then(function (t) { travaRec = t; }).catch(function () {}); }
            contar();
            $('[data-rec-status]').innerHTML = '<span class="rec-luz"></span>Gravando…';
            botao.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>';
            botao.setAttribute('aria-label', 'Pausar');
        }).catch(function () { $('[data-erro]').textContent = 'Sem permissão para usar o microfone.'; });
    });
    function contar() { clearInterval(relogio); relogio = setInterval(function () { segundos++; $('[data-rec-tempo]').textContent = tempo(segundos); }, 1000); }
    /** Encerra a gravação (se ainda aberta) e entrega o arquivo final. */
    function finalizar() {
        if (!rec || rec.state === 'inactive') { return Promise.resolve(blob); }
        return new Promise(function (ok) { aoParar = ok; clearInterval(relogio); rec.stop(); });
    }

    function enviarEmPartes(arquivo, aoProgresso) {
        var id = uuid(), total = Math.max(1, Math.ceil(arquivo.size / PARTE)), i = 0;
        function uma(tentativa) {
            var fd = new FormData();
            fd.append('upload_id', id); fd.append('indice', i);
            fd.append('arquivo', arquivo.slice(i * PARTE, (i + 1) * PARTE), 'parte');
            return req(URLS.partes, 'POST', fd).catch(function (e) {
                if (tentativa < 3) { return new Promise(function (r) { setTimeout(r, 1500 * (tentativa + 1)); }).then(function () { return uma(tentativa + 1); }); }
                throw e;
            });
        }
        function proxima() {
            if (i >= total) { return Promise.resolve({ upload_id: id, partes: total }); }
            return uma(0).then(function () { i++; aoProgresso(i / total); return proxima(); });
        }
        return proxima();
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (ocupado) { return; }
        var erro = $('[data-erro]'); erro.textContent = '';
        if (modo !== 'trecho' && !form.titulo.value.trim()) { erro.textContent = 'Dê um título.'; form.titulo.focus(); return; }
        var dados = {
            titulo: form.titulo.value.trim(), descricao: form.descricao.value.trim() || null,
            material_id: selMat.value || null, capitulo_id: selCap.value || null, questao_id: selQ.value || null,
        };
        var envio = $('[data-envio]'), barraEnvio = envio.firstElementChild;
        var progresso = function (p) { envio.hidden = false; barraEnvio.style.width = (p * 100).toFixed(1) + '%'; };
        var tarefa, depois = null;
        if (modo === 'trecho') {
            if (!rec && !blob) { erro.textContent = 'Grave o trecho primeiro.'; return; }
            var alvo = editando, posicao = null;
            if (form.onde.value === 'ponto') {
                posicao = lerTempo($('[data-posicao]').value);
                if (posicao == null) { erro.textContent = 'Escreva o ponto como m:ss (ex.: 2:15).'; $('[data-posicao]').focus(); return; }
            }
            var ext = recMime.indexOf('mp4') >= 0 ? 'm4a' : recMime.indexOf('ogg') >= 0 ? 'ogg' : 'webm';
            tarefa = finalizar().then(function (b) {
                if (!b || !b.size) { throw new Error('Grave o trecho primeiro.'); }
                return enviarEmPartes(b, progresso);
            }).then(function (p) {
                $('[data-salvar]').textContent = 'Juntando…';
                return req(URLS.base + '/' + alvo.id + '/trecho', 'POST', Object.assign(p, { nome: 'trecho.' + ext, posicao: posicao, duracao_seg: segundos || null }));
            }).then(function (r) {
                blob = null;
                var tocandoEste = atual && atual.id === alvo.id, onde = tocandoEste ? audio.currentTime : 0;
                Object.assign(alvo, r.midia);
                if (tocandoEste) { audio.src = alvo.src; audio.addEventListener('loadedmetadata', function () { audio.currentTime = onde; }, { once: true }); }
                depois = function () { abrirVerif(alvo, true); };
            });
        } else if (modo === 'editar') {
            tarefa = req(URLS.base + '/' + editando.id, 'PATCH', dados).then(function (r) { Object.assign(editando, r.midia); });
        } else if (modo === 'link') {
            if (!form.url.value.trim()) { erro.textContent = 'Cole o link.'; return; }
            tarefa = req(URLS.store, 'POST', Object.assign(dados, { tipo: TIPO, origem: 'link', url: form.url.value.trim() }))
                .then(function (r) { itens.unshift(r.midia); });
        } else {
            var arquivo, nome, dur;
            var pegar;
            if (modo === 'gravacao') {
                if (!rec && !blob) { erro.textContent = 'Grave alguma coisa primeiro.'; return; }
                nome = 'gravacao.' + (recMime.indexOf('mp4') >= 0 ? 'm4a' : recMime.indexOf('ogg') >= 0 ? 'ogg' : 'webm'); dur = segundos;
                pegar = finalizar().then(function (b) { if (!b || !b.size) { throw new Error('Grave alguma coisa primeiro.'); } return b; });
            } else {
                arquivo = $('[data-arquivo]').files[0];
                if (!arquivo) { erro.textContent = 'Escolha o arquivo.'; return; }
                nome = arquivo.name; dur = arquivoDur;
                pegar = Promise.resolve(arquivo);
            }
            tarefa = pegar.then(function (a) { return enviarEmPartes(a, progresso); }).then(function (p) {
                return req(URLS.store, 'POST', Object.assign(dados, p, { tipo: TIPO, origem: modo, nome: nome, duracao_seg: dur || null }));
            }).then(function (r) { itens.unshift(r.midia); blob = null; });
        }
        ocupado = true; $('[data-salvar]').disabled = true; $('[data-salvar]').textContent = 'Salvando…';
        tarefa.then(function () {
            ocupado = false; render(); resetGravador(); dlg.close();
            var vazio = $('.vazio'); if (vazio) { vazio.remove(); }
            if (depois) { depois(); }
        }).catch(function (err) {
            ocupado = false; erro.textContent = err.message || 'Não deu para salvar.';
        }).then(function () { $('[data-salvar]').disabled = false; $('[data-salvar]').textContent = 'Salvar'; });
    });
    window.addEventListener('beforeunload', function (e) { if (gravando() || ocupado || (blob && (modo === 'gravacao' || modo === 'trecho'))) { e.preventDefault(); e.returnValue = ''; } });

    // ---------- verificar o raciocínio com o Gemini ----------
    var dv = $('[data-verif]'), verificando = null, vOcupado = false;
    function abrirVerif(it, recemGravado) {
        verificando = it;
        $('[data-v-titulo]').textContent = it.titulo;
        $('[data-v-base]').textContent = it.questao || it.capitulo
            ? 'Base da correção: ' + [it.questao && it.questao.rotulo, it.capitulo && it.capitulo.titulo].filter(Boolean).join(' · ') + '.'
            : 'Sem questão ou assunto ligado: o Gemini corrige só pelo que sabe (ligue em Editar para uma correção mais segura).';
        var bt = $('[data-v-escopo=trecho]');
        bt.hidden = !it.trecho;
        if (it.trecho) { bt.textContent = 'Só o trecho novo (' + tempo(it.trecho.ini) + '–' + tempo(it.trecho.ini + it.trecho.dur) + ')'; }
        bt.classList.toggle('main', !!it.trecho); $('[data-v-escopo=tudo]').classList.toggle('main', !it.trecho);
        $('[data-v-erro]').textContent = '';
        pintarVerif(it, recemGravado);
        dv.showModal();
    }
    function pintarVerif(it, recemGravado) {
        var v = it.verificacao;
        $('[data-v-resultado]').innerHTML = v && !recemGravado ? v.html : '';
        $('[data-v-status]').textContent = recemGravado ? 'Trecho salvo. Quer que o Gemini confira o raciocínio?'
            : v ? 'Verificação de ' + v.em + ' (' + (v.escopo === 'trecho' ? 'só o trecho' : 'gravação inteira') + ')' + (v.antiga ? ' · feita antes do último trecho gravado' : '') + '. Os tempos levam ao ponto do áudio.'
            : 'O Gemini ouve o áudio e diz o que está certo, o que está errado e o que faltou.';
    }
    $$('[data-v-escopo]').forEach(function (b) {
        b.addEventListener('click', function () {
            if (vOcupado || !verificando) { return; }
            var it = verificando;
            vOcupado = true;
            $$('[data-v-escopo]').forEach(function (x) { x.disabled = true; });
            b.classList.add('carregando');
            $('[data-v-erro]').textContent = '';
            $('[data-v-resultado]').innerHTML = '';
            $('[data-v-status]').textContent = 'O Gemini está ouvindo… pode levar até um minuto.';
            req(URLS.base + '/' + it.id + '/verificar', 'POST', { escopo: b.dataset.vEscopo }).then(function (r) {
                Object.assign(it, r.midia); render();
                if (verificando === it) { pintarVerif(it); }
            }).catch(function (err) {
                $('[data-v-erro]').textContent = err.message || 'Não deu para verificar.';
                pintarVerif(it);
            }).then(function () {
                vOcupado = false; b.classList.remove('carregando');
                $$('[data-v-escopo]').forEach(function (x) { x.disabled = false; });
            });
        });
    });
    $('[data-v-resultado]').addEventListener('click', function (e) {
        var b = e.target.closest('[data-pular]');
        if (!b || !verificando) { return; }
        var s = +b.dataset.pular, it = verificando;
        dv.close();
        if (atual && atual.id === it.id) { audio.currentTime = s; audio.play().catch(function () {}); }
        else { tocar(it); audio.addEventListener('loadedmetadata', function () { audio.currentTime = s; }, { once: true }); }
    });
    $('[data-v-fechar]').addEventListener('click', function () { dv.close(); });

    render();
    // Link vindo do resumo (?gravar=1): já abre o gravador ligado ao capítulo.
    if (TIPO === 'audio' && new URLSearchParams(location.search).get('gravar') === '1') { abrirForm('gravacao'); }
})();
</script>
@endsection
