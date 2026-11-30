<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Finanças</title>
    <meta name="theme-color" content="#0F766E">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Finanças">
    <link rel="manifest" href="{{ asset('financas.webmanifest') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('img/financas/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('img/financas/icon-192.png') }}">
    <style>
        :root {
            --bg: #F4F6F8; --card: #FFFFFF; --ink: #111827; --muted: #6B7280; --line: #E5E7EB;
            --brand: #0F766E; --brand-ink: #FFFFFF; --pos: #15803D; --neg: #B91C1C; --warn: #B45309;
            --bar: #0F766E; --bar-bg: #E6EFEE; --tick: #111827; --shadow: 0 1px 2px rgba(0,0,0,.06), 0 4px 16px rgba(0,0,0,.04);
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0B1120; --card: #141B2D; --ink: #E5E7EB; --muted: #9CA3AF; --line: #243047;
                --brand: #14B8A6; --brand-ink: #04211E; --pos: #4ADE80; --neg: #F87171; --warn: #FBBF24;
                --bar: #2DD4BF; --bar-bg: #1E2A3E; --tick: #F9FAFB; --shadow: none;
            }
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: var(--bg); color: var(--ink);
            padding: env(safe-area-inset-top) 0 calc(110px + env(safe-area-inset-bottom)); min-height: 100vh;
        }
        .num { font-variant-numeric: tabular-nums; }
        header {
            position: sticky; top: 0; z-index: 5; background: var(--bg); padding: 12px 16px 8px;
            display: flex; align-items: center; justify-content: space-between; gap: 8px;
        }
        header h1 { font-size: 17px; font-weight: 650; }
        .mes { display: flex; align-items: center; gap: 4px; }
        .mes button, .icon-btn {
            border: 0; background: transparent; color: var(--ink); width: 36px; height: 36px; border-radius: 10px;
            font-size: 20px; cursor: pointer;
        }
        .mes button:active, .icon-btn:active { background: var(--line); }
        .mes span { font-size: 15px; font-weight: 600; min-width: 140px; text-align: center; }
        main { padding: 0 16px; display: grid; gap: 12px; max-width: 640px; margin: 0 auto; }
        .card { background: var(--card); border-radius: 16px; padding: 16px; box-shadow: var(--shadow); }
        .card h2 { font-size: 13px; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; margin-bottom: 10px; }
        .hero { background: var(--brand); color: var(--brand-ink); }
        .hero .rot { font-size: 13px; opacity: .85; }
        .hero .valor { font-size: 32px; font-weight: 700; margin: 2px 0 10px; }
        .hero .linha { display: flex; justify-content: space-between; font-size: 14px; opacity: .95; }
        .duo { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
        .duo .card .valor { font-size: 20px; font-weight: 700; margin-top: 2px; }
        .duo .card .sub { font-size: 12px; color: var(--muted); margin-top: 4px; }
        .pos { color: var(--pos); } .neg { color: var(--neg); }
        .insights { display: grid; gap: 8px; list-style: none; }
        .insights li { display: flex; gap: 10px; align-items: flex-start; font-size: 14px; line-height: 1.4; }
        .insights .dot { flex: none; width: 8px; height: 8px; border-radius: 50%; margin-top: 6px; background: var(--muted); }
        .insights .alerta .dot { background: var(--neg); }
        .insights .atencao .dot { background: var(--warn); }
        .insights .bom .dot { background: var(--pos); }
        .barras { display: grid; gap: 10px; }
        .barra .topo { display: flex; justify-content: space-between; font-size: 14px; margin-bottom: 4px; gap: 8px; }
        .barra .topo span:first-child { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .barra .trilho { position: relative; height: 8px; background: var(--bar-bg); border-radius: 4px; }
        .barra .cheio { position: absolute; inset: 0 auto 0 0; background: var(--bar); border-radius: 4px; }
        .barra .cheio.estourou { background: var(--neg); }
        .barra .marca { position: absolute; top: -3px; bottom: -3px; width: 2px; background: var(--tick); border-radius: 1px; }
        .barra .rodape { font-size: 12px; color: var(--muted); margin-top: 3px; }
        .legenda { font-size: 12px; color: var(--muted); margin-top: 10px; display: flex; align-items: center; gap: 6px; }
        .legenda i { display: inline-block; width: 2px; height: 12px; background: var(--tick); }
        .lista { list-style: none; }
        .lista li { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--line); font-size: 14px; }
        .lista li:first-child { border-top: 0; padding-top: 0; }
        .lista .desc { overflow: hidden; }
        .lista .desc b { font-weight: 500; display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lista .desc small { color: var(--muted); font-size: 12px; }
        .lista .v { flex: none; font-weight: 600; }
        .vazio { color: var(--muted); font-size: 14px; }
        .aviso { font-size: 12px; color: var(--muted); text-align: center; padding: 4px 0 8px; }
        .aviso.erro { color: var(--neg); }

        /* Barra de ação */
        .acoes {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 10; display: flex; justify-content: center; align-items: center; gap: 18px;
            padding: 12px 16px calc(14px + env(safe-area-inset-bottom)); background: linear-gradient(to top, var(--bg) 60%, transparent);
        }
        .mic {
            width: 68px; height: 68px; border-radius: 50%; border: 0; background: var(--brand); color: var(--brand-ink);
            box-shadow: 0 6px 20px rgba(15,118,110,.35); cursor: pointer; display: grid; place-items: center;
        }
        .mic svg { width: 30px; height: 30px; }
        .mic.ouvindo { animation: pulso 1.2s infinite; background: var(--neg); }
        @keyframes pulso { 0% { box-shadow: 0 0 0 0 rgba(185,28,28,.45); } 100% { box-shadow: 0 0 0 22px rgba(185,28,28,0); } }
        .sec { width: 48px; height: 48px; border-radius: 50%; border: 1px solid var(--line); background: var(--card); color: var(--ink); font-size: 20px; cursor: pointer; }

        /* Folha de lançamento */
        .veu { position: fixed; inset: 0; background: rgba(0,0,0,.4); z-index: 20; display: none; }
        .folha {
            position: fixed; left: 0; right: 0; bottom: 0; z-index: 21; background: var(--card); border-radius: 20px 20px 0 0;
            padding: 16px 16px calc(16px + env(safe-area-inset-bottom)); max-height: 92vh; overflow-y: auto;
            transform: translateY(100%); transition: transform .22s ease; max-width: 640px; margin: 0 auto;
        }
        .aberta .veu { display: block; } .aberta .folha { transform: none; }
        .folha .pegador { width: 40px; height: 4px; border-radius: 2px; background: var(--line); margin: 0 auto 12px; }
        .folha h3 { font-size: 17px; margin-bottom: 4px; }
        .falado { font-size: 15px; color: var(--muted); min-height: 22px; margin-bottom: 12px; font-style: italic; }
        .resposta { font-size: 15px; line-height: 1.5; white-space: pre-line; margin-bottom: 12px; }
        .campo { display: grid; gap: 4px; margin-bottom: 12px; }
        .campo label { font-size: 12px; color: var(--muted); font-weight: 600; }
        .campo input, .campo select, .texto-livre {
            width: 100%; font: inherit; font-size: 16px; padding: 10px 12px; border-radius: 10px; border: 1px solid var(--line);
            background: var(--bg); color: var(--ink);
        }
        .seg { display: flex; background: var(--bg); border-radius: 10px; padding: 3px; gap: 3px; margin-bottom: 12px; }
        .seg button { flex: 1; border: 0; background: transparent; color: var(--ink); padding: 9px 6px; border-radius: 8px; font: inherit; font-size: 14px; cursor: pointer; }
        .seg button.on { background: var(--card); font-weight: 600; box-shadow: var(--shadow); outline: 1px solid var(--line); }
        .grade2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .botoes { display: flex; gap: 10px; margin-top: 4px; }
        .btn { flex: 1; border: 0; border-radius: 12px; padding: 13px; font: inherit; font-size: 16px; font-weight: 600; cursor: pointer; }
        .btn.pri { background: var(--brand); color: var(--brand-ink); }
        .btn.sec2 { background: var(--bg); color: var(--ink); border: 1px solid var(--line); }
        .btn:disabled { opacity: .6; }
        .toast {
            position: fixed; left: 16px; right: 16px; bottom: calc(100px + env(safe-area-inset-bottom)); z-index: 30; background: var(--ink); color: var(--bg);
            padding: 12px 14px; border-radius: 12px; font-size: 14px; opacity: 0; transform: translateY(8px); transition: .2s; pointer-events: none; max-width: 600px; margin: 0 auto;
        }
        .toast.on { opacity: 1; transform: none; }
        .oculto { display: none !important; }
        .esqueleto { height: 90px; border-radius: 16px; background: var(--card); opacity: .6; }
    </style>
</head>
<body>
<header>
    <h1>Finanças</h1>
    <div class="mes">
        <button type="button" id="mesAnt" aria-label="Mês anterior">‹</button>
        <span id="mesNome">…</span>
        <button type="button" id="mesProx" aria-label="Próximo mês">›</button>
    </div>
    <button type="button" class="icon-btn" id="recarregar" aria-label="Atualizar">⟳</button>
</header>

<main id="painel">
    <div class="esqueleto"></div><div class="esqueleto"></div><div class="esqueleto"></div>
</main>
<p class="aviso" id="aviso"></p>

<div class="acoes">
    <button type="button" class="sec" id="btnTexto" aria-label="Lançar digitando">⌨</button>
    <button type="button" class="mic" id="btnMic" aria-label="Lançar por voz">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 10a7 7 0 0 0 14 0M12 17v4M8 21h8"/></svg>
    </button>
    <a class="sec" href="{{ route('financas.index') }}" aria-label="Abrir sistema completo" style="display:grid;place-items:center;text-decoration:none">☰</a>
</div>

<div id="camada">
    <div class="veu" id="veu"></div>
    <section class="folha" id="folha" aria-modal="true" role="dialog">
        <div class="pegador"></div>

        <div id="etapaFala">
            <h3 id="falaTitulo">Fale o lançamento</h3>
            <p class="falado" id="falado">Ex.: “gastei 45 no mercado no cartão” · “recebi 3200 de salário” · “qual meu saldo?”</p>
            <div class="campo">
                <input class="texto-livre" id="textoLivre" placeholder="…ou digite aqui e toque em Interpretar" autocomplete="off">
            </div>
            <div class="botoes">
                <button type="button" class="btn sec2" id="falarDeNovo">🎤 Falar</button>
                <button type="button" class="btn pri" id="interpretar">Interpretar</button>
            </div>
        </div>

        <div id="etapaResposta" class="oculto">
            <h3>Resposta</h3>
            <p class="resposta" id="respostaTexto"></p>
            <div class="botoes"><button type="button" class="btn pri" data-fechar>Ok</button></div>
        </div>

        <form id="etapaConfere" class="oculto" autocomplete="off">
            <h3>Confira e lance</h3>
            <p class="falado" id="faladoConfere"></p>

            <div class="seg" id="segDestino">
                <button type="button" data-v="conta">Conta corrente</button>
                <button type="button" data-v="cartao">Cartão de crédito</button>
            </div>
            <div class="seg" id="segTipo">
                <button type="button" data-v="despesa">Despesa</button>
                <button type="button" data-v="receita">Receita</button>
            </div>

            <div class="grade2">
                <div class="campo"><label for="fValor">Valor (R$)</label><input id="fValor" inputmode="decimal" required></div>
                <div class="campo"><label for="fData">Data</label><input id="fData" type="date" required></div>
            </div>
            <div class="campo"><label for="fDescricao">Descrição</label><input id="fDescricao" required maxlength="255"></div>
            <div class="campo"><label for="fCategoria">Categoria</label><input id="fCategoria" list="listaCategorias" maxlength="255"></div>
            <datalist id="listaCategorias"></datalist>

            <div id="blocoCartao">
                <div class="campo"><label for="fCartao">Cartão</label><select id="fCartao"></select></div>
                <div class="seg" id="segCompra">
                    <button type="button" data-v="avista">À vista</button>
                    <button type="button" data-v="parcelada">Parcelado</button>
                    <button type="button" data-v="recorrente">Mensal</button>
                </div>
                <div class="campo" id="blocoParcelas"><label for="fParcelas">Parcelas</label><input id="fParcelas" type="number" min="2" max="48" inputmode="numeric"></div>
            </div>

            <div class="botoes">
                <button type="button" class="btn sec2" data-fechar>Cancelar</button>
                <button type="submit" class="btn pri" id="btnLancar">Lançar</button>
            </div>
        </form>
    </section>
</div>
<div class="toast" id="toast"></div>

<script>
(() => {
    const URLS = {
        resumo: @json(route('financas.app.resumo', [], false)),
        interpretar: @json(route('financas.app.interpretar', [], false)),
        lancar: @json(route('financas.app.lancar', [], false)),
        login: @json(route('login', [], false)),
        dispositivo: @json(route('financas.app.dispositivo', [], false)),
        ignorar: (id) => `/financas/app/notificacoes/${id}/ignorar`,
    };
    // Plugin nativo do app Android (Capacitor). No navegador comum ele não existe.
    const Leitor = window.Capacitor?.isNativePlatform?.() ? window.Capacitor.Plugins?.NotificacoesBanco : null;
    let notificacaoAtual = null;
    const CSRF = document.querySelector('meta[name="csrf-token"]').content;
    const $ = (id) => document.getElementById(id);
    const brl = (v) => (v < 0 ? '−' : '') + 'R$ ' + Math.abs(v).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dataBR = (iso) => iso ? iso.slice(8, 10) + '/' + iso.slice(5, 7) : '';

    let estado = { mes: new Date().getMonth() + 1, ano: new Date().getFullYear(), dados: null };
    let rascunho = null;
    let textoFalado = '';

    // ── Painel ─────────────────────────────────────────────
    async function carregar() {
        $('aviso').textContent = 'Atualizando…';
        $('aviso').classList.remove('erro');
        try {
            const r = await fetch(`${URLS.resumo}?mes=${estado.mes}&ano=${estado.ano}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (r.redirected || r.status === 401 || r.status === 419) { location.href = URLS.login; return; }
            if (!r.ok) throw new Error('HTTP ' + r.status);
            estado.dados = await r.json();
            desenhar(estado.dados);
            $('aviso').textContent = 'Atualizado em ' + estado.dados.atualizado;
        } catch (e) {
            $('aviso').textContent = 'Sem conexão com o PC. ' + (estado.dados ? 'Mostrando os últimos dados.' : 'Tente de novo quando o servidor estiver ligado.');
            $('aviso').classList.add('erro');
        }
    }

    function desenhar(d) {
        $('mesNome').textContent = d.mes_nome;
        const n = d.numeros;
        const secoes = [];

        secoes.push(`<section class="card hero">
            <div class="rot">Saldo em conta</div>
            <div class="valor num">${brl(n.saldo_conta)}</div>
            <div class="linha"><span>Previsão no fim do mês</span><b class="num">${brl(n.previsao_fim_mes)}</b></div>
        </section>`);

        secoes.push(`<div class="duo">
            <section class="card"><h2>Entradas</h2><div class="valor num pos">${brl(n.entradas_realizadas)}</div>
                <div class="sub num">faltam ${brl(n.entradas_faltam)}</div></section>
            <section class="card"><h2>Saídas</h2><div class="valor num neg">${brl(n.saidas_realizadas)}</div>
                <div class="sub num">faltam ${brl(n.saidas_faltam)}</div></section>
        </div>`);

        if (d.notificacoes?.length) {
            secoes.push(`<section class="card"><h2>Do banco, para conferir (${d.notificacoes.length})</h2><ul class="lista">${d.notificacoes.map((n) => {
                const r = n.rascunho || {};
                const onde = r.destino === 'cartao' ? 'Cartão' + (r.tipo_compra === 'parcelada' ? ` ${r.numero_parcelas}x` : '') : (r.tipo === 'receita' ? 'Receita na conta' : 'Conta');
                return `<li><div class="desc"><b>${esc(r.descricao || n.titulo || n.app)}</b>
                    <small>${esc(n.recebida_em)} · ${esc(n.app)} · ${esc(onde)}</small>
                    <small style="display:block;margin-top:2px">${esc(n.texto)}</small>
                    <div class="botoes" style="margin-top:8px">
                        <button type="button" class="btn sec2" style="padding:8px" data-ignorar="${n.id}">Ignorar</button>
                        <button type="button" class="btn pri" style="padding:8px" data-conferir="${n.id}">Conferir</button>
                    </div></div>
                    <span class="v num ${r.tipo === 'receita' ? 'pos' : ''}">${brl((r.tipo === 'receita' ? 1 : -1) * (r.valor || 0))}</span></li>`;
            }).join('')}</ul></section>`);
        }

        if (d.insights.length) {
            secoes.push(`<section class="card"><h2>Insights</h2><ul class="insights">${d.insights.map((i) =>
                `<li class="${esc(i.nivel)}"><span class="dot"></span><span>${esc(i.texto)}</span></li>`).join('')}</ul></section>`);
        }

        if (d.categorias.length) {
            const max = Math.max(...d.categorias.map((c) => Math.max(c.valor, c.media)));
            secoes.push(`<section class="card"><h2>Gastos por categoria</h2><div class="barras">${d.categorias.slice(0, 8).map((c) => `
                <div class="barra">
                    <div class="topo"><span>${esc(c.categoria)}</span><b class="num">${brl(c.valor)}</b></div>
                    <div class="trilho"><div class="cheio" style="width:${(c.valor / max * 100).toFixed(1)}%"></div>
                        ${c.media > 0 ? `<div class="marca" style="left:calc(${(c.media / max * 100).toFixed(1)}% - 1px)"></div>` : ''}</div>
                </div>`).join('')}</div>
                <div class="legenda"><i></i> média dos 3 meses anteriores</div></section>`);
        }

        if (d.cartoes.length) {
            secoes.push(`<section class="card"><h2>Cartões</h2><div class="barras">${d.cartoes.map((c) => {
                const pct = c.limite > 0 ? Math.min(100, c.limite_usado / c.limite * 100) : 0;
                return `<div class="barra">
                    <div class="topo"><span>${esc(c.nome)} · fatura do mês</span><b class="num">${brl(c.fatura_mes)}</b></div>
                    <div class="trilho"><div class="cheio ${pct >= 90 ? 'estourou' : ''}" style="width:${pct.toFixed(1)}%"></div></div>
                    <div class="rodape num">Limite usado ${brl(c.limite_usado)} de ${brl(c.limite)} · vence dia ${esc(c.dia_vencimento)}</div>
                </div>`;
            }).join('')}</div></section>`);
        }

        if (d.limites.length) {
            secoes.push(`<section class="card"><h2>Tetos de gasto</h2><div class="barras">${d.limites.map((l) => {
                const pct = l.limite > 0 ? l.gasto / l.limite * 100 : 0;
                return `<div class="barra">
                    <div class="topo"><span>${esc(l.categoria)}</span><b class="num">${brl(l.gasto)} / ${brl(l.limite)}</b></div>
                    <div class="trilho"><div class="cheio ${pct > 100 ? 'estourou' : ''}" style="width:${Math.min(100, pct).toFixed(1)}%"></div></div>
                </div>`;
            }).join('')}</div></section>`);
        }

        secoes.push(`<section class="card"><h2>Últimos lançamentos</h2>${d.ultimos.length ? `<ul class="lista">${d.ultimos.map((l) => `
            <li><div class="desc"><b>${esc(l.descricao)}</b><small>${dataBR(l.data)} · ${esc(l.origem === 'conta' ? 'Conta' : l.origem)}${l.categoria ? ' · ' + esc(l.categoria) : ''}</small></div>
            <span class="v num ${l.valor >= 0 ? 'pos' : ''}">${brl(l.valor)}</span></li>`).join('')}</ul>` : '<p class="vazio">Nada lançado ainda.</p>'}</section>`);

        if (Leitor) secoes.push('<section class="card" id="cardLeitor"><h2>Leitor de notificações</h2><p class="vazio">Carregando…</p></section>');

        $('painel').innerHTML = secoes.join('');
        if (Leitor) desenharLeitor();

        $('listaCategorias').innerHTML = d.opcoes.categorias.map((c) => `<option value="${esc(c)}">`).join('');
        $('fCartao').innerHTML = d.opcoes.cartoes.map((c) => `<option value="${c.id}">${esc(c.nome)}</option>`).join('');
    }

    // ── Notificações do banco ──────────────────────────────
    function conferirNotificacao(id) {
        const n = estado.dados?.notificacoes?.find((x) => x.id === id);
        if (!n) return;
        abrir('etapaConfere');
        preencher(n.rascunho, `${n.app}: ${n.texto}`);
        notificacaoAtual = id;
    }

    async function ignorarNotificacao(id) {
        try {
            await postJson(URLS.ignorar(id), {});
            estado.dados.notificacoes = estado.dados.notificacoes.filter((x) => x.id !== id);
            desenhar(estado.dados);
        } catch (e) { toast(e.message); }
    }

    async function desenharLeitor() {
        const card = $('cardLeitor');
        if (!card) return;
        let s;
        try { s = await Leitor.status(); } catch (e) { card.innerHTML = '<h2>Leitor de notificações</h2><p class="vazio">Erro: ' + esc(e.message) + '</p>'; return; }

        const linhas = [];
        if (!s.permitido) {
            linhas.push(`<p class="vazio" style="margin-bottom:10px">O Android precisa liberar o acesso às notificações para o app ler os avisos do banco.</p>
                <button type="button" class="btn pri" data-leitor="permissao" style="width:100%">Liberar acesso às notificações</button>`);
        } else if (!s.configurado) {
            linhas.push(`<p class="vazio" style="margin-bottom:10px">Acesso liberado. Falta ligar este celular ao servidor.</p>
                <button type="button" class="btn pri" data-leitor="conectar" style="width:100%">Conectar este celular</button>`);
        } else {
            linhas.push(`<p style="font-size:14px;margin-bottom:10px">Ligado. ${s.pendentesEnvio ? `${s.pendentesEnvio} aviso(s) esperando o PC.` : 'Nada esperando envio.'}</p>`);
            if (s.ultimoErro) linhas.push(`<p class="aviso erro" style="text-align:left">${esc(s.ultimoErro)}</p>`);
        }

        const apps = s.apps || [];
        linhas.push(`<p class="vazio" style="margin:12px 0 6px">Ler só destes apps (só avisos com “R$”):</p><ul class="lista">${apps.map((a) => `
            <li><label class="desc" style="display:flex;gap:10px;align-items:center;cursor:pointer">
                <input type="checkbox" data-app="${esc(a.pacote)}" ${a.ativo ? 'checked' : ''} style="width:20px;height:20px">
                <span><b>${esc(a.nome || a.pacote)}</b><small>${a.instalado ? 'instalado' : 'não instalado'}${a.visto ? ' · último aviso ' + esc(a.visto) : ''}</small></span>
            </label></li>`).join('')}</ul>`);
        if (s.configurado) linhas.push('<button type="button" class="btn sec2" data-leitor="enviar" style="width:100%;margin-top:10px">Enviar agora</button>');

        card.innerHTML = '<h2>Leitor de notificações</h2>' + linhas.join('');
    }

    async function acaoLeitor(acao) {
        try {
            if (acao === 'permissao') { await Leitor.abrirPermissao(); return; }
            if (acao === 'conectar') {
                const res = await postJson(URLS.dispositivo, { nome: 'Android' });
                await Leitor.configurar({ endpoint: res.endpoint, token: res.token });
                toast('Celular conectado.');
            }
            if (acao === 'enviar') { const r = await Leitor.enviarAgora(); toast(r.enviados ? `${r.enviados} aviso(s) enviados.` : 'Nada para enviar.'); carregar(); }
        } catch (e) { toast(e.message); }
        desenharLeitor();
    }

    async function salvarAppsLeitor() {
        const pacotes = [...document.querySelectorAll('#cardLeitor [data-app]')].filter((c) => c.checked).map((c) => c.dataset.app);
        try { await Leitor.definirApps({ pacotes }); } catch (e) { toast(e.message); }
    }

    function mudarMes(delta) {
        let m = estado.mes + delta, a = estado.ano;
        if (m < 1) { m = 12; a--; } if (m > 12) { m = 1; a++; }
        estado.mes = m; estado.ano = a;
        carregar();
    }

    // ── Folha de lançamento ────────────────────────────────
    function abrir(etapa) {
        $('camada').classList.add('aberta');
        mostrarEtapa(etapa);
    }
    function fechar() {
        $('camada').classList.remove('aberta');
        pararEscuta();
    }
    function mostrarEtapa(etapa) {
        for (const id of ['etapaFala', 'etapaResposta', 'etapaConfere']) $(id).classList.toggle('oculto', id !== etapa);
    }
    function toast(msg) {
        const t = $('toast'); t.textContent = msg; t.classList.add('on');
        clearTimeout(toast.t); toast.t = setTimeout(() => t.classList.remove('on'), 3200);
    }

    // ── Voz (Web Speech API do Chrome) ─────────────────────
    const Reconhecedor = window.SpeechRecognition || window.webkitSpeechRecognition;
    let rec = null;

    function pararEscuta() {
        if (rec) { try { rec.abort(); } catch {} rec = null; }
        $('btnMic').classList.remove('ouvindo');
    }

    function ouvir() {
        abrir('etapaFala');
        if (!Reconhecedor) {
            $('falaTitulo').textContent = 'Digite o lançamento';
            $('falado').textContent = 'Este navegador não tem reconhecimento de voz. Use o teclado (o microfone do teclado do Android também funciona aqui).';
            $('textoLivre').focus();
            return;
        }
        pararEscuta();
        textoFalado = '';
        $('falaTitulo').textContent = 'Ouvindo…';
        $('falado').textContent = 'Fale agora.';
        $('btnMic').classList.add('ouvindo');

        rec = new Reconhecedor();
        rec.lang = 'pt-BR';
        rec.interimResults = true;
        rec.maxAlternatives = 1;
        rec.continuous = false;
        rec.onresult = (ev) => {
            let txt = '';
            for (const r of ev.results) txt += r[0].transcript;
            textoFalado = txt.trim();
            $('falado').textContent = '“' + textoFalado + '”';
            $('textoLivre').value = textoFalado;
        };
        rec.onerror = (ev) => {
            $('falaTitulo').textContent = 'Não consegui ouvir';
            $('falado').textContent = ev.error === 'not-allowed'
                ? 'Permita o microfone para este site nas configurações do Chrome.'
                : 'Toque em Falar para tentar de novo ou digite abaixo.';
        };
        rec.onend = () => {
            $('btnMic').classList.remove('ouvindo');
            rec = null;
            if (textoFalado) interpretar(textoFalado);
            else if ($('falaTitulo').textContent === 'Ouvindo…') { $('falaTitulo').textContent = 'Fale o lançamento'; $('falado').textContent = 'Não ouvi nada. Toque em Falar ou digite abaixo.'; }
        };
        try { rec.start(); } catch { pararEscuta(); }
    }

    async function postJson(url, corpo) {
        const r = await fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify(corpo),
        });
        if (r.status === 401 || r.status === 419) { location.href = URLS.login; throw new Error('sessão expirada'); }
        const json = await r.json().catch(() => ({}));
        if (!r.ok) throw new Error(json.message || ('Erro ' + r.status));
        return json;
    }

    async function interpretar(texto) {
        texto = (texto || '').trim();
        if (!texto) { $('textoLivre').focus(); return; }
        $('falaTitulo').textContent = 'Entendendo…';
        $('falado').textContent = '“' + texto + '”';
        $('interpretar').disabled = true;
        try {
            const res = await postJson(URLS.interpretar, { texto });
            if (res.tipo === 'transacao') {
                notificacaoAtual = null;
                preencher(res.rascunho, texto);
                mostrarEtapa('etapaConfere');
            } else if (res.tipo === 'comando') {
                $('respostaTexto').textContent = res.resposta;
                mostrarEtapa('etapaResposta');
            } else {
                $('falaTitulo').textContent = 'Não entendi';
                $('falado').textContent = res.erro || 'Tente de outro jeito.';
            }
        } catch (e) {
            $('falaTitulo').textContent = 'Falhou';
            $('falado').textContent = navigator.onLine ? e.message : 'Sem internet. Tente de novo depois.';
        } finally {
            $('interpretar').disabled = false;
        }
    }

    // ── Formulário de confirmação ──────────────────────────
    function seg(id, valor) {
        for (const b of $(id).querySelectorAll('button')) b.classList.toggle('on', b.dataset.v === valor);
    }
    const valorSeg = (id) => $(id).querySelector('button.on')?.dataset.v;

    function ajustarVisibilidade() {
        const cartao = valorSeg('segDestino') === 'cartao';
        $('blocoCartao').classList.toggle('oculto', !cartao);
        $('segTipo').classList.toggle('oculto', cartao);
        if (cartao) seg('segTipo', 'despesa');
        $('blocoParcelas').classList.toggle('oculto', valorSeg('segCompra') !== 'parcelada');
    }

    function preencher(r, texto) {
        rascunho = r;
        const temCartao = (estado.dados?.opcoes.cartoes.length ?? 0) > 0;
        $('segDestino').querySelector('[data-v="cartao"]').disabled = !temCartao;
        $('faladoConfere').textContent = '“' + texto + '”';
        seg('segDestino', r.destino);
        seg('segTipo', r.tipo);
        seg('segCompra', r.tipo_compra || 'avista');
        $('fValor').value = Number(r.valor).toFixed(2).replace('.', ',');
        $('fData').value = r.data;
        $('fDescricao').value = r.descricao;
        $('fCategoria').value = r.categoria || '';
        if (r.cartao_id) $('fCartao').value = String(r.cartao_id);
        $('fParcelas').value = r.numero_parcelas > 1 ? r.numero_parcelas : 2;
        ajustarVisibilidade();
    }

    function lerValor(txt) {
        txt = String(txt).trim().replace(/[R$\s]/g, '');
        if (txt.includes(',')) txt = txt.replace(/\./g, '').replace(',', '.');
        return parseFloat(txt);
    }

    async function lancar(ev) {
        ev.preventDefault();
        const destino = valorSeg('segDestino');
        const tipoCompra = valorSeg('segCompra');
        const corpo = {
            destino,
            tipo: destino === 'cartao' ? 'despesa' : valorSeg('segTipo'),
            valor: lerValor($('fValor').value),
            data: $('fData').value,
            descricao: $('fDescricao').value.trim(),
            categoria: $('fCategoria').value.trim() || null,
            subcategoria: rascunho?.subcategoria ?? null,
            notificacao_id: notificacaoAtual,
        };
        if (destino === 'cartao') {
            corpo.cartao_id = Number($('fCartao').value);
            corpo.tipo_compra = tipoCompra;
            corpo.numero_parcelas = tipoCompra === 'parcelada' ? Number($('fParcelas').value || 2) : 1;
        }
        if (!(corpo.valor > 0)) { toast('Valor inválido.'); $('fValor').focus(); return; }

        $('btnLancar').disabled = true;
        try {
            const res = await postJson(URLS.lancar, corpo);
            notificacaoAtual = null;
            fechar();
            toast('✓ ' + res.mensagem);
            if (navigator.vibrate) navigator.vibrate(30);
            carregar();
        } catch (e) {
            toast(e.message);
        } finally {
            $('btnLancar').disabled = false;
        }
    }

    // ── Eventos ────────────────────────────────────────────
    for (const id of ['segDestino', 'segTipo', 'segCompra']) {
        $(id).addEventListener('click', (e) => {
            const b = e.target.closest('button'); if (!b || b.disabled) return;
            seg(id, b.dataset.v); ajustarVisibilidade();
        });
    }
    $('btnMic').addEventListener('click', () => (rec ? pararEscuta() : ouvir()));
    $('falarDeNovo').addEventListener('click', ouvir);
    $('btnTexto').addEventListener('click', () => {
        pararEscuta(); abrir('etapaFala');
        $('falaTitulo').textContent = 'Digite o lançamento';
        $('falado').textContent = 'Ex.: “uber 23,50 ontem” · “tênis 600 em 3x no cartão” · “fatura do cartão”';
        $('textoLivre').value = ''; $('textoLivre').focus();
    });
    $('interpretar').addEventListener('click', () => interpretar($('textoLivre').value));
    $('textoLivre').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); interpretar($('textoLivre').value); } });
    $('etapaConfere').addEventListener('submit', lancar);
    $('veu').addEventListener('click', fechar);
    document.querySelectorAll('[data-fechar]').forEach((b) => b.addEventListener('click', fechar));
    $('painel').addEventListener('click', (e) => {
        const b = e.target.closest('button'); if (!b) return;
        if (b.dataset.conferir) conferirNotificacao(Number(b.dataset.conferir));
        else if (b.dataset.ignorar) ignorarNotificacao(Number(b.dataset.ignorar));
        else if (b.dataset.leitor) acaoLeitor(b.dataset.leitor);
    });
    $('painel').addEventListener('change', (e) => { if (e.target.dataset.app !== undefined) salvarAppsLeitor(); });
    $('mesAnt').addEventListener('click', () => mudarMes(-1));
    $('mesProx').addEventListener('click', () => mudarMes(1));
    $('recarregar').addEventListener('click', carregar);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') carregar(); });

    carregar();
    if (new URLSearchParams(location.search).get('voz') === '1') ouvir();

    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/financas-sw.js', { scope: '/financas/app' }).catch((e) => console.warn('SW:', e));
    }
})();
</script>
</body>
</html>
