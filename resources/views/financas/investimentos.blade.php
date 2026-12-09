<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Investimentos | Finanças de Casa</title>
    <link rel="stylesheet" href="{{ asset('css/home.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@600;700;800&family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="{{ asset('js/sidebar.js') }}"></script>
    <style>
        .dashboard-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.25rem; margin-bottom: 2rem; }
        .stat-card { background: white; padding: 1.25rem; border-radius: 1rem; display: flex; flex-direction: column; gap: 0.25rem; }
        .stat-label { font-size: 0.75rem; color: var(--text-muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.025em; }
        .stat-value { font-size: 1.25rem; font-weight: 700; }
        .stat-sub { font-size: 0.75rem; color: var(--text-muted); }

        .inv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(380px, 1fr)); gap: 1.5rem; }
        .inv-card { background: white; border: 1px solid var(--fin-border, #e6e3db); border-radius: 1rem; padding: 1.25rem 1.35rem; display: flex; flex-direction: column; gap: 0.9rem; }
        .inv-card.inativo { opacity: 0.6; }
        .inv-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 0.75rem; }
        .inv-nome { font-weight: 700; font-size: 1.15rem; }
        .inv-meta { font-size: 0.8rem; color: var(--text-muted); margin-top: 0.15rem; }
        .chip { display: inline-block; font-size: 0.7rem; font-weight: 700; padding: 0.15rem 0.5rem; border-radius: 999px; background: #ecfdf5; color: #065f46; margin-right: 0.35rem; }
        .inv-nums { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; }
        .inv-num span { display: block; font-size: 0.7rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600; }
        .inv-num strong { font-size: 1.05rem; font-family: 'JetBrains Mono', monospace; }
        .inv-acoes { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .btn { border: none; padding: 0.5rem 0.9rem; border-radius: 0.5rem; cursor: pointer; font-weight: 600; font-size: 0.85rem; font-family: inherit; }
        .btn-aporte { background: #0f5132; color: white; }
        .btn-resgate { background: #fef3c7; color: #92400e; }
        .btn-leve { background: #f3f4f6; color: #374151; }
        .btn-primary { background: #0f5132; color: white; }
        .btn-x { color: #9ca3af; border: none; background: none; cursor: pointer; font-size: 1.1rem; line-height: 1; }
        .btn-x:hover { color: #ef4444; }
        .mov-list { list-style: none; margin: 0; padding: 0; max-height: 260px; overflow: auto; border-top: 1px solid #f0eee8; }
        .mov-item { display: grid; grid-template-columns: 82px 1fr auto auto; gap: 0.6rem; align-items: center; padding: 0.45rem 0.25rem; border-bottom: 1px solid #f5f3ee; font-size: 0.85rem; }
        .mov-data { color: var(--text-muted); font-family: 'JetBrains Mono', monospace; font-size: 0.78rem; }
        .mov-valor { font-family: 'JetBrains Mono', monospace; font-weight: 600; }
        .mov-valor.aporte { color: #0f766e; }
        .mov-valor.resgate { color: #b45309; }
        .mov-desc small { display: block; color: var(--text-muted); font-size: 0.72rem; }
        .secao { margin-top: 2.25rem; }
        .secao h2 { font-size: 1.05rem; margin-bottom: 0.35rem; }
        .secao p.ajuda { font-size: 0.85rem; color: var(--text-muted); margin-bottom: 0.9rem; }
        table.sug { width: 100%; border-collapse: collapse; background: white; border-radius: 0.75rem; overflow: hidden; font-size: 0.85rem; }
        table.sug th, table.sug td { padding: 0.55rem 0.75rem; text-align: left; border-bottom: 1px solid #f0eee8; }
        table.sug th { font-size: 0.72rem; text-transform: uppercase; color: var(--text-muted); background: #faf9f6; }
        table.sug form { display: flex; gap: 0.4rem; align-items: center; flex-wrap: wrap; }
        table.sug select { padding: 0.3rem 0.4rem; border-radius: 0.4rem; border: 1px solid #d1d5db; font-size: 0.8rem; }
        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.5); backdrop-filter: blur(4px); display: none; justify-content: center; align-items: center; z-index: 2000; }
        .modal { background: white; width: 100%; max-width: 440px; border-radius: 1rem; padding: 1.5rem; max-height: 92vh; overflow: auto; }
        .modal h3 { margin-bottom: 1rem; }
        .modal-footer { margin-top: 1.25rem; display: flex; justify-content: flex-end; gap: 0.5rem; }
        .form-group { margin-bottom: 0.85rem; }
        .form-label { display: block; font-size: 0.8rem; font-weight: 600; margin-bottom: 0.3rem; }
        .form-input { width: 100%; padding: 0.6rem; border: 1px solid #d1d5db; border-radius: 0.5rem; font-size: 0.9rem; font-family: inherit; box-sizing: border-box; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 0.75rem; }
        .check { display: flex; gap: 0.5rem; align-items: flex-start; font-size: 0.85rem; }
        .check small { display: block; color: var(--text-muted); }
        .alert { padding: 0.75rem 1rem; border-radius: 0.6rem; margin-bottom: 1rem; font-size: 0.9rem; }
        .alert-success { background: #ecfdf5; color: #065f46; }
        .alert-erro { background: #fef2f2; color: #991b1b; }
        .vazio { text-align: center; color: var(--text-muted); padding: 3rem 1rem; background: white; border-radius: 1rem; }
        @media (max-width: 640px) { .inv-grid { grid-template-columns: 1fr; } .inv-nums { grid-template-columns: 1fr 1fr; } }
    </style>
    <link rel="stylesheet" href="{{ asset('css/financas-theme.css') }}">
</head>
<body>
    <div class="layout">
        <aside class="sidebar">
            <div class="sidebar-header">
                <h2>Financeiro</h2>
                <button type="button" class="sidebar-toggle-btn js-toggle-sidebar" title="Ocultar barra lateral (Ctrl + \)">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="9" y1="3" x2="9" y2="21"></line><path d="M15 9l-3 3 3 3"></path></svg>
                </button>
            </div>
            <nav class="sidebar-nav">
                <a href="{{ route('home') }}" class="nav-item">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                    <span>Dashboard</span>
                </a>
                <div class="nav-section">
                    <p class="nav-section-title">Financeiro</p>
                    <a href="{{ route('financas.index') }}" class="nav-item">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
                        <span>Finanças de Casa</span>
                    </a>
                    <a href="{{ route('investimentos.index') }}" class="nav-item active">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
                        <span>Investimentos</span>
                    </a>
                    <a href="{{ route('categorias.index') }}" class="nav-item">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>
                        <span>Categorias</span>
                    </a>
                    <a href="{{ route('financas.mercado.index') }}" class="nav-item">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"></circle><circle cx="20" cy="21" r="1"></circle><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path></svg>
                        <span>Supermercado & NFs</span>
                    </a>
                    <a href="{{ route('cartoes.index') }}" class="nav-item">
                        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
                        <span>Meus Cartões</span>
                    </a>
                </div>
            </nav>
        </aside>

        <main class="main-content">
            <header class="content-header" style="display: flex; align-items: flex-start; gap: 1rem;">
                <button type="button" class="btn-toggle-sidebar js-toggle-sidebar" title="Alternar barra lateral (Ctrl + \)">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
                </button>
                <div style="flex: 1;">
                    <div class="header-breadcrumb">
                        <a href="{{ route('financas.index') }}">Finanças</a>
                        <span>/</span>
                        <span>Investimentos</span>
                    </div>
                    <h1>Investimentos</h1>
                    <p>Aporte sai da conta corrente, resgate volta para ela</p>
                </div>
                <button type="button" class="btn btn-primary" onclick="abrirModal('modalNovo')">+ Novo investimento</button>
            </header>

            <div class="content-body">
                @if(session('success'))
                    <div class="alert alert-success">{{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="alert alert-erro">{{ $errors->first() }}</div>
                @endif

                <div class="dashboard-grid">
                    <div class="stat-card balance">
                        <span class="stat-label">Total investido hoje</span>
                        <span class="stat-value">R$ {{ number_format($totalAtual, 2, ',', '.') }}</span>
                        <span class="stat-sub">Soma do valor atual dos investimentos ativos</span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Saldo em conta corrente</span>
                        <span class="stat-value" style="color: {{ $saldoConta >= 0 ? 'var(--success)' : 'var(--danger)' }}">R$ {{ number_format($saldoConta, 2, ',', '.') }}</span>
                        <span class="stat-sub">Já com aportes e resgates lançados</span>
                    </div>
                    <div class="stat-card">
                        <span class="stat-label">Patrimônio (conta + investido)</span>
                        <span class="stat-value">R$ {{ number_format($saldoConta + $totalAtual, 2, ',', '.') }}</span>
                        <span class="stat-sub">&nbsp;</span>
                    </div>
                </div>

                @if($investimentos->isEmpty())
                    <div class="vazio">
                        Nenhum investimento cadastrado ainda.<br><br>
                        <button type="button" class="btn btn-primary" onclick="abrirModal('modalNovo')">+ Cadastrar o primeiro</button>
                    </div>
                @else
                    <div class="inv-grid">
                        @foreach($investimentos as $inv)
                            @php
                                $liquido = $inv->totalAplicadoLiquido();
                                $temHistorico = $inv->movimentos->isNotEmpty();
                                $rendimento = (float) $inv->valor_atual - $liquido;
                            @endphp
                            <div class="inv-card {{ $inv->ativo ? '' : 'inativo' }}">
                                <div class="inv-head">
                                    <div>
                                        <div class="inv-nome">{{ $inv->nome }}</div>
                                        <div class="inv-meta">
                                            <span class="chip">{{ $inv->tipo }}</span>
                                            @if(!$inv->ativo)<span class="chip" style="background:#f3f4f6;color:#6b7280">encerrado</span>@endif
                                            {{ collect([$inv->instituicao, $inv->rentabilidade, $inv->liquidez ? 'liquidez ' . $inv->liquidez : null, $inv->vencimento ? 'vence ' . $inv->vencimento->format('d/m/Y') : null])->filter()->implode(' · ') }}
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-leve" style="padding: 0.3rem 0.6rem;" onclick='abrirEditar(@json($inv))'>Editar</button>
                                </div>

                                <div class="inv-nums">
                                    <div class="inv-num">
                                        <span>Valor atual</span>
                                        <strong>R$ {{ number_format((float) $inv->valor_atual, 2, ',', '.') }}</strong>
                                        <small class="inv-meta">{{ $inv->valor_atual_em ? 'em ' . $inv->valor_atual_em->format('d/m/Y') : '' }}</small>
                                    </div>
                                    <div class="inv-num">
                                        <span>Aplicado líquido</span>
                                        <strong>{{ $temHistorico ? 'R$ ' . number_format($liquido, 2, ',', '.') : '—' }}</strong>
                                        <small class="inv-meta">aportes − resgates</small>
                                    </div>
                                    <div class="inv-num">
                                        <span>Rendimento</span>
                                        <strong style="color: {{ $rendimento >= 0 ? 'var(--success)' : 'var(--danger)' }}">{{ $temHistorico ? 'R$ ' . number_format($rendimento, 2, ',', '.') : '—' }}</strong>
                                        <small class="inv-meta">{{ $temHistorico ? 'valor atual − aplicado' : 'ligue o histórico abaixo' }}</small>
                                    </div>
                                </div>

                                @if($inv->ativo)
                                    <div class="inv-acoes">
                                        <button type="button" class="btn btn-aporte" onclick="abrirMov({{ $inv->id }}, 'aporte', @js($inv->nome), {{ (float) $inv->valor_atual }})">+ Aportar</button>
                                        <button type="button" class="btn btn-resgate" onclick="abrirMov({{ $inv->id }}, 'resgate', @js($inv->nome), {{ (float) $inv->valor_atual }})">− Resgatar</button>
                                        <button type="button" class="btn btn-leve" onclick="abrirValor({{ $inv->id }}, @js($inv->nome), {{ (float) $inv->valor_atual }})">Atualizar valor (rendeu)</button>
                                    </div>
                                @endif

                                @if($temHistorico)
                                    <ul class="mov-list">
                                        @foreach($inv->movimentos as $mov)
                                            <li class="mov-item">
                                                <span class="mov-data">{{ $mov->data->format('d/m/Y') }}</span>
                                                <span class="mov-desc">
                                                    {{ $mov->tipo === 'aporte' ? 'Aporte' : 'Resgate' }}
                                                    <small>
                                                        @if($mov->transacao)
                                                            {{ $mov->transacao_criada ? 'lançado na conta' : 'do extrato: ' . $mov->transacao->descricao }}
                                                        @else
                                                            fora da conta corrente
                                                        @endif
                                                        {{ $mov->observacao ? ' · ' . $mov->observacao : '' }}
                                                    </small>
                                                </span>
                                                <span class="mov-valor {{ $mov->tipo }}">{{ $mov->tipo === 'aporte' ? '+' : '−' }} R$ {{ number_format((float) $mov->valor, 2, ',', '.') }}</span>
                                                <form action="{{ route('investimentos.movimentos.destroy', $mov->id) }}" method="POST"
                                                      onsubmit="return confirm(@js($mov->transacao_criada ? 'Apagar este movimento? O lançamento na conta corrente também será apagado.' : 'Desligar este movimento? O lançamento do extrato continua na conta corrente.'))">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" class="btn-x" title="{{ $mov->transacao_criada ? 'Apagar (some da conta também)' : 'Desligar do investimento' }}">&times;</button>
                                                </form>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                @if($sugestoes->isNotEmpty() && $investimentos->where('ativo', true)->isNotEmpty())
                    <div class="secao">
                        <h2>Lançamentos da conta que parecem aplicação ou resgate</h2>
                        <p class="ajuda">Vieram do extrato ou foram lançados à mão. Ligue ao investimento para entrarem no histórico e saírem das receitas/despesas do mês. Por padrão não mexe no valor atual (ele já reflete o passado); marque "somar" só se for um movimento novo que ainda não está no valor atual.</p>
                        <table class="sug">
                            <thead><tr><th>Data</th><th>Descrição</th><th>Valor</th><th>Ligar a</th></tr></thead>
                            <tbody>
                                @foreach($sugestoes as $t)
                                    <tr>
                                        <td>{{ \Carbon\Carbon::parse($t->data)->format('d/m/Y') }}</td>
                                        <td>{{ $t->descricao }}<br><small class="inv-meta">{{ $t->tipo === 'despesa' ? 'vira aporte' : 'vira resgate' }}{{ $t->categoria ? ' · ' . $t->categoria : '' }}</small></td>
                                        <td class="mov-valor {{ $t->tipo === 'despesa' ? 'aporte' : 'resgate' }}">{{ $t->tipo === 'despesa' ? '−' : '+' }} R$ {{ number_format((float) $t->valor, 2, ',', '.') }}</td>
                                        <td>
                                            <form action="{{ route('investimentos.vincular') }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="transacao_id" value="{{ $t->id }}">
                                                <select name="investimento_id">
                                                    @foreach($investimentos->where('ativo', true) as $inv)
                                                        <option value="{{ $inv->id }}">{{ $inv->nome }}</option>
                                                    @endforeach
                                                </select>
                                                <label class="inv-meta" style="display:flex;gap:0.25rem;align-items:center;"><input type="checkbox" name="somar_ao_valor" value="1"> somar</label>
                                                <button type="submit" class="btn btn-leve" style="padding: 0.3rem 0.6rem;">Ligar</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </main>
    </div>

    {{-- Novo investimento --}}
    <div id="modalNovo" class="modal-overlay">
        <div class="modal">
            <h3>Novo investimento</h3>
            <form action="{{ route('investimentos.store') }}" method="POST">
                @csrf
                <div class="form-group">
                    <label class="form-label">Nome</label>
                    <input type="text" name="nome" class="form-input" required placeholder="Ex.: CDB Nubank">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tipo</label>
                        <select name="tipo" class="form-input">
                            @foreach($tipos as $tp)<option value="{{ $tp }}">{{ $tp }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Valor atual (R$)</label>
                        <input type="number" step="0.01" min="0" name="valor_atual" class="form-input" placeholder="0,00">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Instituição</label>
                        <input type="text" name="instituicao" class="form-input" placeholder="Ex.: Nubank">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Rentabilidade</label>
                        <input type="text" name="rentabilidade" class="form-input" placeholder="Ex.: 100% do CDI">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Liquidez</label>
                        <input type="text" name="liquidez" class="form-input" placeholder="Ex.: diária">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Vencimento</label>
                        <input type="date" name="vencimento" class="form-input">
                    </div>
                </div>
                <p class="inv-meta">O valor atual é o que já está aplicado hoje; ele não gera lançamento na conta corrente. Para dinheiro novo saindo da conta, use "Aportar" depois.</p>
                <div class="modal-footer">
                    <button type="button" class="btn btn-leve" onclick="fecharModal('modalNovo')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Cadastrar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Editar --}}
    <div id="modalEditar" class="modal-overlay">
        <div class="modal">
            <h3>Editar investimento</h3>
            <form id="formEditar" method="POST">
                @csrf @method('PUT')
                <div class="form-group">
                    <label class="form-label">Nome</label>
                    <input type="text" name="nome" id="ed_nome" class="form-input" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tipo</label>
                        <select name="tipo" id="ed_tipo" class="form-input">
                            @foreach($tipos as $tp)<option value="{{ $tp }}">{{ $tp }}</option>@endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Valor atual (R$)</label>
                        <input type="number" step="0.01" min="0" name="valor_atual" id="ed_valor" class="form-input">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Instituição</label>
                        <input type="text" name="instituicao" id="ed_inst" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Rentabilidade</label>
                        <input type="text" name="rentabilidade" id="ed_rent" class="form-input">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Liquidez</label>
                        <input type="text" name="liquidez" id="ed_liq" class="form-input">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Vencimento</label>
                        <input type="date" name="vencimento" id="ed_venc" class="form-input">
                    </div>
                </div>
                <label class="check"><input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" id="ed_ativo"> <span>Ativo<small>Desmarque quando resgatar tudo e encerrar.</small></span></label>
                <div class="modal-footer" style="justify-content: space-between;">
                    <button type="button" class="btn btn-leve" style="color:#b91c1c" onclick="excluirInvestimento()">Excluir</button>
                    <div style="display:flex; gap:0.5rem;">
                        <button type="button" class="btn btn-leve" onclick="fecharModal('modalEditar')">Cancelar</button>
                        <button type="submit" class="btn btn-primary">Salvar</button>
                    </div>
                </div>
            </form>
            <form id="formExcluir" method="POST" style="display:none">@csrf @method('DELETE')</form>
        </div>
    </div>

    {{-- Aporte / resgate --}}
    <div id="modalMov" class="modal-overlay">
        <div class="modal">
            <h3 id="movTitulo">Aporte</h3>
            <form id="formMov" method="POST">
                @csrf
                <input type="hidden" name="tipo" id="movTipo">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Valor (R$)</label>
                        <input type="number" step="0.01" min="0.01" name="valor" id="movValor" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Data</label>
                        <input type="date" name="data" class="form-input" value="{{ now()->toDateString() }}" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Observação</label>
                    <input type="text" name="observacao" class="form-input" placeholder="Opcional">
                </div>
                <label class="check">
                    <input type="hidden" name="lancar_na_conta" value="0">
                    <input type="checkbox" name="lancar_na_conta" value="1" checked>
                    <span id="movCheckTxt">Lançar na conta corrente</span>
                </label>
                <p class="inv-meta" id="movAjuda" style="margin-top:0.6rem"></p>
                <div class="modal-footer">
                    <button type="button" class="btn btn-leve" onclick="fecharModal('modalMov')">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="movBotao">Confirmar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Atualizar valor --}}
    <div id="modalValor" class="modal-overlay">
        <div class="modal">
            <h3>Atualizar valor de <span id="valNome"></span></h3>
            <form id="formValor" method="POST">
                @csrf
                <div class="form-group">
                    <label class="form-label">Valor atual que o banco mostra (R$)</label>
                    <input type="number" step="0.01" min="0" name="valor_atual" id="valValor" class="form-input" required>
                </div>
                <p class="inv-meta">Use quando o investimento render. Não mexe na conta corrente.</p>
                <div class="modal-footer">
                    <button type="button" class="btn btn-leve" onclick="fecharModal('modalValor')">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Salvar</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        const urlBase = @json(url('/financas/investimentos'));
        const brl = v => v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' });

        function abrirModal(id) { document.getElementById(id).style.display = 'flex'; }
        function fecharModal(id) { document.getElementById(id).style.display = 'none'; }

        function abrirEditar(inv) {
            document.getElementById('formEditar').action = urlBase + '/' + inv.id;
            document.getElementById('formExcluir').action = urlBase + '/' + inv.id;
            document.getElementById('ed_nome').value = inv.nome || '';
            document.getElementById('ed_tipo').value = inv.tipo || 'CDB';
            document.getElementById('ed_valor').value = inv.valor_atual || 0;
            document.getElementById('ed_inst').value = inv.instituicao || '';
            document.getElementById('ed_rent').value = inv.rentabilidade || '';
            document.getElementById('ed_liq').value = inv.liquidez || '';
            document.getElementById('ed_venc').value = inv.vencimento ? String(inv.vencimento).substring(0, 10) : '';
            document.getElementById('ed_ativo').checked = !!inv.ativo;
            abrirModal('modalEditar');
        }

        function excluirInvestimento() {
            if (confirm('Excluir este investimento e o histórico dele? Os lançamentos na conta corrente continuam lá.')) {
                document.getElementById('formExcluir').submit();
            }
        }

        function abrirMov(id, tipo, nome, valorAtual) {
            const aporte = tipo === 'aporte';
            document.getElementById('formMov').action = urlBase + '/' + id + '/movimentos';
            document.getElementById('movTipo').value = tipo;
            document.getElementById('movTitulo').textContent = (aporte ? 'Aportar em ' : 'Resgatar de ') + nome;
            document.getElementById('movCheckTxt').textContent = aporte
                ? 'Tirar da conta corrente (lança uma saída)'
                : 'Voltar para a conta corrente (lança uma entrada)';
            document.getElementById('movAjuda').textContent = aporte
                ? 'O valor sai do saldo da conta e soma no investimento. Não conta como despesa do mês.'
                : 'Disponível agora: ' + brl(valorAtual) + '. O valor entra no saldo da conta e sai do investimento. Não conta como receita do mês.';
            const v = document.getElementById('movValor');
            v.value = '';
            if (!aporte) v.max = valorAtual; else v.removeAttribute('max');
            document.getElementById('movBotao').textContent = aporte ? 'Aportar' : 'Resgatar';
            abrirModal('modalMov');
            setTimeout(() => v.focus(), 50);
        }

        function abrirValor(id, nome, valorAtual) {
            document.getElementById('formValor').action = urlBase + '/' + id + '/valor';
            document.getElementById('valNome').textContent = nome;
            document.getElementById('valValor').value = valorAtual;
            abrirModal('modalValor');
        }

        window.addEventListener('click', e => {
            if (e.target.classList && e.target.classList.contains('modal-overlay')) e.target.style.display = 'none';
        });
    </script>
</body>
</html>
