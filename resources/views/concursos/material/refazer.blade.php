@extends('concursos.layout')

@section('title', 'Questões · ' . $material->titulo)

{{-- ?embed=1: dentro do modal do resumo, sem menu nem cabeçalho (o modal já mostra a seção). --}}
@if (request()->boolean('embed'))
    @section('semmenu', '1')
@endif

@section('css')
    .cab { display: flex; gap: 12px; align-items: baseline; flex-wrap: wrap; margin-bottom: 12px; }
    .cab h1 { font-size: 22px; margin: 0; flex: 1; }
    table.cad { width: 100%; border-collapse: collapse; font-size: 14px; }
    table.cad th, table.cad td { text-align: left; padding: 7px 6px; border-top: 1px solid var(--line); }
    table.cad th { font-size: 12px; color: var(--muted); text-transform: uppercase; letter-spacing: .03em; }
    table.cad td.n, table.cad th.n { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    table.cad .err { color: var(--no); font-weight: 700; }
    .rolar { overflow-x: auto; }
    @media (max-width: 560px) { table.cad .opc { display: none; } }
    .filtros { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; align-items: end; }
    .filtros label { display: grid; gap: 4px; font-size: 13px; font-weight: 600; color: var(--muted); }
    .filtros select, .filtros input { border: 1px solid var(--line); background: var(--bg); color: var(--ink); border-radius: 10px; padding: 9px 10px; font: inherit; font-size: 15px; min-width: 0; }
    .barra { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 14px; color: var(--muted); margin-bottom: 8px; }
    .nav-q { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
    .nav-q [data-pos] { min-width: 100px; text-align: center; font-size: 13px; }
    /* Botões do topo da questão mais compactos que o .btn.mini padrão. */
    .nav-q .btn, .q-topo .btn { font-size: 12.5px; padding: 4px 10px; min-height: 0; line-height: 1.3; border-radius: 8px; }
    /* Botão com conteúdo guardado nesta questão (anotações, áudio, rabiscos): borda colorida e selo. */
    .q-topo .btn.tem-conteudo { border-color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); font-weight: 600; }
    .q-topo .btn .selo { display: inline-flex; align-items: center; gap: 2px; margin-left: 5px; padding: 0 6px; border-radius: 999px; background: var(--accent); color: var(--accent-ink); font-size: 11px; font-weight: 700; line-height: 1.5; }
    .q-topo .btn .selo[hidden] { display: none; }
    .nav-q [data-aleatorio][aria-pressed="true"] { background: var(--accent); border-color: transparent; color: var(--accent-ink); }
    .meta { font-size: 13px; color: var(--muted); margin-bottom: 10px; display: flex; flex-wrap: wrap; gap: 4px 12px; }
    .meta b { color: var(--ink); font-weight: 600; }
    .enun { white-space: pre-line; font-size: calc(16px * var(--leitura-tam, 1)); line-height: 1.6; margin: 0 0 14px; }
    .enun.html, .opt .tx.html, .qed-campo { white-space: normal; }
    .enun.html p, .enun.html div, .enun.html ul, .enun.html ol, .enun.html blockquote,
    .opt .tx.html p, .opt .tx.html div, .opt .tx.html ul, .opt .tx.html ol, .opt .tx.html blockquote,
    .qed-campo p { margin: 0 0 calc(.55em * var(--leitura-esp, 1)); }
    .enun.html > :last-child, .opt .tx.html > :last-child, .qed-campo > :last-child { margin-bottom: 0; }
    .enun img, .opt .tx img, .qed-campo img { max-width: 100%; height: auto; border-radius: 6px; display: block; margin: 6px 0; }
    .q-topo { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 6px; margin: -4px 0 6px; }
    .q-topo .editada { font-size: 12px; color: var(--muted); align-self: center; margin-right: auto; }
    .qed { border: 1px dashed var(--accent); border-radius: 10px; padding: 10px; margin: 0 0 14px; display: grid; gap: 8px; }
    #quiz [hidden] { display: none !important; }
    .qed > label, .qed .alt-ed > span { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); }
    .qed-campo { font-size: 15px; line-height: 1.55; color: var(--ink); background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; min-height: 44px; outline: none; }
    .qed-campo:focus { border-color: var(--accent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--accent) 25%, transparent); }
    .qed .alt-ed { display: grid; grid-template-columns: 28px 1fr; gap: 8px; align-items: start; }
    .qed .alt-ed > span { padding-top: 10px; font-size: 14px; color: var(--ink); }
    .opts { display: grid; gap: calc(8px * var(--leitura-esp, 1)); }
    .opt { display: flex; gap: 10px; align-items: flex-start; text-align: left; border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 10px; padding: 10px 12px; font: inherit; font-size: calc(15px * var(--leitura-tam, 1)); cursor: pointer; white-space: pre-line; }
    .opt:hover:not(.travada) { border-color: var(--accent); }
    .opt .l { font-weight: 700; min-width: 20px; }
    .opt.travada { cursor: default; }
    .opt { transition: border-color .15s, background-color .2s, transform .12s var(--mola), opacity .2s; }
    .opt:active:not(.travada) { transform: scale(.985); }
    .opt.certa { border-color: var(--ok); background: var(--ok-soft); animation: pulso-ok .5s var(--mola); }
    .opt.marcada-errada { border-color: var(--no); background: var(--no-soft); animation: tremer .38s; }
    .opt.travada:not(.certa):not(.marcada-errada) { opacity: .6; }
    .opt .l { user-select: none; }
    .enun mark:not(.errado), .opt .tx mark:not(.errado), .com-corpo mark { background: #fff3a3; color: #1d1d1f; border-radius: 3px; padding: 0 1px; }
    .marcador { position: fixed; z-index: 50; display: flex; gap: 2px; padding: 4px; border-radius: 10px; background: var(--card); border: 1px solid var(--line); box-shadow: 0 6px 20px rgba(0,0,0,.25); animation: surgir .15s var(--mola); }
    .marcador[hidden] { display: none; }
    /* Tablet/celular: presa embaixo, no meio, longe do menu de copiar/compartilhar do sistema. */
    .marcador.no-rodape { left: 0; right: 0; margin: 0 auto; width: fit-content; top: auto; bottom: calc(16px + env(safe-area-inset-bottom)); padding: 6px; }
    .marcador.no-rodape button { min-width: 44px; height: 40px; font-size: 17px; }
    /* Trecho com nota (falada ou escrita): sublinhado pontilhado e um ícone no fim que abre a nota. */
    mark[data-nota] { box-shadow: inset 0 -2px 0 #e0b400; }
    .nq-ico { display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; margin: 0 2px; vertical-align: text-top; border-radius: 50%; background: #fff3a3; border: 1px solid #e0b400; font-size: 10px; line-height: 1; cursor: pointer; user-select: none; }
    .nq-ico::before { content: '✎'; }
    .nq-ico.falada::before { content: '🎤'; font-size: 9px; }
    .nq-ico:hover { filter: brightness(.95); }
    .marcador button { border: 0; background: transparent; color: var(--ink); font: inherit; font-size: 14px; min-width: 32px; height: 30px; border-radius: 7px; cursor: pointer; }
    .marcador button:hover { background: var(--bg); }
    .marcador .salvando { font-size: 12px; color: var(--muted); align-self: center; padding: 0 6px; }
    .opt.escolhida { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 12%, var(--card)); box-shadow: 0 0 0 1px var(--accent); }
    .opt.escolhida .l { color: var(--accent); }
    .opt.tachada .tx, .opt.tachada .l { text-decoration: line-through; text-decoration-thickness: 2px; }
    .opt.tachada:not(.certa):not(.marcada-errada) { opacity: .5; }
    .responder { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-top: 12px; }
    .responder .dica { font-size: 12px; color: var(--muted); }
    @keyframes pulso-ok { 40% { transform: scale(1.015); box-shadow: 0 0 0 4px color-mix(in srgb, var(--ok) 25%, transparent); } }
    @keyframes tremer { 20%, 60% { transform: translateX(-4px); } 40%, 80% { transform: translateX(4px); } }
    /* selos por alternativa (certeza opcional), estrela, cronômetro da questão e causa do erro */
    .opt .tx { flex: 1; min-width: 0; }
    .selos { display: flex; gap: 2px; flex: none; margin: -2px -4px -2px 4px; opacity: .35; transition: opacity .15s; }
    .opt:hover .selos, .opt:focus-within .selos, .selos:has(.on) { opacity: 1; }
    .opt.travada .selos:not(:has(.on)) { display: none; }
    .selos button { border: 1px solid transparent; background: transparent; color: var(--muted); border-radius: 7px; width: 26px; height: 26px; font: 700 13px/1 Inter, system-ui, sans-serif; cursor: pointer; padding: 0; }
    .selos button:hover { border-color: var(--line); color: var(--ink); }
    .selos button.on[data-selo=certeza] { background: var(--ok-soft); color: var(--ok); border-color: var(--ok); }
    .selos button.on[data-selo=acho] { background: var(--warn-soft); color: var(--warn); border-color: var(--warn); }
    .selos button.on[data-selo=errada] { background: var(--no-soft); color: var(--no); border-color: var(--no); }
    .opt.travada .selos button { cursor: default; }
    [data-favorita][aria-pressed=true] { color: #b7791f; border-color: #e0b04a; background: color-mix(in srgb, #f6c344 18%, var(--card)); }
    [data-lacuna][aria-pressed=true] { color: #6b46c1; border-color: #9f7aea; background: color-mix(in srgb, #9f7aea 16%, var(--card)); }
    [data-lacuna].resolvida { color: var(--ok); border-color: var(--ok); background: var(--ok-soft); }
    .cron-q { font-variant-numeric: tabular-nums; font-size: 13px; color: var(--muted); }
    .cron-q.parado { color: var(--ink); font-weight: 600; }
    .motivo { margin: 0 0 12px; animation: surgir .3s var(--mola); }
    .motivo p { margin: 0 0 6px; font-size: 13px; font-weight: 600; color: var(--muted); }
    .motivo .ops { display: flex; flex-wrap: wrap; gap: 6px; }
    .motivo button { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 999px; padding: 5px 12px; font: inherit; font-size: 13px; cursor: pointer; transition: background-color .15s, border-color .15s; }
    .motivo button:hover { border-color: var(--no); }
    .motivo button.on { background: var(--no); border-color: var(--no); color: #fff; }
    .motivo .desc { font-size: 12.5px; color: var(--muted); margin: 6px 0 0; min-height: 1.2em; }
    .regra-box { margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; border: 2px dashed var(--accent); background: var(--accent-soft); }
    .regra-box[hidden], .regra-box [hidden] { display: none; }
    .regra-box label { display: block; font-size: 14px; margin-bottom: 6px; }
    .regra-box textarea { width: 100%; box-sizing: border-box; min-height: 52px; resize: vertical; border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14.5px; line-height: 1.5; }
    .regra-box .acoes { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 6px; }
    .regra-box.dita { border-style: solid; border-width: 0 0 0 4px; }
    .regra-dita { font-size: 14.5px; white-space: pre-line; }
    .regra-dita .btn { margin-left: 4px; padding: 1px 7px; }
    .regra-box.chamar { animation: chamar .5s; }
    @keyframes chamar { 25%, 75% { transform: translateX(-4px); } 50% { transform: translateX(4px); } }
    #quiz.regra-travado [data-opts] .opt { opacity: .5; cursor: not-allowed; }
    [data-regra-modo][aria-pressed=true] { background: var(--accent); color: var(--accent-ink); border-color: var(--accent); }
    #quiz.so-ver [data-regra-modo] { display: none !important; }
    .explicar { margin: 0 0 12px; padding: 12px 14px; border-radius: 10px; border: 2px dashed var(--accent); background: var(--accent-soft); animation: surgir .3s var(--mola); }
    .explicar[hidden], .minha-exp[hidden] { display: none; }
    .explicar label { display: block; font-size: 14px; margin-bottom: 6px; }
    .explicar textarea { width: 100%; box-sizing: border-box; min-height: 70px; resize: vertical; border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14.5px; line-height: 1.5; }
    .explicar .acoes { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px; }
    .minha-exp { margin: 0 0 12px; padding: 10px 14px; border-radius: 10px; border-left: 4px solid var(--accent); background: var(--accent-soft); }
    .minha-exp span { display: block; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--accent); margin-bottom: 4px; }
    .minha-exp p { margin: 0; white-space: pre-line; font-size: 14.5px; }
    .confusao { margin: 10px 0 0; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--line); background: var(--card); animation: surgir .3s var(--mola); }
    .confusao[hidden] { display: none; }
    .confusao label { display: block; font-size: 13px; font-weight: 600; color: var(--muted); margin: 0 0 4px; }
    .confusao label + textarea { margin-bottom: 10px; }
    .confusao textarea { width: 100%; box-sizing: border-box; min-height: 44px; resize: vertical; border: 1px solid var(--line); border-radius: 8px; padding: 7px 9px; background: var(--bg); color: var(--ink); font: inherit; font-size: 14px; line-height: 1.45; }
    .confusao textarea:focus { outline: 2px solid var(--accent); outline-offset: 0; border-color: transparent; }
    .confusao .rodape { display: flex; justify-content: space-between; align-items: center; gap: 8px; font-size: 12.5px; color: var(--muted); }
    .confusao .rodape a { color: var(--accent); }
    .confusao .estado.ok { color: var(--ok); }
    .confusao .estado.falhou { color: var(--no); }
    #quiz.so-ver [data-certeza], #quiz.so-ver [data-responder-box], #quiz.so-ver [data-cron-q], #quiz.so-ver [data-pausar] { display: none !important; }
    .res { border-radius: 10px; padding: 10px 14px; margin: 14px 0 10px; font-weight: 700; animation: surgir .3s var(--mola); }
    .res.ok::before { content: '✓'; display: inline-grid; place-items: center; width: 20px; height: 20px; margin-right: 8px; border-radius: 50%; background: var(--ok); color: #fff; font-size: 12px; animation: carimbo .45s var(--mola); }
    @keyframes carimbo { from { transform: scale(0) rotate(-30deg); } }
    .entrando { animation: surgir .3s var(--mola); }
    .res.ok { background: var(--ok-soft); color: var(--ok); }
    .res.no { background: var(--no-soft); color: var(--no); }
    .bloco { display: grid; grid-template-columns: 104px 1fr; gap: 4px 12px; margin: 6px 0; font-size: calc(15px * var(--leitura-tam, 1)); }
    .bloco > span { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--muted); padding-top: 3px; }
    .bloco > div > :first-child { margin-top: 0; } .bloco > div > :last-child { margin-bottom: 0; }
    .bloco.armadilha > span { color: var(--no); } .bloco.regra > span { color: var(--ok); }
    details.com { margin-top: 10px; font-size: calc(14px * var(--leitura-tam, 1)); }
    details.com summary { cursor: pointer; font-weight: 600; color: var(--accent); }
    details.com pre { white-space: pre-wrap; font: inherit; font-size: calc(14px * var(--leitura-tam, 1)); color: var(--ink); margin: 0; }
    details.com summary .fonte { font-weight: 500; font-size: 12px; color: var(--muted); margin-left: 6px; }
    .com-wrap { margin-top: 8px; }
    .com-corpo { font-size: calc(14px * var(--leitura-tam, 1)); color: var(--ink); background: var(--bg); border-radius: 8px; padding: 10px 12px; max-height: 520px; overflow: auto; line-height: 1.5; }
    .com-corpo > :first-child { margin-top: 0; } .com-corpo > :last-child { margin-bottom: 0; }
    .com-corpo p { margin: 0 0 calc(.55em * var(--leitura-esp, 1)); } .com-corpo h4, .com-corpo h3 { margin: 12px 0 6px; font-size: calc(14px * var(--leitura-tam, 1)); }
    .com-corpo ul, .com-corpo ol { margin: 0 0 calc(.55em * var(--leitura-esp, 1)); padding-left: 20px; }
    /* Questão ocupando a largura toda; o cartão "Meus comentários" ao lado foi retirado (a página de anotações segue no diálogo). */
    .wrap:has(.quiz-grade) { max-width: 1260px; }
    .quiz-grade > .meu { display: none; }
    .quiz-grade { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; align-items: start; }
    .quiz-grade > #quiz { margin: 0; }
    .meu { position: sticky; top: 12px; margin: 0; padding: 0; overflow: hidden; }
    .meu-abrir { display: flex; flex-direction: column; gap: 8px; width: 100%; padding: 16px; border: 0; background: transparent; color: var(--ink); font: inherit; text-align: left; cursor: pointer; }
    .meu-abrir:hover { background: color-mix(in srgb, var(--accent) 5%, transparent); }
    .meu-abrir:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
    .meu-topo { display: flex; align-items: baseline; gap: 8px; }
    .meu-topo h2 { font-size: 15px; margin: 0; flex: 1; }
    .meu-status { font-size: 12px; color: var(--muted); font-weight: 400; }
    .meu-status.erro { color: var(--no); }
    .meu-previa { display: -webkit-box; -webkit-line-clamp: 6; -webkit-box-orient: vertical; overflow: hidden; min-height: 64px; font-size: 14px; line-height: 1.5; color: var(--ink); border: 1px dashed var(--line); border-radius: 10px; padding: 10px 12px; background: var(--bg); white-space: pre-line; }
    .meu-previa.vazia { color: var(--muted); }
    .meu-rodape { display: flex; justify-content: space-between; gap: 8px; font-size: 12px; color: var(--muted); }
    .meu-abrir-acao { color: var(--accent); font-weight: 600; }
    @media (max-width: 1000px) { .quiz-grade { grid-template-columns: minmax(0, 1fr); } .meu { position: static; } }
    /* Página inteira de "Meus comentários": texto + caneta em qualquer lugar (questao-tinta.js). */
    dialog.meu-pagina { position: fixed; inset: 0; width: 100vw; height: 100vh; height: 100dvh; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; background: var(--bg); color: var(--ink); display: none; flex-direction: column; overscroll-behavior: contain; }
    dialog.meu-pagina[open] { display: flex; animation: surgir .18s ease-out; }
    dialog.meu-pagina::backdrop { background: rgba(0,0,0,.35); }
    .meu-barra { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 8px max(12px, env(safe-area-inset-right)) 8px max(12px, env(safe-area-inset-left)); padding-top: max(8px, env(safe-area-inset-top)); border-bottom: 1px solid var(--line); background: var(--card); box-shadow: 0 2px 10px rgba(0,0,0,.06); z-index: 2; }
    .meu-barra-tit { flex: 1 1 200px; min-width: 0; font-size: 15px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .meu-q { font-size: 12px; color: var(--muted); margin-left: 4px; }
    .meu-ferr { display: flex; flex-wrap: wrap; align-items: center; gap: 2px; padding: 3px; border: 1px solid var(--line); border-radius: 10px; background: var(--card); }
    .meu-ferr button { border: 0; background: transparent; color: var(--ink); font: inherit; font-size: 14px; min-width: 40px; height: 40px; padding: 0 10px; border-radius: 8px; cursor: pointer; touch-action: manipulation; }
    .meu-ferr button:hover { background: var(--bg); }
    .meu-ferr button[aria-pressed=true] { background: color-mix(in srgb, var(--accent) 15%, transparent); outline: 2px solid var(--accent); }
    .meu-ferr button:disabled { opacity: .4; cursor: default; }
    .meu-audios { max-width: 920px; margin: 0 auto 12px; }
    .meu-audios[hidden] { display: none; }
    /* Resposta do "Verificar com o Gemini": em cima da folha, fecha no ✕. */
    .meu-verif { position: relative; max-width: 920px; margin: 0 auto 12px; padding: 12px 40px 12px 16px; border: 1px solid var(--line); border-left: 4px solid var(--accent); border-radius: 10px; background: var(--card); font-size: 15px; line-height: 1.55; }
    .meu-verif[hidden] { display: none; }
    .meu-verif.carregando { color: var(--muted); }
    .meu-verif.erro { border-left-color: var(--no); }
    .meu-verif .mv-tit { font-weight: 600; margin-bottom: 6px; }
    .meu-verif .mv-tit small { font-weight: 400; color: var(--muted); margin-left: 6px; }
    .meu-verif ul { margin: 6px 0; padding-left: 20px; }
    .meu-verif p { margin: 6px 0; }
    .meu-verif .mv-x { position: absolute; top: 6px; right: 6px; border: 0; background: transparent; color: var(--muted); font-size: 16px; width: 30px; height: 30px; border-radius: 8px; cursor: pointer; }
    .meu-verif .mv-x:hover { background: var(--bg); }
    .meu-ferr .tinta { display: inline-block; width: 18px; height: 18px; border-radius: 50%; vertical-align: middle; }
    .meu-ferr .tinta.preto { background: var(--ink); } .meu-ferr .tinta.azul { background: #2563eb; } .meu-ferr .tinta.vermelho { background: #dc2626; }
    .meu-ferr .tinta.verde { background: #16a34a; } .meu-ferr .tinta.marca { background: #facc15; border-radius: 3px; width: 22px; height: 13px; }
    .meu-fechar { width: 44px; height: 44px; border-radius: 50%; border: 1px solid var(--line); background: var(--card); color: var(--ink); font-size: 18px; cursor: pointer; touch-action: manipulation; }
    .meu-fechar:hover { background: var(--bg); }
    .meu-rolo { flex: 1; overflow-y: auto; overflow-x: hidden; padding: 16px; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; }
    .meu-folha { max-width: 920px; margin: 0 auto; padding: 28px 32px; border-radius: 12px; background-color: var(--card); background-image: linear-gradient(transparent 31px, color-mix(in srgb, var(--line) 70%, transparent) 32px); background-size: 100% 32px; background-position: 0 27px; box-shadow: 0 1px 3px rgba(0,0,0,.08), 0 8px 30px rgba(0,0,0,.06); }
    .meu-corpo { min-height: 64px; outline: none; font-size: 17px; line-height: 32px; color: var(--ink); caret-color: var(--accent); }
    .meu-corpo:empty::before { content: attr(data-vazio); color: var(--muted); pointer-events: none; }
    .meu-corpo p, .meu-corpo div { margin: 0; } .meu-corpo ul, .meu-corpo ol { margin: 0; padding-left: 24px; }
    .meu-corpo img { max-width: 100%; height: auto; border-radius: 6px; display: block; margin: 8px 0; }
    .meu-extra { display: block; }
    .meu-folha.caneta-ligada { cursor: crosshair; }
    .meu-folha.caneta-ligada .meu-corpo { cursor: crosshair; }
    @media (max-width: 640px) { .meu-rolo { padding: 0; } .meu-folha { border-radius: 0; padding: 18px 16px; box-shadow: none; } .meu-ferr button { min-width: 38px; padding: 0 7px; } .meu-barra-tit { flex-basis: calc(100% - 60px); } }
    .com-corpo img { max-width: 100%; height: auto; border-radius: 6px; display: block; margin: 6px 0; }
    /* Alça para redimensionar imagem nos campos em edição (comentário e questão). */
    .img-redim { position: absolute; z-index: 60; pointer-events: none; outline: 2px solid var(--accent); border-radius: 6px; }
    .img-redim[hidden] { display: none; }
    .img-redim-alca { position: absolute; right: -9px; bottom: -9px; width: 18px; height: 18px; border-radius: 50%; background: var(--accent); border: 2px solid #fff; cursor: nwse-resize; pointer-events: auto; touch-action: none; }
    .img-redim-tam { position: absolute; left: 6px; bottom: 6px; font-size: 11px; background: rgba(0,0,0,.65); color: #fff; padding: 1px 6px; border-radius: 4px; }
    .img-redim-orig { position: absolute; right: 6px; top: 6px; pointer-events: auto; font-size: 12px; padding: 2px 7px; border-radius: 4px; border: 0; background: rgba(0,0,0,.65); color: #fff; cursor: pointer; }
    .com-corpo blockquote { margin: 0 0 calc(.55em * var(--leitura-esp, 1)); padding-left: 10px; border-left: 3px solid var(--line); color: var(--muted); }
    .com-corpo.carregando { color: var(--muted); }
    .com-corpo[contenteditable=true] { outline: 2px solid var(--accent); max-height: none; min-height: 120px; }
    .com-barra { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; margin-top: 8px; }
    .com-barra .ferr { display: flex; gap: 4px; flex-wrap: wrap; }
    .com-barra[hidden], .com-barra [hidden] { display: none; }
    .com-barra .dica { font-size: 12px; color: var(--muted); margin-left: auto; }
    .com-sugestao { margin-top: 10px; border: 1px dashed var(--accent); border-radius: 8px; padding: 8px 10px; }
    .com-sugestao[hidden] { display: none; }
    .com-sugestao-tit { font-size: 12px; font-weight: 600; color: var(--accent); margin-bottom: 6px; }
    .com-sug-corpo { font-size: calc(14px * var(--leitura-tam, 1)); line-height: 1.5; max-height: 520px; overflow: auto; }
    .com-sug-corpo p, .com-sug-corpo ul, .com-sug-corpo ol, .com-sug-corpo blockquote { margin: 0 0 .55em; } .com-sug-corpo ul, .com-sug-corpo ol { padding-left: 20px; }
    .com-sug-corpo h4 { display: none; } .com-sug-corpo blockquote { padding-left: 10px; border-left: 3px solid var(--line); color: var(--muted); }
    .acoes { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 14px; }
    a.lei { font-weight: 600; text-decoration: underline dotted; text-underline-offset: 3px; }
    .rodada-topo { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; font-size: 14px; color: var(--muted); margin-bottom: 10px; }
    .rodada-topo b { color: var(--ink); }
    .seguir-faixa[hidden] { display: none; }
    .seguir-faixa { position: sticky; top: 8px; z-index: 20; background: var(--accent-soft); color: var(--ink); padding: 8px 12px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
    .rodada-topo .dir { display: flex; align-items: center; gap: 8px; }
    .cron { font-variant-numeric: tabular-nums; font-weight: 700; color: var(--ink); border: 1px solid var(--line); border-radius: 99px; padding: 3px 12px; background: var(--card); }
    .cron.alerta { color: var(--no); border-color: var(--no); }
    .cron.pausado, .cron-q.pausado { color: var(--muted); text-decoration: line-through; }
    .pausa-veu[hidden] { display: none; }
    .pausa-veu { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; background: var(--bg, #f6f5f2); color: var(--ink); text-align: center; padding: 24px; }
    .pausa-veu .caixa { display: grid; gap: 12px; justify-items: center; }
    .pausa-veu .icone { font-size: 56px; line-height: 1; }
    .pausa-veu h2 { margin: 0; font-size: 26px; }
    .pausa-veu p { margin: 0; color: var(--muted); font-size: 15px; font-variant-numeric: tabular-nums; }
    .pausa-veu .btn { font-size: 18px; padding: 10px 26px; }
    .mapa { display: flex; flex-wrap: wrap; gap: 5px; margin: 0 0 12px; }
    .mapa button { min-width: 34px; height: 30px; border-radius: 8px; border: 1px solid var(--line); background: var(--card); color: var(--muted); font: inherit; font-size: 13px; font-variant-numeric: tabular-nums; cursor: pointer; }
    .mapa button.resp { background: var(--accent); border-color: transparent; color: var(--accent-ink); font-weight: 700; }
    .mapa button.on { outline: 2px solid var(--ink); outline-offset: 1px; }
    .fim h2 { font-size: 20px; margin: 0 0 8px; }
    .fim ul { padding-left: 20px; font-size: 14px; }
    dialog.art { border: 1px solid var(--line); border-radius: 14px; background: var(--card); color: var(--ink); max-width: 680px; width: calc(100% - 32px); max-height: 80vh; padding: 0; }
    dialog.art::backdrop { background: rgba(0,0,0,.45); }
    dialog.art .topo { display: flex; align-items: center; gap: 8px; padding: 12px 16px; border-bottom: 1px solid var(--line); position: sticky; top: 0; background: var(--card); }
    dialog.art .topo b { flex: 1; }
    dialog.art .corpo { padding: 4px 16px 16px; font-size: 15px; }
    @media (max-width: 560px) { .bloco { grid-template-columns: 1fr; } }
    .abas { display: flex; gap: 6px; margin-bottom: 14px; border-bottom: 1px solid var(--line); }
    .abas a { padding: 8px 14px; font-weight: 600; color: var(--muted); border-bottom: 2px solid transparent; margin-bottom: -1px; text-decoration: none; }
    .abas a.on { color: var(--ink); border-color: var(--accent); }
    .hoje { display: flex; gap: 16px 24px; align-items: center; flex-wrap: wrap; }
    .hoje .big { font-size: 40px; font-weight: 800; line-height: 1; font-variant-numeric: tabular-nums; }
    .hoje .info { flex: 1; min-width: 200px; display: grid; gap: 4px; font-size: 14px; color: var(--muted); }
    .hoje .info b { color: var(--ink); }
    .chips { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 12px; }
    .chip { font-size: 13px; font-weight: 700; padding: 3px 10px; border-radius: 999px; text-decoration: none; }
    .chip.errando { background: var(--no-soft); color: var(--no); }
    .chip.revisando { background: color-mix(in srgb, #ca8a04 18%, transparent); color: #b7791f; }
    .chip.dominado { background: var(--ok-soft); color: var(--ok); }
    .chip.neutro { background: var(--bg); color: var(--muted); }
    table.cad .rev { color: #b7791f; } table.cad .dom { color: var(--ok); }
    .certeza { display: flex; gap: 6px; align-items: center; margin: 0 0 10px; font-size: 13px; color: var(--muted); flex-wrap: wrap; }
    .certeza button { border: 1px solid var(--line); background: var(--card); color: var(--ink); border-radius: 999px; padding: 4px 12px; font: inherit; font-size: 13px; cursor: pointer; }
    .certeza button.on { border-color: var(--accent); background: var(--accent); color: #fff; }
    .caixa-info { font-size: 14px; color: var(--muted); margin: -4px 0 10px; }
    .etq { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); border: 1px solid var(--line); border-radius: 6px; padding: 0 6px; margin-left: 6px; }
    mark.errado { background: var(--no-soft); color: var(--no); font-weight: 600; border-radius: 4px; padding: 0 2px; box-shadow: inset 0 -2px 0 var(--no); animation: surgir .3s var(--mola); cursor: help; }
    .opt.travada:has(mark.errado) { opacity: .9; }
    .porque { font-size: calc(14px * var(--leitura-tam, 1)); margin: -2px 0 12px; display: grid; gap: 8px; }
    .porque.carregando { color: var(--muted); }
    .porque .pq-tit { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--muted); }
    .porque .pq-alt { border: 1px solid var(--line); border-left: 3px solid var(--no); border-radius: 10px; padding: 8px 12px; display: grid; gap: 4px; animation: surgir .3s var(--mola); }
    .porque .pq-alt.marcada { background: var(--no-soft); }
    .porque .pq-letra { font-weight: 700; color: var(--no); margin-right: 4px; }
    .porque .pq-corr { color: var(--muted); }
    .porque .pq-corr b { color: var(--ok); font-weight: 700; margin-right: 4px; }
    .porque .pq-corr span { color: var(--ink); }
    /* Caneta por cima da questão (resources/js/concursos/questao-tinta.js). */
    .q-area { position: relative; }
    /* Página de largura fixa (tinta-area.js): diagramada sempre na mesma largura e com zoom para caber,
       para o texto quebrar igual em todos os aparelhos. O "Aa" não mexe aqui (mudaria a quebra). */
    .q-area.pagina-fixa { --leitura-tam: 1; --leitura-esp: 1; box-sizing: border-box; max-width: none; flex: none; }
    .meu-folha.pagina-fixa { padding: 28px 32px; border-radius: 12px; }
    .q-area svg.q-tinta { position: absolute; left: 0; top: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; z-index: 5; }
    .q-area svg.q-tinta.oculta { display: none; }
    .tinta-fluida svg.q-tinta { display: none !important; } /* celular: o texto flui e a tinta ficaria fora das palavras */
    .q-area svg.q-tinta.antes { opacity: .4; } /* rabiscos de outra vez, só para consultar */
    .tinta-antes { max-width: 240px; cursor: pointer; }
    .q-tinta path.tinta { fill: var(--ink); } .q-tinta path.tinta.azul { fill: #2563eb; } .q-tinta path.tinta.vermelho { fill: #dc2626; }
    .q-tinta path.tinta.verde { fill: #16a34a; } .q-tinta path.tinta.marca { fill: #facc15; opacity: .45; } .q-tinta path.apagando { opacity: .15; }
    .q-area.caneta-ligada { cursor: crosshair; -webkit-user-select: none; user-select: none; }
    .q-area.caneta-ligada .opt { cursor: crosshair; }
    .q-extra { margin-top: 8px; border: 1px dashed var(--line); border-radius: 10px; background-image: radial-gradient(var(--line) 1px, transparent 1px); background-size: 18px 18px; }
    .q-extra.vazio { display: none; }
    .q-extra.com-antes { display: block; } /* espaço das contas de outra vez (questao-tinta.js) */
    .caneta-q { position: sticky; top: 8px; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: 2px; padding: 4px; margin: 0 0 10px; border: 1px solid var(--line); border-radius: 10px; background: var(--card); box-shadow: 0 4px 14px rgba(0,0,0,.12); }
    .caneta-q button { border: 0; background: transparent; color: var(--ink); font: inherit; font-size: 13px; min-width: 32px; height: 30px; padding: 0 8px; border-radius: 7px; cursor: pointer; }
    .caneta-q button:hover { background: var(--bg); }
    .caneta-q button[aria-pressed=true] { background: color-mix(in srgb, var(--accent) 15%, transparent); outline: 2px solid var(--accent); }
    .caneta-q button:disabled { opacity: .4; cursor: default; }
    .caneta-q .tinta { display: inline-block; width: 16px; height: 16px; border-radius: 50%; vertical-align: middle; }
    .caneta-q .tinta.preto { background: var(--ink); } .caneta-q .tinta.azul { background: #2563eb; } .caneta-q .tinta.vermelho { background: #dc2626; }
    .caneta-q .tinta.verde { background: #16a34a; } .caneta-q .tinta.marca { background: #facc15; border-radius: 3px; width: 20px; height: 12px; }
    /* Espessura da linha (fina, média, grossa): um traço com a grossura de cada uma. */
    .caneta-q .esp, .meu-ferr .esp { display: inline-block; width: 18px; border-radius: 99px; background: var(--ink); vertical-align: middle; transform: rotate(-30deg); }
    .esp.e1 { height: 2px; } .esp.e2 { height: 4px; } .esp.e3 { height: 7px; }
    .caneta-q button.pena, .caneta-q button.pena-borracha { min-width: 38px; }
    .caneta-q .sep { width: 1px; align-self: stretch; margin: 4px 2px; background: var(--line); }
    .caneta-q .dica { font-size: 12px; color: var(--muted); margin-left: auto; padding: 0 6px; }
    #quiz [data-caneta][aria-pressed="true"] { background: var(--accent); border-color: transparent; color: var(--accent-ink); }
    .ponto-card + .ponto-card { border-top: 1px dashed var(--line); margin-top: 10px; padding-top: 10px; }
@endsection

@section('content')
@if (request()->boolean('embed'))
    <style>.wrap { padding-top: 12px; } .cab, nav.abas { display: none; }</style>
    <script>
        // Links que saem das questões (ex.: "ver no livro") abrem na página de fora, não dentro do modal.
        document.addEventListener('click', e => { const a = e.target.closest('a[href]'); if (a && !a.pathname.endsWith('/refazer')) a.target = '_top'; });
    </script>
@endif
<div class="cab">
    <h1>{{ $material->titulo }}</h1>
    <a href="{{ route('concursos.revisoes') }}">← Revisões</a>
</div>
<nav class="abas">
    <a href="{{ route('concursos.material.show', $material) }}">Resumo</a>
    <a class="on" href="{{ route('concursos.material.refazer', $material) }}">Questões</a>
    <a href="{{ route('concursos.glossario.index', $material) }}">Glossário</a>
</nav>

@if (!$fila)
    @include('concursos.material._em_andamento')
    @include('concursos.material._questoes_painel')
@else
    @isset($rodada)
        @if ($rodada['teste'])
            <div class="rodada-topo">
                <span><b>Teste:</b> {{ $rodada['titulo'] }} · {{ $rodada['tipo'] }} · gabarito só na entrega</span>
                <span class="dir">
                    <span class="cron" data-cron title="Tempo de prova (só conta com a página aberta)">⏱ 0:00</span>
                    <button type="button" class="btn mini" data-pausar title="Pausar o cronômetro (ex.: ir ao banheiro); a questão fica escondida até retomar">⏸ Pausar</button>
                    <button type="button" class="btn mini main" data-entregar>Entregar</button>
                </span>
            </div>
            <div class="mapa" data-mapa aria-label="Questões do teste"></div>
            <form method="POST" action="{{ $rodada['teste']['entregar'] }}" data-entregar-form hidden>@csrf<input type="hidden" name="dados"></form>
        @else
            <div class="rodada-topo">
                <span><b>{{ $rodada['modo'] === 'teste' ? 'Teste entregue:' : 'Atividade:' }}</b> {{ $rodada['titulo'] }} · {{ $rodada['tipo'] }}</span>
                <a class="btn mini" href="{{ $rodada['resultado'] }}">{{ $rodada['modo'] === 'teste' ? 'Ver resultado' : 'Ver como estou indo' }}</a>
            </div>
        @endif
    @endisset
    @if (!empty($visualizar))
        <div class="rodada-topo"><span><b>Só visualizando:</b> {{ count($fila) }} {{ count($fila) === 1 ? 'questão já resolvida' : 'questões já resolvidas' }}, com o resultado da última vez · anotações, caneta e causa do erro continuam editáveis</span></div>
    @endif
    <div class="quiz-grade">
    <div class="card{{ !empty($visualizar) ? ' so-ver' : '' }}" id="quiz">
        <div class="barra">
            <div class="nav-q">
                <button type="button" class="btn mini" data-ant title="Questão anterior (←)" aria-label="Questão anterior">‹ Anterior</button>
                <span data-pos></span>
                <button type="button" class="btn mini" data-seg title="Próxima questão (→)" aria-label="Próxima questão">Próxima ›</button>
                <button type="button" class="btn mini" data-aleatorio aria-pressed="false" title="Embaralhar as questões que ainda não respondi">🔀 Aleatório</button>
            </div>
            <span data-placar></span>
        </div>
        <div class="meta" data-meta></div>
        <div class="q-topo" data-q-topo>
            <span class="cron-q" data-cron-q title="Tempo nesta questão (só conta com a página aberta)" aria-live="off"></span>
            <button type="button" class="btn mini" data-pausar data-pausar-q title="Pausar o cronômetro (ex.: ir ao banheiro); a questão fica escondida até retomar">⏸ Pausar</button>
            <span class="editada" data-q-editada hidden>✎ editada por você</span>
            <button type="button" class="btn mini" data-favorita aria-pressed="false" title="Favoritar: aparece em ★ Favoritas, no filtro das questões e no capítulo do resumo">☆ Favoritar</button>
            <button type="button" class="btn mini" data-lacuna aria-pressed="false" hidden title="O assunto desta questão não está no resumo: guarda o pedido para escrever a seção depois, junto com as outras do mesmo tema">📌 Faltou no resumo</button>
            <button type="button" class="btn mini" data-meu-botao aria-haspopup="dialog" title="Abrir minha página de anotações desta questão (texto e caneta)">📝 Minhas anotações<span class="selo" data-meu-selo hidden></span></button>
            <select class="btn mini tinta-antes" data-tinta-antes hidden title="Ver por cima, apagados, os rabiscos de outra vez que você fez esta questão (os de agora continuam separados)"></select>
            @include('concursos.material._leitura_ctrl', ['chave' => 'concursos.leitura.questoes'])
            <button type="button" class="btn mini" data-ouvir="[data-enun], [data-opts]" data-ouvir-titulo="Questão" aria-pressed="false" title="Ouvir o enunciado e as alternativas (com um trecho selecionado, lê só o trecho)">🔊 Ouvir</button>
            <button type="button" class="btn mini" data-caneta aria-pressed="false" title="Rabiscar com a caneta (ou o mouse) por cima da questão: contas, setas, observações">✍ Caneta<span class="selo" data-caneta-selo hidden></span></button>
            <button type="button" class="btn mini" data-tinta-guardar hidden title="Tirar os rabiscos de agora da questão (fica limpa para a próxima vez que fizer) e guardar no histórico — dá para vê-los depois em &quot;Rabiscos de outras vezes&quot;">🙈 Guardar rabiscos</button>
            <button type="button" class="btn mini" data-regra-modo aria-pressed="false" title="Regra primeiro: antes de marcar, escreva qual regra ou conceito resolve a questão (fica ligado nas próximas baterias até desligar)">🧠 Regra primeiro</button>
            <a class="btn mini" data-tec target="_blank" rel="noopener" title="Abrir esta questão no TEC Concursos">Ver no TEC ↗</a>
            <button type="button" class="btn mini" data-q-editar title="Corrigir o enunciado ou as alternativas, com imagens">✎ Editar questão</button>
        </div>
        <div class="caneta-q" role="toolbar" aria-label="Caneta" data-caneta-paleta hidden>
            <span data-estojo></span>
            <span class="sep" aria-hidden="true"></span>
            <button type="button" data-desfazer title="Desfazer">↶</button>
            <button type="button" data-espaco title="Mais espaço em branco embaixo da questão, para fazer conta">+ espaço</button>
            <button type="button" data-menos-espaco title="Tirar espaço em branco de baixo da questão (não corta o que você rabiscou)">− espaço</button>
            <button type="button" data-limpar title="Apagar todos os rabiscos desta questão">Limpar</button>
            <span class="dica">Toque de novo na caneta para espessura e cor · o dedo rola</span>
        </div>
        <div class="q-area" data-q-area>
        <div class="enun" data-enun></div>
        <div class="qed" data-qed hidden>
            <div class="com-barra">
                <div class="ferr">
                    <button type="button" class="btn mini" data-cmd="bold" title="Negrito (Ctrl+B)"><b>B</b></button>
                    <button type="button" class="btn mini" data-cmd="italic" title="Itálico (Ctrl+I)"><i>I</i></button>
                    <button type="button" class="btn mini" data-cmd="underline" title="Sublinhado (Ctrl+U)"><u>U</u></button>
                    <button type="button" class="btn mini" data-cmd="insertUnorderedList" title="Lista">• Lista</button>
                    <button type="button" class="btn mini" data-cmd="hiliteColor" title="Marca-texto">🖍</button>
                    <button type="button" class="btn mini" data-qed-img title="Inserir imagem no campo onde está o cursor (também dá para colar ou arrastar)">🖼 Imagem</button>
                    <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-qed-arquivo hidden multiple>
                </div>
                <span class="dica">Cole (Ctrl+V) ou arraste imagens no campo</span>
            </div>
            <label>Enunciado</label>
            <div class="qed-campo" contenteditable="true" data-qed-enun></div>
            <div data-qed-alts></div>
            <div class="com-barra">
                <button type="button" class="btn mini main" data-qed-salvar>Salvar questão</button>
                <button type="button" class="btn mini" data-qed-cancelar>Cancelar</button>
                <button type="button" class="btn mini" data-qed-restaurar hidden title="Desfaz suas edições e volta ao texto importado do caderno">↺ Restaurar original</button>
            </div>
        </div>
        <div class="regra-box" data-regra-box hidden>
            <div data-regra-edit>
                <label for="regra-txt">🧠 <b>Regra primeiro:</b> qual regra ou conceito resolve esta questão?</label>
                <textarea id="regra-txt" data-regra-txt rows="2" maxlength="2000" placeholder="Ex.: responsabilidade do adquirente de fundo de comércio — art. 133 do CTN"></textarea>
                <div class="acoes"><button type="button" class="btn mini main" data-regra-ok title="Ctrl+Enter">Liberar as alternativas</button><span class="muted small">As alternativas ficam travadas até você dizer a regra.</span></div>
            </div>
            <div class="regra-dita" data-regra-dita hidden><b>🧠 Regra que eu disse:</b> <span data-regra-dita-txt></span> <button type="button" class="btn mini" data-regra-mudar>✎</button></div>
        </div>
        <div class="certeza" data-certeza>Certeza:
            <button type="button" data-c="sei">1 · Sei</button>
            <button type="button" data-c="acho">2 · Acho</button>
            <button type="button" data-c="chute">3 · Chute</button>
        </div>
        <div class="opts" data-opts></div>
        <div class="q-extra vazio" data-q-extra></div>
        </div>
        <div class="responder" data-responder-box>
            <button type="button" class="btn main" data-responder disabled>Responder</button>
            <span class="dica">Clique para escolher · duplo clique para tachar · ✓ ? ✗ ao lado de cada alternativa: sua certeza nela (opcional)</span>
        </div>
        <div data-retorno hidden>
            <div class="res" data-res></div>
            <div class="porque" data-porque hidden></div>
            <div class="motivo" data-motivo hidden>
                <p>Por que errei? <span class="muted">(opcional, vira estatística)</span></p>
                <div class="ops">
                    @foreach (\App\Models\Concursos\MaterialTentativa::MOTIVOS as $k => [$nome, $desc])
                        <button type="button" data-m="{{ $k }}" title="{{ $desc }}" data-desc="{{ $desc }}">{{ $nome }}</button>
                    @endforeach
                </div>
                <p class="desc" data-motivo-desc></p>
                <div class="confusao" data-confusao hidden>
                    <label for="conf-achava">Eu achava que…</label>
                    <textarea id="conf-achava" data-conf="achava" rows="2" maxlength="2000" placeholder="o que eu pensava na hora de marcar"></textarea>
                    <label for="conf-verdade">Na verdade…</label>
                    <textarea id="conf-verdade" data-conf="verdade" rows="2" maxlength="2000" placeholder="a regra certa, nas minhas palavras"></textarea>
                    <div class="rodape"><span class="estado" data-conf-estado>Salva sozinho ao sair do campo.</span><a href="{{ route('concursos.confusoes.index') }}" target="_blank" rel="noopener">Caderno de confusões ↗</a></div>
                </div>
            </div>
            <div class="explicar" data-explicar hidden>
                <label for="explicar-txt"><b>Antes do comentário:</b> explique por que o gabarito é <span data-explicar-gab></span>, com as suas palavras.</label>
                <textarea id="explicar-txt" data-explicar-txt rows="3" maxlength="4000" placeholder="Qual regra resolve a questão e por que as outras estão erradas…"></textarea>
                <div class="acoes">
                    <button type="button" class="btn main mini" data-explicar-ok title="Ctrl+Enter">Ver o comentário e comparar</button>
                    <button type="button" class="btn mini" data-explicar-nao>Não sei explicar — ver o comentário</button>
                </div>
            </div>
            <div class="minha-exp" data-minha-exp hidden><span>Minha explicação (antes do comentário)</span><p data-minha-exp-txt></p></div>
            <div class="caixa-info" data-caixa></div>
            <div data-ponto></div>
            <details class="com" data-com-box><summary>Comentário <span class="fonte" data-com-fonte></span></summary>
                <div class="com-wrap">
                    <div class="com-corpo" data-com></div>
                    <div class="com-barra" data-com-ver>
                        <button type="button" class="btn mini" data-ouvir="[data-com]" data-ouvir-titulo="Comentário" aria-pressed="false" title="Ouvir o comentário">🔊 Ouvir</button>
                        <button type="button" class="btn mini" data-com-editar>✎ Editar</button>
                        <button type="button" class="btn mini" data-com-gerar hidden>✨ Gerar com o Gemini</button>
                        <button type="button" class="btn mini" data-com-sugerir title="Pede ao Gemini um comentário novo, para ler abaixo do atual (não troca nada)">✨ Comentário do Gemini</button>
                        <button type="button" class="btn mini" data-com-substituir hidden title="Troca o comentário do professor pelo do Gemini (Editar e apagar tudo volta ao do caderno)">⇄ Substituir pelo do Gemini</button>
                    </div>
                    <div class="com-sugestao" data-com-sugestao hidden>
                        <div class="com-sugestao-tit">Comentário do Gemini <span class="muted small">· não salvo</span></div>
                        <div class="com-sug-corpo" data-com-sugestao-corpo></div>
                    </div>
                    <div class="com-barra" data-com-edit hidden>
                        <div class="ferr">
                            <button type="button" class="btn mini" data-cmd="bold" title="Negrito (Ctrl+B)"><b>B</b></button>
                            <button type="button" class="btn mini" data-cmd="italic" title="Itálico (Ctrl+I)"><i>I</i></button>
                            <button type="button" class="btn mini" data-cmd="underline" title="Sublinhado (Ctrl+U)"><u>U</u></button>
                            <button type="button" class="btn mini" data-cmd="insertUnorderedList" title="Lista">• Lista</button>
                            <button type="button" class="btn mini" data-cmd="hiliteColor" title="Marca-texto">🖍</button>
                            <button type="button" class="btn mini" data-com-img title="Inserir imagem (também dá para colar ou arrastar)">🖼 Imagem</button>
                            <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-com-arquivo hidden multiple>
                        </div>
                        <button type="button" class="btn mini main" data-com-salvar>Salvar</button>
                        <button type="button" class="btn mini" data-com-cancelar>Cancelar</button>
                        <span class="dica">Cole (Ctrl+V) ou arraste imagens aqui</span>
                    </div>
                </div>
            </details>
            <div class="acoes">
                <button class="btn main" type="button" data-prox>Próxima →</button>
            </div>
        </div>
    </div>
    <aside class="card meu" data-meu>
        <button type="button" class="meu-abrir" data-meu-abrir aria-haspopup="dialog" title="Abrir minha página de anotações desta questão (texto e caneta)">
            <span class="meu-topo"><h2>Meus comentários</h2><span class="meu-status" data-meu-status-mini></span></span>
            <span class="meu-previa" data-meu-previa></span>
            <span class="meu-rodape"><span data-meu-info></span><span class="meu-abrir-acao">Abrir página ↗</span></span>
        </button>
    </aside>
    </div>
    <dialog class="meu-pagina" data-meu-pagina aria-label="Meus comentários da questão">
        <div class="meu-barra">
            <div class="meu-barra-tit"><b>Meus comentários</b> <span class="meu-q" data-meu-q></span> <span class="meu-status" data-meu-status role="status" aria-live="polite"></span></div>
            <div class="meu-ferr" role="toolbar" aria-label="Texto">
                <button type="button" data-cmd="bold" title="Negrito (Ctrl+B)"><b>B</b></button>
                <button type="button" data-cmd="italic" title="Itálico (Ctrl+I)"><i>I</i></button>
                <button type="button" data-cmd="underline" title="Sublinhado (Ctrl+U)"><u>U</u></button>
                <button type="button" data-cmd="insertUnorderedList" title="Lista">• Lista</button>
                <button type="button" data-cmd="hiliteColor" title="Marca-texto no texto">🖍</button>
                <button type="button" data-meu-img title="Inserir imagem (também dá para colar ou arrastar)">🖼</button>
                <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" data-meu-arquivo hidden multiple>
                <span data-meu-falar></span>
                <button type="button" data-meu-verificar title="O Gemini lê o que você escreveu (texto, caneta e notas faladas) e diz o que está certo ou errado">✓ Verificar com Gemini</button>
            </div>
            <div class="meu-ferr meu-tintas" role="toolbar" aria-label="Caneta" data-meu-paleta>
                <button type="button" data-meu-caneta aria-pressed="false" title="Mouse e dedo também desenham (a caneta já escreve sempre)">✍ Desenhar</button>
                <span data-estojo></span>
                <button type="button" data-desfazer title="Desfazer traço (Ctrl+Z fora do texto)">↶</button>
                <button type="button" data-espaco title="Mais papel em branco embaixo">+ página</button>
                <button type="button" data-limpar title="Apagar todos os traços desta página">Limpar</button>
            </div>
            <button type="button" class="meu-fechar" data-meu-fechar title="Fechar (Esc)" aria-label="Fechar">✕</button>
        </div>
        <div class="meu-rolo" data-meu-rolo>
            <div class="meu-verif" data-meu-verif hidden role="status" aria-live="polite"><button type="button" class="mv-x" data-meu-verif-fechar title="Fechar" aria-label="Fechar a verificação">✕</button><div data-meu-verif-corpo></div></div>
            <div class="np-audios meu-audios" data-meu-audios hidden></div>
            <div class="meu-folha q-area" data-meu-folha>
                <div class="meu-corpo" contenteditable="true" data-meu-corpo data-vazio="Digite aqui ou escreva com a caneta em qualquer lugar da página: por que errou, o que lembrar, a pegadinha… (salva sozinho)"></div>
                <div class="meu-extra" data-meu-extra></div>
            </div>
        </div>
    </dialog>
    <div class="card fim" data-fim hidden>
        <h2 data-fim-titulo></h2>
        <ul data-fim-lista></ul>
        <div class="acoes">
            <a class="btn main" href="{{ route('concursos.material.refazer', [$material, 'situacao' => 'fila', 'iniciar' => 1]) }}">Continuar a fila de hoje</a>
            <a class="btn" href="{{ route('concursos.material.refazer', $material) }}">Voltar às Questões</a>
            <a class="btn" href="{{ route('concursos.material.show', $material) }}">Ir ao resumo</a>
        </div>
        @include('concursos.material._revisar_resumo')
    </div>
    <div class="marcador" data-marcador hidden role="toolbar" aria-label="Formatar o trecho selecionado">
        <button type="button" data-m="bold" title="Negrito"><b>B</b></button>
        <button type="button" data-m="underline" title="Sublinhado"><u>U</u></button>
        <button type="button" data-m="hiliteColor" title="Marca-texto (de novo no trecho marcado tira)">🖍</button>
        <button type="button" data-m="limpar" title="Tirar negrito, sublinhado e marca-texto do trecho">⌫</button>
        <button type="button" data-nota-falar title="Nota falada neste trecho (grava e transcreve)" aria-label="Nota falada neste trecho">🎤</button>
        <span class="salvando" data-m-status hidden>salvando…</span>
    </div>
    <p class="muted small">Selecione um trecho do enunciado, de uma alternativa ou do comentário para negritar, sublinhar ou passar marca-texto (salva sozinho). Teclas: 1/2/3 para a certeza, letra da alternativa (ou C/E) para escolher, Shift + letra para tachar, Enter para responder e depois para a próxima. Acerto no “chute” não sobe de caixa.</p>
    @csrf
@endif

<dialog class="art" aria-labelledby="art-titulo">
    <div class="topo"><b id="art-titulo">Texto</b><a href="#" data-abrir class="btn">Abrir</a><button type="button" class="btn" data-fechar>Fechar</button></div>
    <div class="corpo" data-corpo></div>
</dialog>
@endsection

@section('js')
<script>
(() => {
    const fila = @json($fila);
    const rodada = @json($rodada ?? null); // atividade de um caderno: respostas ligadas a ela, retoma de onde parou
    const teste = rodada?.teste ?? null;   // modo teste: escolhe sem corrigir; o gabarito sai na entrega
    const token = document.querySelector('input[name=_token]')?.value;
    const $ = s => document.querySelector(s);

    // Diálogo com o texto da lei / súmula (links do resumo).
    const dlg = $('dialog.art');
    dlg.querySelector('[data-fechar]').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
    document.addEventListener('click', async e => {
        const a = e.target.closest('a.lei');
        if (!a || e.ctrlKey || e.metaKey || e.shiftKey) return;
        e.preventDefault();
        const corpo = dlg.querySelector('[data-corpo]');
        dlg.querySelector('#art-titulo').textContent = a.textContent;
        dlg.querySelector('[data-abrir]').href = a.href;
        corpo.textContent = 'Carregando…';
        dlg.showModal();
        try {
            const resp = await fetch(a.dataset.json, { headers: { 'Accept': 'application/json' } });
            const r = await resp.json().catch(() => ({}));
            if (!resp.ok) { corpo.textContent = r.erro ?? 'Texto não encontrado no acervo.'; return; }
            dlg.querySelector('#art-titulo').textContent = r.titulo;
            corpo.innerHTML = r.html;
        } catch (err) { corpo.textContent = 'Não consegui carregar.'; }
    });

    if (!fila.length) return;
    let i = 0, respondida = false, certeza = 'sei';
    // Respostas desta rodada (id → {letra, r}): voltar a uma questão mostra o resultado, sem responder de novo.
    const feitas = new Map();
    fila.forEach(q => { if (q.feita) feitas.set(q.id, q.feita); }); // já respondidas nesta atividade
    i = Math.max(0, fila.findIndex(q => !feitas.has(q.id))); // continua na primeira que falta
    // Teste: id → {r, certeza, seg}, o que já estava salvo na rodada.
    const marcadas = new Map(Object.entries(teste?.respostas ?? {}).map(([k, v]) => [+k, { r: v.r ?? null, certeza: v.certeza ?? null, seg: +v.seg || 0, selos: v.selos ?? {} }]));
    if (teste) i = Math.max(0, fila.findIndex(q => !marcadas.get(q.id)?.r));
    else if (rodada?.modo === 'teste') i = 0; // teste entregue: a correção começa da primeira
    const ordemOriginal = fila.slice();
    const contarAcertos = () => [...feitas.values()].filter(f => f.r.acertou).length;
    const contarMarcadas = () => fila.filter(q => marcadas.get(q.id)?.r).length;
    const placar = () => {
        $('[data-placar]').textContent = teste ? `${contarMarcadas()} de ${fila.length} respondidas`
            : feitas.size ? `${contarAcertos()} de ${feitas.size} certas` : '';
    };
    const certezaBox = $('[data-certeza]');
    function marcarCerteza(c) {
        certeza = c;
        certezaBox.querySelectorAll('button').forEach(b => b.classList.toggle('on', b.dataset.c === c));
    }
    certezaBox.addEventListener('click', e => { const b = e.target.closest('button[data-c]'); if (b && !respondida) { marcarCerteza(b.dataset.c); anotarCerteza(); } });
    /** Teste: a certeza acompanha a resposta já marcada. */
    function anotarCerteza() {
        const m = teste && marcadas.get(fila[i].id);
        if (m?.r && m.certeza !== certeza) { m.certeza = certeza; sujo = true; }
    }

    function mostrar() {
        const q = fila[i];
        respondida = false;
        $('[data-pos]').textContent = `Questão ${i + 1} de ${fila.length}`;
        $('[data-ant]').disabled = i === 0;
        $('[data-seg]').disabled = i + 1 >= fila.length;
        placar();
        const meta = $('[data-meta]');
        meta.replaceChildren();
        marcarCerteza('sei');
        [['TEC: ', q.tec_n ? `#${q.tec_n}` : null], ['', q.caderno], ['Assunto: ', q.assunto], ['', q.origem], ['Antes: ', q.antes], ['Refeita: ', q.vezes ? `${q.vezes}× no app (${q.acertos} certa${q.acertos === 1 ? '' : 's'})` : 'primeira vez no app'], ['Caixa ', q.caixa ? String(q.caixa) : null]].forEach(([r, v]) => {
            if (!v) return;
            const s = document.createElement('span');
            if (r) { const b = document.createElement('b'); b.textContent = r; s.append(b); }
            s.append(v);
            meta.append(s);
        });
        const tec = $('[data-tec]');
        tec.hidden = !q.tec; if (q.tec) tec.href = q.tec;
        fecharEdicao();
        window.questaoAtual = q; window.dispatchEvent(new CustomEvent('questao:mostrada', { detail: q })); // caneta (questao-tinta.js)
        const quiz = $('#quiz'); quiz?.classList.remove('entrando'); void quiz?.offsetWidth; quiz?.classList.add('entrando');
        const opts = $('[data-opts]');
        opts.replaceChildren(...q.alternativas.map(a => {
            const b = document.createElement('div'); // div, não button: o texto precisa ser selecionável
            b.className = 'opt'; b.dataset.letra = a.letra; b.setAttribute('role', 'button'); b.tabIndex = 0;
            const l = document.createElement('span'); l.className = 'l'; l.textContent = q.tipo === 'CE' ? '' : a.letra + ')';
            const t = document.createElement('span'); t.className = 'tx';
            const sl = document.createElement('span'); sl.className = 'selos';
            [['certeza', '✓', 'Tenho certeza que é esta'], ['acho', '?', 'Acho que é esta'], ['errada', '✗', 'Tenho certeza que está errada (tacha)']].forEach(([k, s, tit]) => {
                const x = document.createElement('button'); x.type = 'button'; x.dataset.selo = k; x.textContent = s; x.title = tit; x.setAttribute('aria-label', `${tit} (${a.letra})`);
                x.addEventListener('click', e => { e.stopPropagation(); selar(a.letra, k); });
                x.addEventListener('dblclick', e => e.stopPropagation());
                sl.append(x);
            });
            b.append(l, t, sl);
            b.addEventListener('click', () => { if (!temSelecao(b)) escolher(a.letra); });
            b.addEventListener('dblclick', () => tachar(a.letra));
            return b;
        }));
        pintarQuestao(q);
        pintarMeu(q);
        escolher(null, false);
        pintarSelos(q);
        pintarFavorita(q);
        pintarLacuna(q);
        pintarRegra(q);
        $('[data-motivo]').hidden = true;
        pintarCronQ();
        if (teste) {
            const m = marcadas.get(q.id);
            if (m?.r) { escolher(m.r, false); if (m.certeza) marcarCerteza(m.certeza); }
            pintarMapa();
        }
        $('[data-responder-box]').hidden = false;
        $('[data-retorno]').hidden = true;
        $('#quiz').scrollIntoView({ block: 'start', behavior: 'smooth' });
        const feita = feitas.get(q.id);
        if (feita) { respondida = true; $('[data-responder-box]').hidden = true; mostrarResultado(q, feita.letra, feita.r); }
        else preparar(q);
        if (fila[i + 1]) setTimeout(() => preparar(fila[i + 1]), 1500); // a próxima também, sem disputar com a atual
    }

    // Pede ao servidor para já gerar com o Gemini (grifos, porquê, corrigida, comentário) enquanto a
    // questão é lida. Não espera nem lê a resposta; uma vez por questão nesta página.
    const preparadas = new Set();
    function preparar(q) {
        if (!q?.preparar || preparadas.has(q.id)) return;
        preparadas.add(q.id);
        const corpo = new FormData(); corpo.append('_token', token);
        fetch(q.preparar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } })
            .then(r => r.ok ? r.json() : null)
            .then(d => { if (d?.situacao === 'ocupado') preparadas.delete(q.id); }) // servidor cheio: tenta de novo ao voltar nela
            .catch(() => preparadas.delete(q.id));
    }

    /** Quebra texto puro em parágrafos <p> para que o ajuste de espaçamento entre parágrafos funcione também nele. */
    function textoEmParagrafos(el, texto) {
        const partes = String(texto ?? '').split(/\n+/).map(p => p.trim()).filter(Boolean);
        el.classList.add('html');
        if (!partes.length) { el.textContent = ''; return; }
        el.replaceChildren(...partes.map(p => { const n = document.createElement('p'); n.textContent = p; return n; }));
    }

    /** Enunciado e textos das alternativas: o HTML editado (limpo no servidor) ou o texto do caderno. */
    function pintarQuestao(q) {
        const enun = $('[data-enun]');
        if (q.enunciado_html) { enun.classList.add('html'); enun.innerHTML = q.enunciado_html; }
        else textoEmParagrafos(enun, q.enunciado);
        if (q.tipo === 'ME') q.alternativas.forEach(a => {
            const t = $(`[data-opts] .opt[data-letra="${a.letra}"] .tx`);
            if (!t) return;
            if (a.html) { t.classList.add('html'); t.innerHTML = a.html; }
            else if (/\n/.test(a.texto ?? '')) textoEmParagrafos(t, a.texto);
            else { t.classList.remove('html'); t.textContent = a.texto; }
        });
        else $('[data-opts]').querySelectorAll('.opt').forEach(b => { b.querySelector('.tx').textContent = b.dataset.letra === 'C' ? 'Certo' : 'Errado'; });
        $('[data-q-editada]').hidden = !q.editada;
        pintarNotas(q, $('#quiz'));
    }

    // Edição da questão (enunciado e alternativas), com imagens dos anexos do material.
    const qed = {
        painel: $('[data-qed]'), enun: $('[data-qed-enun]'), alts: $('[data-qed-alts]'),
        arquivo: $('[data-qed-arquivo]'), restaurar: $('[data-qed-restaurar]'), alvo: null, aberto: false,
    };
    const paraEditar = (html, texto) => html ?? texto.split(/\n\s*\n/).filter(b => b.trim()).map(b => '<p>' + escapar(b.trim()).replace(/\n/g, '<br>') + '</p>').join('');
    function fecharEdicao() {
        qed.aberto = false;
        qed.painel.hidden = true;
        $('[data-enun]').hidden = false; $('[data-opts]').hidden = false; $('[data-q-editar]').hidden = false;
    }
    $('[data-q-editar]').addEventListener('click', () => {
        const q = fila[i];
        qed.enun.innerHTML = paraEditar(q.enunciado_html, q.enunciado);
        qed.alts.replaceChildren(...(q.tipo === 'ME' ? q.alternativas : []).map(a => {
            const linha = document.createElement('div'); linha.className = 'alt-ed';
            const l = document.createElement('span'); l.textContent = a.letra + ')';
            const c = document.createElement('div'); c.className = 'qed-campo'; c.contentEditable = 'true'; c.dataset.letra = a.letra;
            c.innerHTML = paraEditar(a.html, a.texto);
            linha.append(l, c);
            return linha;
        }));
        qed.restaurar.hidden = !q.editada;
        qed.painel.querySelectorAll('.qed-campo').forEach(c => ligarEditor(c, () => true));
        $('[data-enun]').hidden = true; $('[data-opts]').hidden = true; $('[data-q-editar]').hidden = true;
        qed.painel.hidden = false; qed.aberto = true; qed.alvo = qed.enun;
        qed.enun.focus();
    });
    qed.painel.addEventListener('focusin', e => { if (e.target.classList?.contains('qed-campo')) qed.alvo = e.target; });
    $('[data-qed-cancelar]').addEventListener('click', fecharEdicao);
    $('[data-qed-img]').addEventListener('click', () => qed.arquivo.click());
    qed.arquivo.addEventListener('change', () => { const alvo = qed.alvo ?? qed.enun; [...qed.arquivo.files].forEach(f => inserirImagem(f, alvo)); qed.arquivo.value = ''; });
    async function salvarQuestao(extra) {
        if (com.enviando) { alert('Espere a imagem terminar de enviar.'); return; }
        const q = fila[i];
        const corpo = new FormData();
        corpo.append('_method', 'PUT'); corpo.append('_token', token);
        if (extra) Object.entries(extra).forEach(([k, v]) => corpo.append(k, v));
        else {
            const comMark = el => { const c = el.cloneNode(true); marcaParaMark(c); return c.innerHTML; }; // marca-texto do navegador vira <mark>
            corpo.append('enunciado', comMark(qed.enun));
            qed.alts.querySelectorAll('.qed-campo').forEach(c => corpo.append(`alternativas[${c.dataset.letra}]`, comMark(c)));
        }
        const resp = await fetch(q.editar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
        const d = await resp.json().catch(() => ({}));
        if (!resp.ok) { alert(Object.values(d.errors ?? {})[0]?.[0] ?? 'Não consegui salvar a questão.'); return; }
        Object.assign(q, { enunciado: d.enunciado, enunciado_html: d.enunciado_html, alternativas: d.alternativas, editada: d.editada });
        fecharEdicao();
        pintarQuestao(q);
    }
    $('[data-qed-salvar]').addEventListener('click', () => salvarQuestao());
    qed.restaurar.addEventListener('click', () => { if (confirm('Desfazer suas edições e voltar ao texto do caderno?')) salvarQuestao({ restaurar: 1 }); });

    // Escolher a alternativa não responde: só o botão Responder (ou Enter) envia a escolhida.
    let escolhida = null;
    const opt = l => $(`[data-opts] .opt[data-letra="${l}"]`);
    function escolher(letra, gravar = true) {
        if (respondida) return;
        if (letra && regraTrava()) { chamarRegra(); return; }
        if (teste && gravar && letra === escolhida) letra = null; // no teste, clicar de novo desmarca (fica em branco)
        escolhida = letra;
        document.querySelectorAll('[data-opts] .opt').forEach(b => b.classList.toggle('escolhida', b.dataset.letra === letra));
        $('[data-responder]').disabled = !teste && !letra;
        if (teste && gravar) {
            const q = fila[i];
            const m = marcadas.get(q.id) ?? { r: null, certeza: null, seg: 0 };
            m.r = letra; m.certeza = letra ? certeza : null;
            marcadas.set(q.id, m);
            sujo = true;
            pintarMapa(); placar();
        }
    }
    /** Tacha (ou destacha) a alternativa que parece errada; tachar a escolhida tira a escolha. */
    function tachar(letra) {
        if (respondida) return;
        const b = opt(letra);
        if (!b) return;
        b.classList.toggle('tachada');
        if (b.classList.contains('tachada') && escolhida === letra) escolher(null);
        const s = selosDe(fila[i]);
        if (b.classList.contains('tachada')) s[letra] = 'errada'; else if (s[letra] === 'errada') delete s[letra];
        pintarSelos(fila[i]); anotarSelos();
        getSelection()?.removeAllRanges();
    }
    $('[data-responder]').addEventListener('click', () => { if (teste) avancarTeste(); else if (escolhida) responder(escolhida); });

    // Marcador rápido: selecionar texto do enunciado, de uma alternativa ou do comentário mostra B/U/🖍;
    // aplica sem abrir o editor e salva sozinho (questão ou comentário).
    const marc = { barra: $('[data-marcador]'), status: $('[data-m-status]'), alvo: null, range: null, timer: null };
    const ALVOS = '.enun, .opt .tx, .com-corpo';
    function temSelecao(dentro) {
        const sel = getSelection();
        return !!sel && !sel.isCollapsed && sel.rangeCount > 0 && dentro.contains(sel.getRangeAt(0).commonAncestorContainer);
    }
    function alvoDaSelecao() {
        const sel = getSelection();
        if (!sel || sel.isCollapsed || !sel.rangeCount || !sel.toString().trim()) return null;
        const rg = sel.getRangeAt(0);
        const no = rg.commonAncestorContainer.nodeType === 1 ? rg.commonAncestorContainer : rg.commonAncestorContainer.parentElement;
        const alvo = no?.closest(ALVOS);
        if (!alvo || !$('#quiz').contains(alvo) || alvo.isContentEditable || qed.aberto) return null;
        if (alvo.matches('.opt .tx') && fila[i].tipo !== 'ME') return null; // "Certo"/"Errado" não se edita
        if (alvo.matches('.com-corpo') && !com.html && !com.original) return null;
        return alvo;
    }
    function avaliarSelecao() {
        clearTimeout(marc.timer);
        marc.timer = setTimeout(() => { // espera o duplo clique (tachar) decidir
            const alvo = alvoDaSelecao();
            if (!alvo) { marc.barra.hidden = true; return; }
            marc.alvo = alvo; marc.range = getSelection().getRangeAt(0).cloneRange();
            const r = marc.range.getBoundingClientRect();
            marc.barra.hidden = false;
            // No toque, o menu do sistema (copiar, selecionar tudo, pesquisar…) abre colado no trecho e
            // cobria o nosso: lá a barra fica presa no rodapé da tela (CSS .marcador.no-rodape).
            marc.barra.classList.toggle('no-rodape', toque.matches);
            if (toque.matches) { marc.barra.style.left = marc.barra.style.top = ''; return; }
            const w = marc.barra.offsetWidth, h = marc.barra.offsetHeight;
            marc.barra.style.left = Math.max(8, Math.min(innerWidth - w - 8, r.left + r.width / 2 - w / 2)) + 'px';
            marc.barra.style.top = (r.top > h + 12 ? r.top - h - 8 : r.bottom + 8) + 'px';
        }, 260);
    }
    const toque = matchMedia('(pointer: coarse)');
    document.addEventListener('mouseup', e => { if (!marc.barra.contains(e.target)) avaliarSelecao(); });
    document.addEventListener('keyup', e => { if (e.shiftKey || e.key.startsWith('Arrow')) avaliarSelecao(); });
    // No tablet a seleção vem do toque longo e das alças, que não soltam "mouseup".
    document.addEventListener('selectionchange', () => { if (toque.matches) avaliarSelecao(); });
    document.addEventListener('scroll', () => { if (!toque.matches) marc.barra.hidden = true; }, true);
    marc.barra.addEventListener('mousedown', e => e.preventDefault()); // não perde a seleção
    marc.barra.addEventListener('pointerdown', e => { if (e.pointerType !== 'mouse') e.preventDefault(); });
    marc.barra.querySelectorAll('[data-m]').forEach(b => b.addEventListener('click', () => aplicarMarca(b.dataset.m)));

    async function aplicarMarca(cmd) {
        const alvo = marc.alvo;
        if (!alvo || !marc.range) return;
        const sel = getSelection();
        if (cmd === 'limpar') tirarDoTrecho(marc.range, 'b, strong, u, mark:not(.errado):not([data-nota]), span[style]');
        else if (cmd === 'hiliteColor' && tudoMarcado(marc.range)) tirarDoTrecho(marc.range, 'mark:not(.errado):not([data-nota]), span[style*="background"]');
        else {
            // inputmode=none: o trecho vira editável só por um instante (o execCommand exige); sem isso o
            // Windows acha que vai digitar e pisca o botão de ditado por voz (Win+H) ao lado.
            alvo.inputMode = 'none';
            alvo.contentEditable = 'true';
            sel.removeAllRanges(); sel.addRange(marc.range);
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(cmd, false, cmd === 'hiliteColor' ? '#fff3a3' : null);
            alvo.removeAttribute('contenteditable');
            alvo.removeAttribute('inputmode');
        }
        marcaParaMark(alvo);
        alvo.normalize();
        sel.removeAllRanges();
        marc.barra.hidden = true; marc.alvo = null;
        await salvarMarcas(alvo);
    }
    // Nota num trecho: 🎤 na caixa marca o trecho (<mark data-nota="id">, salvo no HTML da questão ou do
    // comentário) e abre a nota já gravando (modal de nota-ponto.js, via questao-notas.js). A nota em si
    // fica em material_questoes.notas; o ícone no fim do trecho abre de novo. Vazia, o trecho volta ao normal.
    const questaoDe = no => (no.closest('.com-corpo') && com.q) ? com.q : fila[i];
    function pintarNotas(q, raiz) {
        raiz.querySelectorAll('.nq-ico').forEach(x => x.remove());
        const ultimas = new Map();
        raiz.querySelectorAll('mark[data-nota]').forEach(m => ultimas.set(m.dataset.nota, m));
        ultimas.forEach((m, id) => {
            const d = q.notas?.[id];
            const ico = document.createElement('span');
            ico.className = 'nq-ico' + (d && !(d.texto ?? '').trim() && (d.audios ?? []).length ? ' falada' : '');
            ico.dataset.notaAbrir = id; ico.contentEditable = 'false';
            ico.setAttribute('role', 'button'); ico.tabIndex = 0;
            ico.title = d ? (window.notaQuestao?.dica(d) ?? 'Nota') : 'Nota (vazia)';
            m.after(ico);
        });
    }
    /** Envolve cada pedaço de texto do trecho num <mark data-nota> (sem deixar o trecho editável). */
    function envolverComNota(rg, id) {
        const raiz = rg.commonAncestorContainer.nodeType === 1 ? rg.commonAncestorContainer : rg.commonAncestorContainer.parentElement;
        const andar = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT);
        const nos = [];
        for (let n = andar.currentNode.nodeType === 3 ? andar.currentNode : andar.nextNode(); n; n = andar.nextNode()) {
            if (rg.intersectsNode(n) && n.textContent.trim() && !n.parentElement.closest('mark[data-nota]')) nos.push(n);
        }
        let algum = false;
        for (let n of nos) {
            const ini = n === rg.startContainer ? rg.startOffset : 0;
            const fim = n === rg.endContainer ? rg.endOffset : n.length;
            if (fim <= ini || !n.textContent.slice(ini, fim).trim()) continue;
            if (fim < n.length) n.splitText(fim);
            if (ini > 0) n = n.splitText(ini);
            const m = document.createElement('mark');
            m.dataset.nota = id;
            n.replaceWith(m); m.append(n);
            algum = true;
        }
        return algum;
    }
    function tirarNotaDoTexto(id) {
        const raizes = new Set();
        document.querySelectorAll(`#quiz mark[data-nota="${id}"]`).forEach(m => { raizes.add(m.closest(ALVOS)); m.replaceWith(...m.childNodes); });
        document.querySelectorAll(`#quiz [data-nota-abrir="${id}"]`).forEach(x => x.remove());
        raizes.forEach(r => r?.normalize());
        return [...raizes].filter(Boolean);
    }
    function abrirNotaQ(q, id, alvo, falar = false, marcando = null) {
        if (!window.notaQuestao) { alert('A nota ainda está carregando. Tente de novo.'); return; }
        const trecho = [...document.querySelectorAll(`#quiz mark[data-nota="${id}"]`)].map(m => m.textContent).join(' ').replace(/\s+/g, ' ').trim();
        const enviar = async dados => {
            const corpo = JSON.stringify({ texto: dados.texto ?? '', tracos: dados.tracos ?? [], altura: dados.altura ?? 420, audios: dados.audios ?? [] });
            try {
                const resp = await fetch(q.nota_url.replace('__id__', id), { method: 'PUT', body: corpo, headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token } });
                if (!resp.ok) return null;
                return (await resp.json()).nota ?? false;
            } catch (err) { return null; }
        };
        window.notaQuestao.abrir({
            dados: q.notas?.[id] ?? {}, falar,
            contexto: { questao_id: q.id, trecho: trecho ? 'Trecho marcado na questão: ' + trecho : '' },
            titulo: q.notas?.[id] ? 'Nota' : 'Nova nota',
            onde: trecho ? `“${trecho.length > 80 ? trecho.slice(0, 80) + '…' : trecho}”` : '',
            aoSalvar: async dados => {
                const r = await enviar(dados);
                if (r === null) return false;
                q.notas = { ...(q.notas ?? {}), [id]: r };
                if (alvo.isConnected) pintarNotas(q, alvo.closest('.com-corpo') ? com.corpo : $('#quiz'));
                return true;
            },
            aoApagar: async () => {
                if ((await enviar({})) === null) return false;
                if (q.notas) delete q.notas[id];
                await marcando; // o trecho recém-marcado termina de salvar antes de desmarcar
                for (const r of tirarNotaDoTexto(id)) await salvarMarcas(r);
                return true;
            },
        });
    }
    marc.barra.querySelector('[data-nota-falar]').addEventListener('click', async () => {
        const alvo = marc.alvo, rg = marc.range;
        if (!alvo || !rg) return;
        const q = questaoDe(alvo);
        const ja = (rg.startContainer.nodeType === 1 ? rg.startContainer : rg.startContainer.parentElement).closest('mark[data-nota]');
        getSelection().removeAllRanges();
        marc.barra.hidden = true; marc.alvo = null;
        if (ja) { abrirNotaQ(q, ja.dataset.nota, alvo, true); return; } // o trecho já tem nota: grava nela
        const id = 'n' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
        if (!envolverComNota(rg, id)) return;
        alvo.normalize();
        pintarNotas(q, alvo.closest('.com-corpo') ? com.corpo : $('#quiz'));
        const salvando = salvarMarcas(alvo);
        abrirNotaQ(q, id, alvo, true, salvando);
    });
    // Ícone no fim do trecho: abre a nota (antes que o clique escolha a alternativa).
    const abrirPeloIcone = e => {
        const ico = e.target.closest?.('[data-nota-abrir]');
        if (!ico) return;
        e.preventDefault(); e.stopPropagation();
        if (e.type === 'click' || e.key === 'Enter' || e.key === ' ') abrirNotaQ(questaoDe(ico), ico.dataset.notaAbrir, ico.closest(ALVOS) ?? ico);
    };
    document.addEventListener('click', abrirPeloIcone, true);
    document.addEventListener('mousedown', e => { if (e.target.closest?.('[data-nota-abrir]')) { e.preventDefault(); e.stopPropagation(); } }, true);
    document.addEventListener('keydown', e => { if (e.target.closest?.('[data-nota-abrir]') && (e.key === 'Enter' || e.key === ' ')) abrirPeloIcone(e); }, true);

    /** Todo o texto selecionado já está com marca-texto? (aí o 🖍 tira em vez de pôr) */
    function tudoMarcado(rg) {
        const raiz = rg.commonAncestorContainer.nodeType === 1 ? rg.commonAncestorContainer : rg.commonAncestorContainer.parentElement;
        const andar = document.createTreeWalker(raiz, NodeFilter.SHOW_TEXT);
        let algum = false;
        for (let n = andar.currentNode.nodeType === 3 ? andar.currentNode : andar.nextNode(); n; n = andar.nextNode()) {
            if (!rg.intersectsNode(n) || !n.textContent.trim()) continue;
            if (n === rg.endContainer && rg.endOffset === 0) continue;
            if (n === rg.startContainer && rg.startOffset >= n.length) continue;
            if (!n.parentElement.closest('mark:not(.errado):not([data-nota]), span[style*="background"]')) return false;
            algum = true;
        }
        return algum;
    }
    /**
     * Tira do trecho selecionado as tags que casam com o seletor, só na parte selecionada: a tag é
     * partida em antes / meio (sem a tag) / depois. Marcadores vazios guardam as pontas da seleção.
     */
    function tirarDoTrecho(rg, seletor) {
        const raiz = rg.commonAncestorContainer.nodeType === 1 ? rg.commonAncestorContainer : rg.commonAncestorContainer.parentElement;
        const dentro = [...(raiz.closest(ALVOS) ?? raiz).querySelectorAll(seletor)].filter(m => rg.intersectsNode(m));
        const externos = dentro.filter(m => !dentro.some(o => o !== m && o.contains(m)));
        const fim = document.createElement('span'), ini = document.createElement('span');
        const rFim = rg.cloneRange(); rFim.collapse(false); rFim.insertNode(fim);
        const rIni = rg.cloneRange(); rIni.collapse(true); rIni.insertNode(ini);
        for (const m of externos) {
            const meio = document.createRange(); meio.selectNodeContents(m);
            if (m.contains(ini)) meio.setStartAfter(ini);
            if (m.contains(fim)) meio.setEndBefore(fim);
            const cauda = document.createRange(); cauda.setStart(meio.endContainer, meio.endOffset); cauda.setEnd(m, m.childNodes.length);
            const depois = m.cloneNode(false); depois.append(cauda.extractContents());
            const solto = meio.extractContents();
            solto.querySelectorAll(seletor).forEach(x => x.replaceWith(...x.childNodes));
            m.after(solto, depois);
            [m, depois].forEach(x => { if (!x.textContent && !x.querySelector('img')) x.replaceWith(...x.childNodes); });
        }
        ini.remove(); fim.remove();
    }
    /** O marca-texto do navegador vira <span style="background">: troca por <mark> (o que o servidor guarda). */
    function marcaParaMark(el) {
        el.querySelectorAll('span[style*="background"]').forEach(sp => {
            const m = document.createElement('mark');
            m.append(...sp.childNodes); sp.replaceWith(m);
        });
        // Marcas encostadas viram uma só (ex.: marcou de novo um pedaço ao lado).
        el.querySelectorAll('mark:not(.errado):not([data-nota])').forEach(m => {
            const prox = m.nextSibling;
            if (prox?.nodeName === 'MARK' && !prox.classList.contains('errado') && !prox.dataset.nota) { prox.prepend(...m.childNodes); m.remove(); }
        });
    }
    /** HTML do elemento para salvar: sem os grifos de erro e, se ainda era texto puro, com as quebras de linha. */
    function htmlParaSalvar(el, eraTexto) {
        const c = el.cloneNode(true);
        c.querySelectorAll('mark.errado').forEach(m => m.replaceWith(...m.childNodes));
        c.querySelectorAll('.nq-ico').forEach(x => x.remove());
        c.normalize();
        return eraTexto ? c.innerHTML.replace(/\n/g, '<br>') : c.innerHTML;
    }
    async function salvarMarcas(alvo) {
        marc.status.hidden = false;
        try {
            const corpo = new FormData(); corpo.append('_method', 'PUT'); corpo.append('_token', token);
            if (alvo.matches('.com-corpo')) {
                corpo.append('html', htmlParaSalvar(com.corpo, false));
                const resp = await fetch(com.q.comentario, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
                if (!resp.ok) throw new Error(resp.status);
                const d = await resp.json();
                com.html = d.html; com.fonte.textContent = rotuloFonte(d.fonte, d.origem);
                return;
            }
            const q = fila[i];
            corpo.append('enunciado', htmlParaSalvar($('[data-enun]'), !q.enunciado_html));
            if (q.tipo === 'ME') q.alternativas.forEach(a => { const t = $(`[data-opts] .opt[data-letra="${a.letra}"] .tx`); if (t) corpo.append(`alternativas[${a.letra}]`, htmlParaSalvar(t, !a.html)); });
            const resp = await fetch(q.editar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error(resp.status);
            const d = await resp.json();
            // Guarda o novo HTML sem repintar: a tela já mostra a marca (e os grifos de erro continuam).
            Object.assign(q, { enunciado: d.enunciado, enunciado_html: d.enunciado_html, alternativas: d.alternativas, editada: d.editada });
            $('[data-q-editada]').hidden = !q.editada;
        } catch (err) {
            alert('Não consegui salvar a marcação.');
        } finally { marc.status.hidden = true; }
    }

    async function responder(letra) {
        if (teste) return avancarTeste();
        if (respondida || !letra) return;
        respondida = true;
        $('[data-responder-box]').hidden = true;
        const q = fila[i];
        const corpo = new FormData(); corpo.append('resposta', letra); corpo.append('certeza', certeza); corpo.append('_token', token);
        if (rodada) corpo.append('rodada', rodada.id);
        const sel = selosDe(q);
        if (Object.keys(sel).length) corpo.append('selos', JSON.stringify(sel));
        corpo.append('tempo', String(segQ.get(q.id) ?? 0));
        if (regras.get(q.id)) corpo.append('regra', regras.get(q.id));
        parados.add(q.id); pintarCronQ();
        const resp = await fetch(q.url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json', 'X-Aparelho': aparelho } });
        if (!resp.ok) { respondida = false; parados.delete(q.id); $('[data-responder-box]').hidden = false; alert('Não consegui registrar a resposta. Recarregue a página.'); return; }
        const r = await resp.json();
        feitas.set(q.id, { letra, r, selos: sel });
        if (fila[i] !== q) return; // navegou enquanto registrava: o resultado aparece quando voltar
        mostrarResultado(q, letra, r);
    }

    function mostrarResultado(q, letra, r) {
        if (r.regra && !regras.has(q.id)) regras.set(q.id, r.regra);
        pintarRegra(q);
        document.querySelectorAll('.opt').forEach(b => {
            b.classList.add('travada'); b.classList.remove('escolhida');
            if (b.dataset.letra === r.gabarito) b.classList.add('certa');
            else if (b.dataset.letra === letra) b.classList.add('marcada-errada');
        });
        const res = $('[data-res]');
        const nome = x => q.tipo === 'CE' ? (x === 'C' ? 'Certo' : 'Errado') : x;
        res.className = 'res';
        void res.offsetWidth; // reinicia a animação de entrada
        res.className = 'res ' + (r.acertou ? 'ok' : 'no');
        const quando = r.onde ? `No ${r.onde}${r.quando ? ' em ' + r.quando : ''}: ` : '';
        res.textContent = quando
            ? `${quando}${r.acertou ? 'acertou' : 'errou'}${letra && !r.acertou ? ` (marcou ${nome(letra)})` : ''}. Gabarito: ${nome(r.gabarito)}.`
            : r.acertou ? `Acertou! Gabarito: ${nome(r.gabarito)}` : `Errou. Você marcou ${nome(letra)}; o gabarito é ${nome(r.gabarito)}.`;
        $('[data-porque]').hidden = true;
        pintarMotivo(r);
        $('[data-caixa]').textContent = r.caixa ?? '';
        $('[data-caixa]').hidden = !r.caixa;
        placar();
        $('[data-retorno]').hidden = false;
        $('[data-prox]').textContent = i + 1 < fila.length ? 'Próxima →' : 'Ver resultado';
        // Modo "explicar primeiro": comentário, grifos e resumo só depois de escrever a explicação.
        if (rodada?.explicar && r.explicacao_url && !r.explicacao && !r.liberada) return pedirExplicacao(q, letra, r, nome);
        revelar(q, letra, r);
        $('[data-prox]').focus({ preventScroll: true });
    }

    function revelar(q, letra, r) {
        $('[data-explicar]').hidden = true;
        $('[data-minha-exp]').hidden = !r.explicacao;
        $('[data-minha-exp-txt]').textContent = r.explicacao ?? '';
        grifarErros(q, letra, r.acertou);
        const ponto = $('[data-ponto]');
        ponto.innerHTML = '';
        r.ponto = r.pontos?.[0] ?? null;
        if (r.pontos?.length) {
            // HTML gerado no servidor a partir do resumo (Markdown escapado).
            ponto.innerHTML = r.pontos.map(p => `<div class="ponto-card"><div class="bloco"><span>Ponto</span><div><a href="${p.url}">${escapar(p.titulo)}</a>${p.etiqueta ? `<span class="etq">${escapar(p.etiqueta)}</span>` : ''}</div></div>`
                + (p.armadilha ? `<div class="bloco armadilha"><span>Onde caio</span><div>${p.armadilha}</div></div>` : '')
                + (p.regra ? `<div class="bloco regra"><span>Regra certa</span><div>${p.regra}</div></div>` : '')
                + (p.macete ? `<div class="bloco"><span>Macete</span><div>${p.macete}</div></div>` : '')
                + (p.base_legal ? `<div class="bloco"><span>Base legal</span><div>${p.base_legal}</div></div>` : '') + '</div>').join('');
        }
        if (r.livro) {
            ponto.insertAdjacentHTML('beforeend', `<div class="bloco"><span>No resumo</span><div><a href="${r.livro}">Ver o capítulo deste assunto</a></div></div>`);
        }
        mostrarComentario(q, r);
    }

    // ---- Regra primeiro: as alternativas só destravam depois de escrever a regra/conceito ----
    let regraModo = false;
    try { regraModo = localStorage.getItem('refazer-regra-primeiro') === '1'; } catch (err) { /* sem armazenamento */ }
    const regras = new Map(); // id da questão → regra escrita (vai junto com a resposta)
    const regraTrava = () => regraModo && !teste && !respondida && !regras.get(fila[i]?.id);
    function pintarRegra(q) {
        const box = $('[data-regra-box]'), btn = $('[data-regra-modo]');
        btn.hidden = !!teste;
        btn.setAttribute('aria-pressed', String(regraModo));
        const dita = regras.get(q.id) ?? '';
        box.hidden = !!teste || (!regraModo && !dita) || (respondida && !dita);
        box.classList.toggle('dita', !!dita);
        $('[data-regra-edit]').hidden = !!dita;
        $('[data-regra-dita]').hidden = !dita;
        $('[data-regra-dita-txt]').textContent = dita;
        $('[data-regra-mudar]').hidden = respondida;
        if (!dita) $('[data-regra-txt]').value = '';
        $('#quiz').classList.toggle('regra-travado', regraTrava());
    }
    function chamarRegra() {
        const box = $('[data-regra-box]');
        box.classList.remove('chamar'); void box.offsetWidth; box.classList.add('chamar');
        $('[data-regra-txt]').focus({ preventScroll: true });
    }
    function liberarRegra() {
        const q = fila[i], txt = $('[data-regra-txt]'), v = txt.value.trim();
        if (!v) { chamarRegra(); return; }
        regras.set(q.id, v);
        pintarRegra(q);
    }
    $('[data-regra-ok]').addEventListener('click', liberarRegra);
    $('[data-regra-txt]').addEventListener('keydown', ev => { if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); liberarRegra(); } });
    $('[data-regra-mudar]').addEventListener('click', () => {
        const q = fila[i], v = regras.get(q.id) ?? '';
        regras.delete(q.id);
        if (escolhida) escolher(null, false);
        pintarRegra(q);
        $('[data-regra-txt]').value = v; $('[data-regra-txt]').focus();
    });
    $('[data-regra-modo]').addEventListener('click', () => {
        regraModo = !regraModo;
        try { localStorage.setItem('refazer-regra-primeiro', regraModo ? '1' : '0'); } catch (err) { /* sem armazenamento */ }
        if (regraModo && escolhida && !regras.get(fila[i].id)) escolher(null, false);
        pintarRegra(fila[i]);
        if (regraTrava()) chamarRegra();
    });

    let explicando = null; // {q, letra, r} esperando a explicação
    function pedirExplicacao(q, letra, r, nome) {
        explicando = { q, letra, r };
        $('[data-ponto]').innerHTML = '';
        $('[data-minha-exp]').hidden = true;
        com.box.hidden = true;
        $('[data-explicar-gab]').textContent = nome(r.gabarito);
        const txt = $('[data-explicar-txt]');
        txt.value = ''; txt.disabled = false;
        $('[data-explicar]').hidden = false;
        txt.focus({ preventScroll: true });
    }
    async function liberarComentario(comTexto) {
        const e = explicando; if (!e) return;
        const txt = $('[data-explicar-txt]'), texto = comTexto ? txt.value.trim() : '';
        if (comTexto && !texto) { txt.focus(); return; }
        txt.disabled = true;
        if (texto) {
            const corpo = new FormData(); corpo.append('_token', token); corpo.append('explicacao', texto);
            try {
                const resp = await fetch(e.r.explicacao_url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
                if (!resp.ok) throw new Error();
                e.r.explicacao = (await resp.json()).explicacao;
            } catch (err) { txt.disabled = false; alert('Não consegui salvar a explicação.'); return; }
        }
        e.r.liberada = true;
        explicando = null;
        if (fila[i] !== e.q) return;
        revelar(e.q, e.letra, e.r);
        $('[data-prox]').focus({ preventScroll: true });
    }
    $('[data-explicar-ok]').addEventListener('click', () => liberarComentario(true));
    $('[data-explicar-nao]').addEventListener('click', () => liberarComentario(false));
    $('[data-explicar-txt]').addEventListener('keydown', ev => { if (ev.key === 'Enter' && (ev.ctrlKey || ev.metaKey)) { ev.preventDefault(); liberarComentario(true); } });

    // Depois de responder: grifa em vermelho o que torna cada alternativa errada e explica, uma a uma,
    // por que está errada e como ficaria certa (gerado uma vez pelo Gemini e guardado na questão). Em
    // Certo/Errado, o grifo e a explicação são do próprio item. A marcada (no erro) vem primeiro.
    async function grifarErros(q, letra, acertou) {
        const box = $('[data-porque]');
        box.className = 'porque carregando'; box.textContent = 'Analisando as alternativas erradas…'; box.hidden = false;
        let t = null;
        try {
            const resp = await fetch(q.trechos, { headers: { 'Accept': 'application/json' } });
            t = resp.ok ? (await resp.json()).trechos : null;
        } catch (err) { /* sem rede: fica sem grifo */ }
        if (fila[i] !== q) return; // já passou para a próxima
        if (!t) { box.hidden = true; return; }
        if (q.tipo === 'CE') {
            if (t.enunciado) grifar($('[data-enun]'), t.enunciado);
        } else {
            document.querySelectorAll('.opt').forEach(b => { if (t[b.dataset.letra]) grifar(b.querySelector('.tx'), t[b.dataset.letra]); });
        }
        box.className = 'porque';
        box.replaceChildren();
        const el = (tag, cls, ...filhos) => { const e = document.createElement(tag); if (cls) e.className = cls; e.append(...filhos); return e; };
        const chaves = q.tipo === 'CE' ? ['enunciado'] : Object.keys(t).sort((x, y) => (x === letra ? -1 : y === letra ? 1 : x.localeCompare(y)));
        const itens = chaves.map(k => [k, t[k]]).filter(([, v]) => v && (v.motivo || v.corrigida));
        if (itens.length) {
            box.append(el('div', 'pq-tit', q.tipo === 'CE' ? 'Por que o item está errado' : (acertou ? 'Por que as outras estão erradas' : 'Por que as alternativas estão erradas')));
            itens.forEach(([k, v]) => {
                const card = el('div', 'pq-alt' + (!acertou && (k === letra || q.tipo === 'CE') ? ' marcada' : ''));
                const motivo = el('div', '');
                if (q.tipo !== 'CE') motivo.append(el('span', 'pq-letra', k + ')'));
                motivo.append(v.motivo || '');
                card.append(motivo);
                if (v.corrigida) card.append(el('div', 'pq-corr', el('b', '', 'Corrigida:'), el('span', '', v.corrigida)));
                box.append(card);
            });
        }
        box.hidden = !box.childElementCount;
    }

    // Comentário da questão: o editado/gerado (HTML limpo no servidor) ou o texto do caderno. Sem
    // comentário de professor, o Gemini escreve um (uma vez; fica salvo). Editável, com imagens.
    const com = {
        box: $('[data-com-box]'), corpo: $('[data-com]'), fonte: $('[data-com-fonte]'),
        ver: $('[data-com-ver]'), edit: $('[data-com-edit]'), gerar: $('[data-com-gerar]'),
        arquivo: $('[data-com-arquivo]'), q: null, original: '', html: null, enviando: 0,
    };
    const FONTES = { gemini: '· gerado pelo Gemini', aluno: '· editado por você' };
    // Com a origem (API do Gemini · modelo · chave, OpenRouter · modelo, Antigravity · lote), ela substitui o "gerado pelo Gemini".
    const rotuloFonte = (f, origem) => f === 'gemini' && origem ? '· gerado via ' + origem : (FONTES[f] ?? (com.original ? '· do caderno' : ''));
    function pintarComentario() {
        com.corpo.contentEditable = 'false';
        com.corpo.classList.remove('carregando');
        com.edit.hidden = true; com.ver.hidden = false;
        if (com.html) com.corpo.innerHTML = com.html; // limpo no servidor (HtmlComentario)
        else if (com.original) textoEmParagrafos(com.corpo, com.original);
        else com.corpo.replaceChildren(Object.assign(document.createElement('span'), { className: 'muted', textContent: 'Sem comentário. Clique em Editar para escrever o seu.' }));
        if (com.q) pintarNotas(com.q, com.corpo);
    }
    function mostrarComentario(q, r) {
        com.q = q; com.original = r.comentario ?? ''; com.html = r.comentario_html ?? null;
        com.fonte.textContent = rotuloFonte(r.comentario_fonte, r.comentario_origem);
        com.box.hidden = false;
        com.box.open = !r.ponto || !!r.gerar_comentario;
        com.gerar.hidden = true;
        sug.box.hidden = true; sug.corpo.replaceChildren(); sug.trocar.hidden = true;
        sug.pedir.disabled = false; sug.pedir.textContent = '✨ Comentário do Gemini';
        pintarComentario();
        if (r.gerar_comentario) gerarComentario(q);
    }
    // Comentário do Gemini a pedido (mesmo com comentário de professor): aparece abaixo, sem salvar;
    // "Substituir" troca o comentário da questão por ele.
    const sug = { pedir: $('[data-com-sugerir]'), trocar: $('[data-com-substituir]'), box: $('[data-com-sugestao]'), corpo: $('[data-com-sugestao-corpo]') };
    async function enviarGemini(q, metodo) {
        const corpo = new FormData(); corpo.append('_token', token);
        if (metodo === 'PUT') corpo.append('_method', 'PUT');
        try {
            const resp = await fetch(q.comentario + '/gemini', { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            return resp.ok ? await resp.json() : null;
        } catch (err) { return null; }
    }
    sug.pedir.addEventListener('click', async () => {
        const q = com.q; if (!q) return;
        sug.pedir.disabled = true; sug.pedir.textContent = '✨ Gerando…'; sug.trocar.hidden = true;
        const d = await enviarGemini(q, 'POST');
        if (com.q !== q) return; // já passou para outra questão
        sug.pedir.disabled = false; sug.pedir.textContent = '✨ Gerar de novo';
        if (!d?.html) { alert('Não consegui gerar o comentário do Gemini agora.'); return; }
        sug.corpo.innerHTML = d.html; // limpo no servidor (HtmlComentario)
        if (d.origem) sug.corpo.append(Object.assign(document.createElement('p'), { className: 'muted small', textContent: 'Gerado via ' + d.origem }));
        sug.box.hidden = false; sug.trocar.hidden = false;
        com.box.open = true;
    });
    sug.trocar.addEventListener('click', async () => {
        const q = com.q; if (!q) return;
        if (!confirm('Trocar o comentário desta questão pelo do Gemini? (Editar e apagar tudo volta ao do caderno.)')) return;
        sug.trocar.disabled = true;
        const d = await enviarGemini(q, 'PUT');
        sug.trocar.disabled = false;
        if (com.q !== q) return;
        if (!d?.html) { alert('Não consegui substituir o comentário.'); return; }
        com.html = d.html; com.fonte.textContent = rotuloFonte(d.fonte, d.origem);
        sug.box.hidden = true; sug.trocar.hidden = true; sug.pedir.textContent = '✨ Comentário do Gemini';
        pintarComentario();
    });
    async function gerarComentario(q) {
        com.ver.hidden = true;
        com.corpo.classList.add('carregando');
        com.corpo.textContent = 'O caderno não trouxe comentário de professor: pedindo um ao Gemini…';
        let d = null;
        try { const resp = await fetch(q.comentario, { headers: { 'Accept': 'application/json' } }); d = resp.ok ? await resp.json() : null; } catch (err) { /* sem rede */ }
        if (com.q !== q || com.corpo.contentEditable === 'true') return; // já passou para a próxima ou começou a editar
        if (d?.html) { com.html = d.html; com.fonte.textContent = rotuloFonte(d.fonte, d.origem); pintarComentario(); return; }
        pintarComentario();
        com.gerar.hidden = false;
        com.corpo.insertAdjacentHTML('beforeend', '<p class="muted small">Não consegui gerar o comentário agora.</p>');
    }
    com.gerar.addEventListener('click', () => gerarComentario(com.q));
    $('[data-com-editar]').addEventListener('click', () => {
        if (!com.html) {
            // Começa do texto do caderno, em parágrafos.
            com.corpo.replaceChildren(...com.original.split(/\n\s*\n/).filter(b => b.trim()).map(b => {
                const p = document.createElement('p');
                b.trim().split('\n').forEach((l, k) => { if (k) p.append(document.createElement('br')); p.append(l); });
                return p;
            }));
        }
        com.corpo.contentEditable = 'true';
        com.ver.hidden = true; com.edit.hidden = false;
        com.corpo.focus();
    });
    $('[data-com-cancelar]').addEventListener('click', pintarComentario);
    $('[data-com-salvar]').addEventListener('click', async () => {
        if (com.enviando) { alert('Espere a imagem terminar de enviar.'); return; }
        const corpo = new FormData();
        corpo.append('_method', 'PUT'); corpo.append('_token', token);
        const limpo = com.corpo.cloneNode(true); limpo.querySelectorAll('.nq-ico').forEach(x => x.remove()); marcaParaMark(limpo); corpo.append('html', limpo.innerHTML);
        const resp = await fetch(com.q.comentario, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
        if (!resp.ok) { alert('Não consegui salvar o comentário.'); return; }
        const d = await resp.json();
        com.html = d.html; com.fonte.textContent = rotuloFonte(d.fonte, d.origem);
        pintarComentario();
    });
    // Barras de formatação (comentário e questão): agem no campo editável com o cursor.
    document.querySelectorAll('[data-cmd]').forEach(b => b.addEventListener('mousedown', e => {
        e.preventDefault(); // não tira o foco do texto
        document.execCommand(b.dataset.cmd, false, b.dataset.cmd === 'hiliteColor' ? '#fff3a3' : null);
    }));
    $('[data-com-img]').addEventListener('click', () => com.arquivo.click());
    com.arquivo.addEventListener('change', () => { [...com.arquivo.files].forEach(f => inserirImagem(f, com.corpo)); com.arquivo.value = ''; });
    /** Colar/arrastar imagem (vira anexo) e colar texto sem a formatação de fora, enquanto ativo() for verdade. */
    function ligarEditor(el, ativo) {
        if (el.dataset.ligado) return;
        el.dataset.ligado = '1';
        el.addEventListener('paste', e => {
            if (!ativo()) return;
            const imgs = [...(e.clipboardData?.files ?? [])].filter(f => f.type.startsWith('image/'));
            if (imgs.length) { e.preventDefault(); imgs.forEach(f => inserirImagem(f, el)); return; }
            const txt = e.clipboardData?.getData('text/plain'); // o servidor limparia de todo jeito
            if (txt) { e.preventDefault(); document.execCommand('insertText', false, txt); }
        });
        el.addEventListener('dragover', e => { if (ativo()) e.preventDefault(); });
        el.addEventListener('drop', e => {
            if (!ativo()) return;
            const imgs = [...(e.dataTransfer?.files ?? [])].filter(f => f.type.startsWith('image/'));
            if (!imgs.length) return;
            e.preventDefault();
            const pos = document.caretRangeFromPoint?.(e.clientX, e.clientY);
            if (pos) { const sel = getSelection(); sel.removeAllRanges(); sel.addRange(pos); }
            imgs.forEach(f => inserirImagem(f, el));
        });
    }
    ligarEditor(com.corpo, () => com.corpo.contentEditable === 'true');
    async function inserirImagem(arq, alvo) {
        if (arq.size > 8 * 1024 * 1024) { alert('Imagem grande demais (máx. 8 MB).'); return; }
        const img = document.createElement('img');
        img.alt = arq.name; img.src = URL.createObjectURL(arq); img.style.opacity = '.5';
        const sel = getSelection();
        if (sel.rangeCount && alvo.contains(sel.anchorNode)) {
            const rg = sel.getRangeAt(0);
            rg.deleteContents(); rg.insertNode(img); rg.setStartAfter(img); rg.collapse(true);
            sel.removeAllRanges(); sel.addRange(rg);
        } else alvo.append(img);
        com.enviando++;
        try {
            const corpo = new FormData(); corpo.append('arquivo', arq); corpo.append('_token', token);
            const resp = await fetch(fila[i].anexos, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error(resp.status);
            const { src } = await resp.json();
            URL.revokeObjectURL(img.src);
            img.src = src; img.style.opacity = '';
            alvo.dispatchEvent(new Event('input', { bubbles: true })); // "Meus comentários" salva sozinho
        } catch (err) {
            img.remove(); alert('Não consegui enviar a imagem.');
        } finally { com.enviando--; }
    }

    // "Meus comentários": anotação própria da questão. Ao lado fica só um cartão com a prévia; o
    // clique abre a página inteira (texto + caneta, questao-tinta.js). Salva sozinho ao parar de
    // digitar, ao sair do campo, ao fechar a página e ao trocar de questão.
    const meu = { corpo: $('[data-meu-corpo]'), status: $('[data-meu-status]'), mini: $('[data-meu-status-mini]'), pagina: $('[data-meu-pagina]'), q: null, timer: null, sujo: false };
    function pintarMeu(q) {
        if (meu.sujo) salvarMeu();
        meu.q = q; meu.sujo = false;
        meu.corpo.innerHTML = q.meu_comentario ?? '';
        meu.status.textContent = ''; meu.status.classList.remove('erro');
        mostrarVerifSalva(q);
        $('[data-meu-q]').textContent = `· questão ${i + 1} de ${fila.length}`;
        pintarPreviaMeu();
    }
    function pintarPreviaMeu() {
        const q = meu.q; if (!q) return;
        const tmp = document.createElement('div'); tmp.innerHTML = q === meu.q ? meu.corpo.innerHTML : (q.meu_comentario ?? '');
        tmp.querySelectorAll('p, div, li, br').forEach(n => n.after('\n'));
        const txt = tmp.textContent.replace(/\n{3,}/g, '\n\n').trim();
        const imgs = tmp.querySelectorAll('img').length, tracos = q.meu_tinta?.tracos?.length ?? 0;
        const previa = $('[data-meu-previa]');
        previa.textContent = txt || (imgs || tracos ? '' : 'Toque para abrir sua página de anotações desta questão: digite ou escreva com a caneta.');
        previa.classList.toggle('vazia', !txt);
        previa.hidden = !txt && (imgs || tracos);
        const audios = q.meu_audios?.length ?? 0;
        $('[data-meu-info]').textContent = [tracos ? `✍ ${tracos} traço${tracos === 1 ? '' : 's'}` : '', imgs ? `🖼 ${imgs}` : '', audios ? `🎤 ${audios}` : ''].filter(Boolean).join(' · ');
        meu.mini.textContent = meu.status.textContent === 'Não salvo' ? 'Não salvo' : '';
        meu.mini.classList.toggle('erro', !!meu.mini.textContent);
        // Selo no botão do topo: o que já tem guardado nesta questão (📝 texto, ✍ traços, 🖼 imagens, 🎤 áudios).
        const partes = [txt ? '📝' : '', tracos ? '✍' : '', imgs ? '🖼' : '', audios ? `🎤${audios > 1 ? audios : ''}` : ''].filter(Boolean);
        const botao = $('[data-meu-botao]'), selo = $('[data-meu-selo]');
        selo.textContent = partes.join(' '); selo.hidden = !partes.length;
        botao.classList.toggle('tem-conteudo', !!partes.length);
        const tem = [txt ? 'texto' : '', $('[data-meu-info]').textContent].filter(Boolean).join(' · ');
        botao.title = 'Abrir minha página de anotações desta questão' + (tem ? ` (já tem: ${tem})` : ' (texto e caneta)');
    }
    window.addEventListener('meu-tinta:mudou', pintarPreviaMeu);
    // Selo do "✍ Caneta": quantos traços tem por cima da questão agora (questao-tinta.js avisa).
    function pintarSeloCaneta(tinta) {
        const n = tinta?.tracos?.length ?? 0, botao = $('[data-caneta]'), selo = $('[data-caneta-selo]');
        selo.textContent = n; selo.hidden = !n;
        botao.classList.toggle('tem-conteudo', !!n);
    }
    window.addEventListener('q-tinta:mudou', e => pintarSeloCaneta(e.detail));
    window.addEventListener('questao:mostrada', e => pintarSeloCaneta(e.detail?.tinta));
    if (window.questaoAtual) pintarSeloCaneta(window.questaoAtual.tinta);
    function abrirMeu() {
        if (!meu.q || meu.pagina.open) return;
        meu.pagina.showModal();
        meu.pagina.append(rd.caixa); // a alça de imagem precisa ficar na camada do diálogo
        meu.pagina.dispatchEvent(new Event('meu:aberta'));
        // No mouse, já dá para digitar; no tablet, sem teclado pulando na frente da caneta.
        if (matchMedia('(pointer: fine)').matches) {
            meu.corpo.focus();
            const sel = getSelection(); sel.selectAllChildren(meu.corpo); sel.collapseToEnd();
        } else $('[data-meu-fechar]').focus();
    }
    $('[data-meu-abrir]').addEventListener('click', abrirMeu);
    $('[data-meu-botao]').addEventListener('click', abrirMeu);
    $('[data-meu-fechar]').addEventListener('click', () => meu.pagina.close());
    meu.pagina.addEventListener('close', () => {
        if (meu.sujo) salvarMeu();
        document.body.append(rd.caixa); rd.img = null; rd.caixa.hidden = true;
        pintarPreviaMeu();
        $('[data-meu-botao]').focus({ preventScroll: true });
    });
    /** Salva o texto do campo agora (o HTML e a questão são pegos já, antes de qualquer espera). */
    function htmlMeu() {
        const c = meu.corpo.cloneNode(true);
        marcaParaMark(c);
        return c.innerHTML;
    }
    async function salvarMeu(q = meu.q, html = htmlMeu(), keepalive = false) {
        clearTimeout(meu.timer);
        if (!q) return;
        if (q === meu.q) meu.sujo = false;
        if (com.enviando && !keepalive) { meu.timer = setTimeout(() => salvarMeu(q, meu.q === q ? htmlMeu() : html), 700); return; }
        const vazio = !meu.corpo.textContent.trim() && !meu.corpo.querySelector('img');
        const corpo = new FormData(); corpo.append('_method', 'PUT'); corpo.append('_token', token);
        corpo.append('html', q === meu.q && vazio ? '' : html);
        if (q === meu.q) meu.status.textContent = 'Salvando…';
        try {
            const resp = await fetch(q.meu_comentario_url, { method: 'POST', body: corpo, keepalive, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error(resp.status);
            q.meu_comentario = (await resp.json()).html;
            if (q === meu.q && !meu.sujo) { meu.status.textContent = 'Salvo'; meu.status.classList.remove('erro'); }
        } catch (err) {
            if (q === meu.q) { meu.sujo = true; meu.status.textContent = 'Não salvo'; meu.status.classList.add('erro'); }
        }
        if (q === meu.q && !meu.pagina.open) pintarPreviaMeu();
    }
    meu.corpo.addEventListener('input', () => {
        meu.sujo = true; meu.status.textContent = '…'; meu.status.classList.remove('erro');
        clearTimeout(meu.timer); meu.timer = setTimeout(() => salvarMeu(), 1200);
    });
    meu.corpo.addEventListener('blur', () => { if (meu.sujo) salvarMeu(); });
    addEventListener('pagehide', () => { if (meu.sujo) salvarMeu(meu.q, htmlMeu(), true); });
    ligarEditor(meu.corpo, () => true);
    // "✓ Verificar com Gemini": salva o texto, desenha a caneta em PNG e pede a correção. A última
    // verificação fica guardada na questão e volta ao abrir a página, até verificar de novo ou fechar no ✕.
    const verif = { box: $('[data-meu-verif]'), corpo: $('[data-meu-verif-corpo]'), botao: $('[data-meu-verificar]'), q: null };
    function mostrarVerif(estado, conteudo = '') {
        verif.box.hidden = !estado;
        verif.box.className = 'meu-verif' + (estado === 'carregando' ? ' carregando' : estado === 'erro' ? ' erro' : '');
        if (!estado) { verif.corpo.replaceChildren(); return; }
        if (estado === 'ok') {
            const em = conteudo.em ? new Date(conteudo.em) : null;
            const quando = em && !isNaN(em) ? `em ${em.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })} às ${em.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' })}` : '';
            verif.corpo.innerHTML = `<div class="mv-tit">Verificação do Gemini<small>${quando}</small></div>` + conteudo.html; // limpo no servidor (HtmlComentario)
        } else verif.corpo.textContent = conteudo;
    }
    function mostrarVerifSalva(q) {
        if (q.meu_verificacao?.html) mostrarVerif('ok', q.meu_verificacao); else mostrarVerif(null);
        verif.botao.textContent = q.meu_verificacao?.html ? '↻ Verificar de novo' : '✓ Verificar com Gemini';
    }
    $('[data-meu-verif-fechar]').addEventListener('click', async () => {
        const q = meu.q;
        mostrarVerif(null);
        if (!q?.meu_verificacao) return;
        const antes = q.meu_verificacao;
        q.meu_verificacao = null; verif.botao.textContent = '✓ Verificar com Gemini';
        try {
            const resp = await fetch(q.meu_verificar_url, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token } });
            if (!resp.ok) throw new Error(resp.status);
        } catch (err) { q.meu_verificacao = antes; if (meu.q === q) mostrarVerifSalva(q); }
    });
    verif.botao.addEventListener('click', async () => {
        const q = meu.q;
        if (!q || verif.q === q) return;
        verif.q = q; verif.botao.disabled = true;
        mostrarVerif('carregando', 'O Gemini está lendo suas anotações…');
        verif.box.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        try {
            if (meu.sujo) await salvarMeu();
            const imagens = window.tintaEmPng?.(q.meu_tinta) ?? [];
            const resp = await fetch(q.meu_verificar_url, {
                method: 'POST', body: JSON.stringify({ imagens }),
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
            });
            const d = await resp.json().catch(() => ({}));
            if (resp.ok) q.meu_verificacao = d;
            if (meu.q !== q) return; // trocou de questão enquanto esperava (a verificação já ficou guardada nela)
            if (!resp.ok) mostrarVerif('erro', d.message || 'Não consegui verificar agora.');
            else mostrarVerifSalva(q);
        } catch (err) {
            if (meu.q === q) mostrarVerif('erro', 'Sem conexão com o servidor.');
        } finally { verif.q = null; verif.botao.disabled = false; }
    });
    $('[data-meu-img]').addEventListener('click', () => $('[data-meu-arquivo]').click());
    $('[data-meu-arquivo]').addEventListener('change', e => { [...e.target.files].forEach(f => inserirImagem(f, meu.corpo)); e.target.value = ''; });

    // Imagens nos campos em edição (comentário e questão): clique na imagem e arraste a alça do canto.
    // A largura fica no atributo width da <img> (o servidor guarda só esse número).
    const rd = { img: null, caixa: Object.assign(document.createElement('div'), { className: 'img-redim', hidden: true }) };
    rd.caixa.innerHTML = '<span class="img-redim-tam"></span><button type="button" class="img-redim-orig" title="Voltar ao tamanho original">↺ original</button><div class="img-redim-alca" title="Arraste para mudar o tamanho"></div>';
    document.body.append(rd.caixa);
    const campoDa = img => img?.closest('[contenteditable=true]');
    function posicionarAlca() {
        if (!rd.img?.isConnected || !campoDa(rd.img)) { rd.img = null; rd.caixa.hidden = true; return; }
        const r = rd.img.getBoundingClientRect();
        const fora = rd.caixa.parentElement === document.body ? [scrollX, scrollY] : [0, 0]; // no diálogo: fixo na tela
        Object.assign(rd.caixa.style, { left: `${r.left + fora[0]}px`, top: `${r.top + fora[1]}px`, width: `${r.width}px`, height: `${r.height}px` });
        rd.caixa.querySelector('.img-redim-tam').textContent = `${Math.round(r.width)} px`;
        rd.caixa.hidden = false;
    }
    document.addEventListener('click', e => {
        if (rd.caixa.contains(e.target)) return;
        const img = e.target.closest?.('img');
        rd.img = img && campoDa(img) ? img : null;
        posicionarAlca();
    });
    document.addEventListener('scroll', () => rd.img && posicionarAlca(), true);
    addEventListener('resize', () => rd.img && posicionarAlca());
    document.addEventListener('input', () => rd.img && posicionarAlca());
    const avisarMudanca = () => campoDa(rd.img)?.dispatchEvent(new Event('input', { bubbles: true }));
    rd.caixa.querySelector('.img-redim-orig').addEventListener('mousedown', e => e.preventDefault());
    rd.caixa.querySelector('.img-redim-orig').addEventListener('click', () => {
        if (!rd.img) return;
        rd.img.removeAttribute('width'); rd.img.style.width = '';
        posicionarAlca(); avisarMudanca();
    });
    const alca = rd.caixa.querySelector('.img-redim-alca');
    alca.addEventListener('pointerdown', e => {
        if (!rd.img) return;
        e.preventDefault();
        alca.setPointerCapture(e.pointerId);
        // Na página de largura fixa há zoom: o arrasto (px da tela) vira px da página.
        const z = rd.img.getBoundingClientRect().width / (rd.img.offsetWidth || 1) || 1;
        const x0 = e.clientX, w0 = rd.img.offsetWidth, max = campoDa(rd.img).clientWidth;
        const mover = ev => {
            rd.img.width = Math.round(Math.max(40, Math.min(max, w0 + (ev.clientX - x0) / z)));
            rd.img.style.width = '';
            posicionarAlca();
        };
        const soltar = () => {
            alca.removeEventListener('pointermove', mover);
            alca.removeEventListener('pointerup', soltar);
            alca.removeEventListener('pointercancel', soltar);
            avisarMudanca();
        };
        alca.addEventListener('pointermove', mover);
        alca.addEventListener('pointerup', soltar);
        alca.addEventListener('pointercancel', soltar);
    });

    /**
     * Envolve em <mark class="errado"> cada trecho (sem diferenciar maiúsculas nem espaços). Procura em
     * cada pedaço de texto do elemento, então negrito, imagens etc. da questão editada ficam no lugar.
     */
    function grifar(el, { trechos = [], motivo = '' }) {
        const res = trechos.filter(tr => tr.trim()).map(tr => new RegExp(tr.trim().replace(/[.*+?^${}()|[\]\\]/g, '\\$&').replace(/\s+/g, '\\s+'), 'giu'));
        if (!res.length) return;
        const andar = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        const nosTexto = [];
        while (andar.nextNode()) nosTexto.push(andar.currentNode);
        nosTexto.forEach(no => {
            const texto = no.nodeValue;
            const faixas = [];
            res.forEach(re => { for (const m of texto.matchAll(re)) if (m[0]) faixas.push([m.index, m.index + m[0].length]); });
            if (!faixas.length) return;
            faixas.sort((x, y) => x[0] - y[0]);
            const juntas = [faixas[0]];
            faixas.slice(1).forEach(f => { const u = juntas[juntas.length - 1]; if (f[0] <= u[1]) u[1] = Math.max(u[1], f[1]); else juntas.push(f); });
            const nos = [];
            let pos = 0;
            juntas.forEach(([x, y]) => {
                if (x > pos) nos.push(document.createTextNode(texto.slice(pos, x)));
                const m = document.createElement('mark'); m.className = 'errado'; m.textContent = texto.slice(x, y);
                if (motivo) m.title = motivo;
                nos.push(m);
                pos = y;
            });
            if (pos < texto.length) nos.push(document.createTextNode(texto.slice(pos)));
            no.replaceWith(...nos);
        });
    }

    function escapar(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // ---- Certeza por alternativa (selos): opcional, guardada com a resposta ----
    const selos = new Map(); // id da questão → {letra: certeza|acho|errada}
    function selosDe(q) {
        if (!selos.has(q.id)) selos.set(q.id, { ...(feitas.get(q.id)?.selos ?? q.feita?.selos ?? (teste ? marcadas.get(q.id)?.selos : null) ?? {}) });
        return selos.get(q.id);
    }
    function pintarSelos(q) {
        const s = selosDe(q);
        document.querySelectorAll('[data-opts] .opt').forEach(b => {
            b.querySelectorAll('.selos button').forEach(x => x.classList.toggle('on', s[b.dataset.letra] === x.dataset.selo));
            b.classList.toggle('tachada', s[b.dataset.letra] === 'errada');
        });
    }
    function selar(letra, k) {
        if (respondida) return;
        const s = selosDe(fila[i]);
        if (s[letra] === k) delete s[letra]; else s[letra] = k;
        if (s[letra] === 'errada' && escolhida === letra) escolher(null);
        pintarSelos(fila[i]); anotarSelos();
    }
    /** Teste: os selos vão junto com as respostas salvas. */
    function anotarSelos() {
        if (!teste) return;
        const q = fila[i], m = marcadas.get(q.id) ?? { r: null, certeza: null, seg: 0 };
        m.selos = { ...selosDe(q) }; marcadas.set(q.id, m); sujo = true;
    }

    // ---- Favorita ----
    function pintarFavorita(q) {
        const b = $('[data-favorita]');
        b.hidden = !q.favoritar;
        b.setAttribute('aria-pressed', String(!!q.favorita));
        b.textContent = q.favorita ? '★ Favorita' : '☆ Favoritar';
    }
    $('[data-favorita]').addEventListener('click', async () => {
        const q = fila[i], antes = !!q.favorita;
        q.favorita = !antes; pintarFavorita(q);
        const corpo = new FormData(); corpo.append('_token', token); corpo.append('favorita', q.favorita ? '1' : '0');
        try {
            const resp = await fetch(q.favoritar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error();
        } catch (err) { q.favorita = antes; if (fila[i] === q) pintarFavorita(q); alert('Não consegui salvar a estrela.'); }
    });

    // ---- Faltou no resumo: pedido para escrever a seção depois (em lote, por capítulo) ----
    function pintarLacuna(q) {
        const b = $('[data-lacuna]'), l = q.lacuna?.tipo === 'verificar' && !q.lacuna.resolvida ? null : q.lacuna;
        b.hidden = !q.lacuna_url;
        b.classList.toggle('resolvida', !!l?.resolvida);
        b.setAttribute('aria-pressed', String(!!l && !l.resolvida));
        b.textContent = l?.resolvida ? '✓ Já no resumo' : l ? '📌 Pedido no resumo' : '📌 Faltou no resumo';
        b.title = l?.resolvida ? `Escrito em ${l.resolvida}${l.onde ? ' · ' + l.onde : ''}`
            : l ? `Pedido guardado${l.nota ? ': ' + l.nota : ''}. Clique para tirar.`
            : 'O assunto desta questão não está no resumo: guarda o pedido para escrever a seção depois, junto com as outras do mesmo tema';
    }
    $('[data-lacuna]').addEventListener('click', async () => {
        const q = fila[i], antes = q.lacuna ?? null;
        if (antes?.resolvida) return;
        const corpo = new FormData(); corpo.append('_token', token);
        if (antes && antes.tipo !== 'verificar') {
            if (!confirm('Tirar o pedido "Faltou no resumo" desta questão?')) return;
            corpo.append('liga', '0');
        } else {
            const nota = prompt('Faltou no resumo. Quer dizer o que faltou? (opcional)', '');
            if (nota === null) return;
            corpo.append('liga', '1'); corpo.append('nota', nota.trim());
        }
        try {
            const resp = await fetch(q.lacuna_url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error();
            q.lacuna = (await resp.json()).lacuna;
        } catch (err) { q.lacuna = antes; alert('Não consegui salvar o pedido.'); }
        if (fila[i] === q) pintarLacuna(q);
    });

    // ---- Causa do erro (depois de errar) ----
    let motivoR = null;
    function pintarMotivo(r) {
        const box = $('[data-motivo]');
        motivoR = r;
        box.hidden = r.acertou || !r.motivo_url;
        box.querySelectorAll('button[data-m]').forEach(b => b.classList.toggle('on', b.dataset.m === r.motivo));
        const on = box.querySelector('button.on');
        $('[data-motivo-desc]').textContent = on ? on.dataset.desc : '';
        pintarConfusao(r);
    }
    // ---- Confusão conceitual: "eu achava" / "na verdade" (vai para o Caderno de confusões) ----
    function pintarConfusao(r) {
        const box = $('[data-confusao]'), c = r.confusao;
        const escrita = !!(c && (c.achava || c.verdade));
        box.hidden = !c || (r.motivo !== 'confusao' && !escrita);
        if (box.hidden) return;
        box.querySelectorAll('textarea[data-conf]').forEach(t => { if (document.activeElement !== t) t.value = c[t.dataset.conf] ?? ''; });
        const est = $('[data-conf-estado]');
        est.className = 'estado'; est.textContent = 'Salva sozinho ao sair do campo.';
    }
    async function salvarConfusao() {
        const r = motivoR, c = r?.confusao;
        if (!c) return;
        const box = $('[data-confusao]'), est = $('[data-conf-estado]');
        const novo = {};
        box.querySelectorAll('textarea[data-conf]').forEach(t => { novo[t.dataset.conf] = t.value.trim() || null; });
        if (novo.achava === (c.achava ?? null) && novo.verdade === (c.verdade ?? null)) return;
        const corpo = new FormData(); corpo.append('_token', token);
        corpo.append('achava', novo.achava ?? ''); corpo.append('verdade', novo.verdade ?? '');
        est.className = 'estado'; est.textContent = 'Salvando…';
        try {
            const resp = await fetch(c.url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error();
            Object.assign(c, await resp.json());
            if (motivoR === r) { est.className = 'estado ok'; est.textContent = '✓ Salvo no Caderno de confusões.'; }
        } catch (err) { if (motivoR === r) { est.className = 'estado falhou'; est.textContent = 'Não consegui salvar — tente de novo.'; } }
    }
    $('[data-confusao]').addEventListener('focusout', salvarConfusao);
    window.addEventListener('pagehide', salvarConfusao);
    $('[data-motivo]').addEventListener('click', async e => {
        const b = e.target.closest('button[data-m]');
        if (!b || !motivoR?.motivo_url) return;
        const r = motivoR, antes = r.motivo;
        r.motivo = antes === b.dataset.m ? null : b.dataset.m;
        pintarMotivo(r);
        if (r.motivo === 'confusao' && !r.confusao?.achava) $('[data-conf="achava"]').focus();
        const corpo = new FormData(); corpo.append('_token', token); if (r.motivo) corpo.append('motivo', r.motivo);
        try {
            const resp = await fetch(r.motivo_url, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } });
            if (!resp.ok) throw new Error();
        } catch (err) { r.motivo = antes; if (motivoR === r) pintarMotivo(r); alert('Não consegui salvar a causa do erro.'); }
    });

    // ---- Cronômetro da questão: só anda com a página visível e para ao responder ----
    const segQ = new Map(), parados = new Set();
    const pausa = { desde: 0 }; // pausado (banheiro etc.): nenhum cronômetro anda; ver "Pausar" mais abaixo
    function pintarCronQ() {
        const q = fila[i], c = $('[data-cron-q]');
        const s = teste ? (marcadas.get(q.id)?.seg ?? 0) : (segQ.get(q.id) ?? 0);
        const feita = !teste && (feitas.has(q.id) || parados.has(q.id));
        c.hidden = feita && !segQ.has(q.id); // já feita antes de abrir a página: o tempo dela está no resultado
        c.textContent = '⏱ ' + fmt(s);
        c.classList.toggle('parado', feita);
        c.classList.toggle('pausado', !!pausa.desde);
    }
    if (!teste) setInterval(() => {
        if (pausa.desde || document.visibilityState !== 'visible') return;
        const q = fila[i];
        if (!q || feitas.has(q.id) || parados.has(q.id) || $('#quiz').hidden) return;
        segQ.set(q.id, (segQ.get(q.id) ?? 0) + 1);
        pintarCronQ();
    }, 1000);

    function irPara(n) {
        if (n < 0 || n >= fila.length || n === i) return;
        i = n;
        mostrar();
    }

    // Aleatório: as já respondidas e a atual ficam onde estão; as que faltam são embaralhadas.
    // Desligar volta à ordem original, continuando na mesma questão. A escolha fica lembrada.
    function aleatorio(ligar, doInicio = false) {
        const atual = fila[i];
        const antes = doInicio ? fila.filter(q => feitas.has(q.id)) : fila.slice(0, i + 1);
        const resto = ordemOriginal.filter(q => !antes.includes(q));
        if (ligar) {
            for (let k = resto.length - 1; k > 0; k--) { const j = Math.floor(Math.random() * (k + 1)); [resto[k], resto[j]] = [resto[j], resto[k]]; }
            fila.splice(0, fila.length, ...antes, ...resto);
            if (doInicio) i = antes.length < fila.length ? antes.length : 0;
        } else {
            fila.splice(0, fila.length, ...ordemOriginal);
            i = fila.indexOf(atual);
        }
        $('[data-aleatorio]').setAttribute('aria-pressed', String(ligar));
        try { localStorage.setItem('refazer-aleatorio', ligar ? '1' : ''); } catch (err) { /* sem armazenamento */ }
        $('[data-ant]').disabled = i === 0;
        $('[data-seg]').disabled = i + 1 >= fila.length;
        $('[data-pos]').textContent = `Questão ${i + 1} de ${fila.length}`;
        if (respondida) $('[data-prox]').textContent = i + 1 < fila.length ? 'Próxima →' : 'Ver resultado';
    }
    $('[data-aleatorio]').addEventListener('click', e => aleatorio(e.currentTarget.getAttribute('aria-pressed') !== 'true'));
    $('[data-ant]').addEventListener('click', () => irPara(i - 1));
    $('[data-seg]').addEventListener('click', () => irPara(i + 1));

    function proxima() {
        if (!respondida) return;
        if (i + 1 < fila.length) return irPara(i + 1);
        if (rodada) { location.href = rodada.resultado; return; }
        const acertos = contarAcertos(), total = feitas.size;
        const erros = fila.filter(q => feitas.has(q.id) && !feitas.get(q.id).r.acertou).map(q => ({ q, r: feitas.get(q.id).r }));
        $('#quiz').hidden = true; $('[data-meu]').hidden = true;
        $('[data-fim]').hidden = false;
        $('[data-fim-titulo]').textContent = `${acertos} de ${total} certas (${Math.round(100 * acertos / Math.max(1, total))}%)`
            + (total < fila.length ? ` · ${fila.length - total} pulada${fila.length - total === 1 ? '' : 's'}` : '');
        $('[data-fim-lista]').replaceChildren(...erros.map(({ q, r }) => {
            const li = document.createElement('li');
            const txt = `${q.caderno}: ${q.assunto ?? q.enunciado.slice(0, 80) + '…'}`;
            if (r.ponto) { const a = document.createElement('a'); a.href = r.ponto.url; a.textContent = txt; li.append(a); } else li.textContent = txt;
            return li;
        }));
        const rr = $('[data-revisar-resumo]');
        if (rr) { rr.dataset.erradas = JSON.stringify(erros.map(({ q }) => q.id)); rr.dataset.questoes = JSON.stringify(fila.map(q => q.id)); }
        if (!erros.length) $('[data-fim-lista]').replaceChildren(Object.assign(document.createElement('li'), { textContent: 'Nenhum erro nesta rodada.' }));
    }

    // ---- Modo teste: cronômetro, mapa das questões, autosave e entrega ----
    let sujo = false, entregando = false, tempo = teste?.tempo ?? 0, ultimoEnvio = Date.now();
    const fmt = s => { s = Math.max(0, Math.floor(s)); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = String(s % 60).padStart(2, '0'); return h ? `${h}:${String(m).padStart(2, '0')}:${x}` : `${m}:${x}`; };
    function pintarMapa() {
        const mapa = $('[data-mapa]');
        if (!mapa) return;
        if (mapa.childElementCount !== fila.length) {
            mapa.replaceChildren(...fila.map((q, k) => {
                const b = document.createElement('button'); b.type = 'button'; b.textContent = k + 1;
                b.addEventListener('click', () => irPara(k));
                return b;
            }));
        }
        [...mapa.children].forEach((b, k) => {
            const r = !!marcadas.get(fila[k].id)?.r;
            b.classList.toggle('on', k === i);
            b.classList.toggle('resp', r);
            b.title = `Questão ${k + 1} · ` + (r ? 'respondida' : 'em branco');
        });
    }
    function pintarCron() {
        const c = $('[data-cron]');
        if (!c) return;
        const lim = teste.limite ? teste.limite * 60 : null;
        c.textContent = '⏱ ' + (lim ? `${fmt(lim - tempo)} restantes` : fmt(tempo));
        c.classList.toggle('alerta', !!lim && lim - tempo <= 300);
        c.classList.toggle('pausado', !!pausa.desde);
    }
    function dadosTeste() {
        const respostas = {};
        marcadas.forEach((m, id) => { respostas[id] = m; });
        return JSON.stringify({ respostas, tempo });
    }
    function salvarTeste(beacon = false) {
        if (!teste || entregando) return;
        const corpo = new FormData(); corpo.append('_token', token); corpo.append('dados', dadosTeste());
        sujo = false; ultimoEnvio = Date.now();
        if (beacon && navigator.sendBeacon) { navigator.sendBeacon(teste.salvar, corpo); return; }
        fetch(teste.salvar, { method: 'POST', body: corpo, headers: { 'Accept': 'application/json' } })
            .then(r => { if (r.status === 409) location.href = rodada.resultado; else if (!r.ok) sujo = true; })
            .catch(() => { sujo = true; });
    }
    function entregar(automatico = false) {
        if (entregando) return;
        const brancos = fila.length - contarMarcadas();
        if (!automatico && !confirm(`Entregar o teste? ${brancos ? brancos + ' em branco (contam como erro).' : 'Todas respondidas.'}\nDepois de entregar não dá para mudar as respostas.`)) return;
        entregando = true;
        const form = $('[data-entregar-form]');
        form.querySelector('[name=dados]').value = dadosTeste();
        form.submit();
    }
    /** Teste: "Próxima" (botão ou Enter) avança; na última, oferece ir à primeira em branco ou entregar. */
    function avancarTeste() {
        if (i + 1 < fila.length) return irPara(i + 1);
        const falta = fila.findIndex(q => !marcadas.get(q.id)?.r);
        if (falta >= 0 && falta !== i && confirm(`A questão ${falta + 1} está em branco. Ir para ela?`)) return irPara(falta);
        entregar();
    }
    if (teste) {
        $('[data-aleatorio]').hidden = true;
        $('[data-responder]').textContent = 'Próxima →';
        $('[data-responder-box] .dica').textContent = 'Clique para escolher (de novo desmarca) · duplo clique para tachar · Enter vai para a próxima';
        $('[data-entregar]').addEventListener('click', () => entregar());
        pintarCron();
        // Só conta com a página visível; o tempo de cada questão vai junto com a resposta.
        setInterval(() => {
            if (entregando || pausa.desde || document.visibilityState !== 'visible') return;
            tempo++;
            const q = fila[i];
            const m = marcadas.get(q.id) ?? { r: null, certeza: null, seg: 0 };
            m.seg++; marcadas.set(q.id, m);
            pintarCron(); pintarCronQ();
            if (teste.limite && tempo >= teste.limite * 60) { entregar(true); return; }
            if ((sujo && Date.now() - ultimoEnvio > 4000) || Date.now() - ultimoEnvio > 30000) salvarTeste();
        }, 1000);
        document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') salvarTeste(true); });
        addEventListener('pagehide', () => salvarTeste(true));
    }

    // ---- Pausar: para o cronômetro (total do teste e da questão) e cobre a questão até retomar.
    // Fica lembrado neste aparelho: recarregar a página ou voltar depois continua pausado.
    const chavePausa = 'refazer-pausa:' + (rodada ? 'rodada-' + rodada.id : location.pathname);
    const veu = document.createElement('div');
    veu.className = 'pausa-veu'; veu.hidden = true;
    veu.setAttribute('role', 'dialog'); veu.setAttribute('aria-modal', 'true'); veu.setAttribute('aria-label', 'Cronômetro pausado');
    veu.innerHTML = '<div class="caixa"><div class="icone" aria-hidden="true">⏸</div><h2>Cronômetro pausado</h2>'
        + '<p data-pausa-txt></p><button type="button" class="btn main" data-retomar>▶ Retomar</button></div>';
    document.body.append(veu);
    if (teste) $('[data-pausar-q]')?.remove(); // no teste o botão fica ao lado do cronômetro da prova
    function pintarPausa() {
        veu.hidden = !pausa.desde;
        document.documentElement.style.overflow = pausa.desde ? 'hidden' : '';
        document.querySelectorAll('[data-pausar]').forEach(b => { b.setAttribute('aria-pressed', String(!!pausa.desde)); });
        if (pausa.desde) veu.querySelector('[data-pausa-txt]').textContent = `Parado há ${fmt((Date.now() - pausa.desde) / 1000)} · o tempo não está contando`;
        if (teste) pintarCron();
        pintarCronQ();
    }
    function pausar(ligar) {
        pausa.desde = ligar ? Date.now() : 0;
        try { ligar ? localStorage.setItem(chavePausa, String(pausa.desde)) : localStorage.removeItem(chavePausa); } catch (err) { /* sem armazenamento */ }
        if (ligar && teste) salvarTeste(); // o servidor fica com o tempo de antes da pausa
        pintarPausa();
        if (ligar) veu.querySelector('[data-retomar]').focus();
    }
    try { pausa.desde = +localStorage.getItem(chavePausa) || 0; } catch (err) { /* sem armazenamento */ }
    document.querySelectorAll('[data-pausar]').forEach(b => b.addEventListener('click', () => pausar(true)));
    veu.querySelector('[data-retomar]').addEventListener('click', () => pausar(false));
    setInterval(() => { if (pausa.desde) pintarPausa(); }, 1000);

    $('[data-prox]').addEventListener('click', proxima);
    document.addEventListener('keydown', e => {
        if (pausa.desde) return; // pausado: as teclas não respondem nem trocam de questão (o "Retomar" tem o foco)
        if (dlg.open || qed.aberto || e.target.closest('input, select, textarea, [contenteditable=true]')) return;
        if (e.key === 'Enter') { e.preventDefault(); return teste ? avancarTeste() : respondida ? proxima() : responder(escolhida); }
        if (e.key === 'ArrowLeft' || e.key === 'ArrowRight') { e.preventDefault(); return irPara(i + (e.key === 'ArrowLeft' ? -1 : 1)); }
        const k = e.key.toUpperCase();
        if (!respondida && ['1', '2', '3'].includes(k)) { marcarCerteza(['sei', 'acho', 'chute'][+k - 1]); return anotarCerteza(); }
        if (!respondida && fila[i].alternativas.some(a => a.letra === k)) return e.shiftKey ? tachar(k) : escolher(k);
    });
    let lembrarAleatorio = false;
    try { lembrarAleatorio = localStorage.getItem('refazer-aleatorio') === '1'; } catch (err) { /* sem armazenamento */ }
    if (lembrarAleatorio && fila.length > 1 && !teste) aleatorio(true, true); // começa já embaralhada, inclusive a primeira

    // Acompanhar em outro aparelho: esta página avisa em qual questão está; com ?seguir=1 (o tablet)
    // ela não avisa nada e vai junto quando a outra troca de questão. ?q=<id> abre nessa questão.
    const params = new URLSearchParams(location.search);
    const qInicial = +params.get('q');
    if (qInicial) { const n = fila.findIndex(q => q.id === qInicial); if (n >= 0) i = n; }
    let aparelho = '';
    try { aparelho = localStorage.getItem('aparelho-id') || ''; if (!aparelho) { aparelho = Math.random().toString(36).slice(2, 12); localStorage.setItem('aparelho-id', aparelho); } }
    catch (err) { aparelho = Math.random().toString(36).slice(2, 12); }
    let seguindo = !!rodada && params.get('seguir') === '1';
    const espelho = seguindo; // aberta para acompanhar: nunca vira a "principal", mesmo depois de parar de seguir
    const urlAcompanhar = @json(route('concursos.acompanhar.salvar'));
    function corpoAviso(fechou = false) {
        const c = new FormData();
        c.append('_token', token);
        c.append('material', @json($material->id));
        c.append('rodada', rodada.id);
        c.append('questao', fila[i].id);
        c.append('pos', i + 1);
        c.append('total', fila.length);
        c.append('aparelho', aparelho);
        if (fechou) c.append('fechou', '1');
        return c;
    }
    function avisar() {
        if (!rodada || espelho) return;
        fetch(urlAcompanhar, { method: 'POST', body: corpoAviso(), headers: { 'Accept': 'application/json' } }).catch(() => {});
    }
    if (rodada) {
        window.addEventListener('questao:mostrada', avisar);
        setInterval(() => { if (!document.hidden) avisar(); }, 60000);
        document.addEventListener('visibilitychange', () => { if (!document.hidden) avisar(); });
        window.addEventListener('pagehide', () => { if (!espelho) navigator.sendBeacon?.(urlAcompanhar, corpoAviso(true)); });
    }

    // Uma busca só traz tudo do outro aparelho (PC ⇄ tablet) com esta rodada aberta: caneta (entregue à
    // caneta da questão / dos comentários, tinta-area.js), respostas, pedidos de "ir" e, para o tablet que
    // acompanha, em qual questão o principal está. A cada 1 s enquanto tem outro aparelho junto; sozinho, 4 s.
    if (rodada) {
        let desde = rodada.agora || 0;
        let outroEm = 0; // última vez que veio algo do outro aparelho
        let proxima = null, buscando = false;
        const urlTinta = @json(route('concursos.acompanhar.tinta'));
        function agendarBusca(ms) { clearTimeout(proxima); proxima = setTimeout(buscarTinta, ms); }
        async function buscarTinta() {
            clearTimeout(proxima);
            if (document.hidden || buscando) return; // ao voltar para a aba, visibilitychange chama de novo
            buscando = true;
            let r = null;
            try {
                const resp = await fetch(`${urlTinta}?desde=${desde}&aparelho=${encodeURIComponent(aparelho)}${seguindo ? '&seguindo=1' : ''}`, { headers: { 'Accept': 'application/json' } });
                if (resp.ok) r = await resp.json();
            } catch (err) { /* sem conexão: tenta de novo */ }
            buscando = false;
            if (seguindo) seguirOutro(r);
            if (!r) return agendarBusca(seguindo ? 2000 : 4000);
            const doOutro = r.itens.length > 0 || (r.espelho_ms !== null && r.espelho_ms < 15000)
                || (r.ativa && r.ativa.rodada === rodada.id && r.ativa.aparelho !== aparelho);
            if (doOutro) outroEm = Date.now();
            agendarBusca(seguindo || Date.now() - outroEm < 120000 ? 1000 : 4000);
            desde = Math.max(desde, ...r.itens.map(x => x.em));
            for (const it of r.itens) {
                if (['tinta', 'resposta', 'ir'].includes(it.campo) && it.rodada !== rodada.id) continue;
                if (it.campo === 'resposta') { respostaExterna(it); continue; }
                if (it.campo === 'ir') { irExterno(it); continue; }
                const q = fila.find(x => x.id === it.questao);
                if (q) window.dispatchEvent(new CustomEvent('tinta:externa', { detail: { q, campo: it.campo, dados: it.tinta } }));
            }
        }
        // Questão resolvida no outro aparelho: fica resolvida aqui também (se estiver nela, mostra o resultado).
        function respostaExterna(it) {
            const q = fila.find(x => x.id === it.questao);
            if (!q || teste || feitas.has(q.id)) return;
            const { letra, r } = it.resposta;
            feitas.set(q.id, { letra, r, selos: it.resposta.selos ?? {} });
            selos.delete(q.id); // os selos passam a ser os da resposta do outro aparelho
            if (fila[i] !== q) return placar(); // aparece quando chegar nela
            respondida = true;
            pintarSelos(q);
            parados.add(q.id); pintarCronQ();
            $('[data-responder-box]').hidden = true;
            mostrarResultado(q, letra, r);
        }
        // O tablet que acompanha trocou de questão: esta (a principal) vai junto e avisa como sempre.
        function irExterno(it) {
            if (espelho && seguindo) return; // quem acompanha segue o "onde estou", não pedidos
            const n = fila.findIndex(x => x.id === it.questao);
            if (n >= 0 && n !== i && !qed.aberto && !dlg.open) irPara(n);
        }
        agendarBusca(seguindo ? 0 : 1000); // o tablet já pega onde o outro está ao abrir
        document.addEventListener('visibilitychange', buscarTinta);
    }

    // Faixa "acompanhando o outro aparelho"; o "onde está o outro" chega junto com a busca da caneta.
    const faixa = document.createElement('div');
    faixa.className = 'rodada-topo seguir-faixa';
    faixa.hidden = true;
    faixa.innerHTML = '<span data-seguir-txt></span> <button type="button" class="btn mini" data-seguir-parar>Parar de acompanhar</button>';
    document.querySelector('.quiz-grade')?.before(faixa);
    const seguirTxt = faixa.querySelector('[data-seguir-txt]');
    let ultimaDoOutro = null;
    function pintarFaixa(txt) { faixa.hidden = !seguindo; seguirTxt.textContent = txt; }
    function seguirOutro(r) {
        if (!seguindo) return;
        if (!r) return pintarFaixa('📡 Sem conexão com o servidor — tentando de novo…');
        const d = r.ativa;
        if (!d || d.rodada !== rodada.id) return pintarFaixa('⏸ A rodada não está mais aberta no outro aparelho. Você continua aqui livremente.');
        if (d.aparelho === aparelho) return pintarFaixa('🔗 Acompanhando…');
        pintarFaixa(`🔗 Acompanhando o outro aparelho: questão ${d.pos} de ${d.total}`);
        // Logo depois de trocar aqui, o outro ainda pode estar na questão antiga: não volta para ela
        // (a não ser que ele já tenha chegado aonde pedimos).
        if (d.questao !== ultimaDoOutro && (Date.now() > pediAte || d.questao === fila[i].id)) {
            ultimaDoOutro = d.questao;
            const n = fila.findIndex(q => q.id === d.questao);
            if (n >= 0 && n !== i && !qed.aberto) irPara(n);
        }
    }
    // Trocou de questão aqui no tablet (não foi indo atrás do outro): pede para o outro aparelho ir junto.
    let pediAte = 0;
    window.addEventListener('questao:mostrada', () => {
        if (!seguindo || ultimaDoOutro === null || fila[i].id === ultimaDoOutro) return;
        pediAte = Date.now() + 10000;
        const c = corpoAviso(); c.append('ir', '1');
        fetch(urlAcompanhar, { method: 'POST', body: c, headers: { 'Accept': 'application/json' } }).catch(() => {});
    });
    faixa.querySelector('[data-seguir-parar]').addEventListener('click', () => {
        seguindo = false; faixa.hidden = true;
        const u = new URL(location.href); u.searchParams.delete('seguir'); u.searchParams.set('q', fila[i].id); history.replaceState(null, '', u);
    });
    if (seguindo) {
        ultimaDoOutro = qInicial || null;
        pintarFaixa('🔗 Acompanhando…');
    }

    mostrar();
    pintarPausa();
})();
</script>
@vite(['resources/js/concursos/questao-tinta.js', 'resources/js/concursos/questao-notas.js'])
@if ($fila)
    @include('concursos.glossario._janela')
@endif
@endsection
