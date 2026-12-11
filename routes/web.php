<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EstudosApiController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\FinancasController;
use App\Http\Controllers\CartoesController;
use App\Http\Controllers\CategoriasController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\TelegramWebhookController;
use App\Http\Controllers\EstudosController;
use App\Http\Controllers\ConcursosController;
use App\Http\Controllers\StudyRoomsController;
use App\Http\Controllers\SalaryController;
use App\Http\Controllers\MercadoController;
use App\Http\Controllers\Api\TvWidgetController;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('home');
    }
    return redirect()->route('login');
});

// ── Telegram Webhook (rotas públicas) ───────────────────────────────────────────
Route::post('/webhook/telegram', [TelegramWebhookController::class, 'receive'])
    ->name('webhook.telegram');
Route::get('/webhook/telegram/ping', [TelegramWebhookController::class, 'ping'])
    ->name('webhook.telegram.ping');
Route::post('/webhook/telegram/register-local', [TelegramWebhookController::class, 'registerLocalUrl'])
    ->name('webhook.telegram.register-local');


// ── API de leitura do módulo de estudos (token pessoal, sem sessão) ─────────
Route::get('/api/estudos/dia', [EstudosApiController::class, 'dia'])
    ->middleware('throttle:60,1')
    ->name('api.estudos.dia');
Route::get('/api/estudos/periodo', [EstudosApiController::class, 'periodo'])
    ->middleware('throttle:60,1')
    ->name('api.estudos.periodo');
Route::post('/api/estudos/guruja/meta', [EstudosApiController::class, 'gurujaStore'])
    ->middleware('throttle:30,1')
    ->name('api.estudos.guruja');

// ── Notificações de banco lidas pelo app Android (token do aparelho, sem sessão) ──
Route::post('/api/financas/notificacoes', [\App\Http\Controllers\Api\FinancasNotificacoesController::class, 'store'])
    ->middleware('throttle:60,1')
    ->name('api.financas.notificacoes');

// ── TV Launcher Widget & Controle Remoto (Rede Local) ─────────────────
Route::get('/api/tv/widget-resumo', [TvWidgetController::class, 'resumo'])->name('api.tv.widget-resumo');
Route::get('/tv', [TvWidgetController::class, 'controlUi'])->name('tv.control');
Route::post('/api/tv/action', [TvWidgetController::class, 'action'])->name('api.tv.action');

Route::get('/financas/relatorio/pdf', [ExportController::class, 'exportResumoFinanceiroPdf'])->name('financas.relatorio.pdf');
Route::get('/celular', function () { return view('celular'); })->name('celular');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'authenticate'])->name('login.post');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/auth/google', [AuthController::class, 'redirectToGoogle'])->name('auth.google');
Route::get('/auth/google/callback', [AuthController::class, 'handleGoogleCallback'])->name('auth.google.callback');

// Troca de senha da própria conta (também para quem tem senha provisória).
Route::middleware('auth')->group(function () {
    Route::get('/conta/senha', [\App\Http\Controllers\ContaController::class, 'senhaForm'])->name('conta.senha');
    Route::post('/conta/senha', [\App\Http\Controllers\ContaController::class, 'senhaSalvar'])->name('conta.senha.salvar');
});

Route::middleware(['auth', 'modulos'])->group(function () {
    Route::get('/home', [HomeController::class, 'index'])->name('home');

    // Gestão de Convites / Whitelist Google (Admin)
    Route::get('/admin/convites', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'index'])->name('admin.convites');
    Route::post('/admin/convites', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'store'])->name('admin.convites.store');
    Route::delete('/admin/convites/{id}', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'destroy'])->name('admin.convites.destroy');
    Route::post('/admin/usuarios', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'storeUsuario'])->name('admin.usuarios.store');
    Route::post('/admin/usuarios/{user}/senha', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'definirSenha'])->name('admin.usuarios.senha');
    Route::post('/admin/usuarios/{user}/gestor', [\App\Http\Controllers\Admin\AllowedEmailController::class, 'toggleManager'])->name('admin.usuarios.gestor');

    // Sincronização Nuvem Neon
    // Só o dono: a sincronização lê e grava o banco inteiro, de todos os usuários.
    Route::middleware('owner')->group(function () {
    });
    
    // Finanças de Casa & Supermercado
    Route::get('/financas', [FinancasController::class, 'index'])->name('financas.index');

    // App do celular (PWA): painel, insights e lançamento por voz
    Route::get('/financas/app', [\App\Http\Controllers\FinancasAppController::class, 'index'])->name('financas.app');
    Route::get('/financas/app/resumo', [\App\Http\Controllers\FinancasAppController::class, 'resumo'])->name('financas.app.resumo');
    Route::post('/financas/app/interpretar', [\App\Http\Controllers\FinancasAppController::class, 'interpretar'])->middleware('throttle:30,1')->name('financas.app.interpretar');
    Route::post('/financas/app/lancar', [\App\Http\Controllers\FinancasAppController::class, 'lancar'])->name('financas.app.lancar');
    Route::post('/financas/app/dispositivo', [\App\Http\Controllers\FinancasAppController::class, 'dispositivo'])->middleware('throttle:10,1')->name('financas.app.dispositivo');
    Route::post('/financas/app/notificacoes/{notificacao}/ignorar', [\App\Http\Controllers\FinancasAppController::class, 'ignorarNotificacao'])->whereNumber('notificacao')->name('financas.app.notificacoes.ignorar');
    Route::get('/financas/mercado', [MercadoController::class, 'index'])->name('financas.mercado.index');
    Route::post('/financas/mercado/upload', [MercadoController::class, 'upload'])->name('financas.mercado.upload');
    Route::delete('/financas/mercado/notas/{notaFiscal}', [MercadoController::class, 'destroy'])->name('financas.mercado.notas.destroy');
    Route::delete('/financas/mercado/itens/{item}', [MercadoController::class, 'destroyItem'])->name('financas.mercado.itens.destroy');
    Route::get('/financas/sugestoes-descricao', [FinancasController::class, 'sugestoesDescricao'])->name('financas.sugestoes-descricao');
    Route::post('/financas/importar-extrato', [FinancasController::class, 'importarExtrato'])->name('financas.importar-extrato');
    Route::get('/financas/duplicidades', [FinancasController::class, 'listarDuplicidades'])->name('financas.duplicidades.index');
    Route::post('/financas/duplicidades/mesclar', [FinancasController::class, 'mesclarDuplicidade'])->name('financas.duplicidades.mesclar');
    Route::post('/financas/duplicidades/mesclar-todas', [FinancasController::class, 'mesclarTodasDuplicidades'])->name('financas.duplicidades.mesclar-todas');
    Route::post('/financas/duplicidades/ignorar', [FinancasController::class, 'ignorarDuplicidade'])->name('financas.duplicidades.ignorar');
    Route::post('/financas', [FinancasController::class, 'store'])->name('financas.store');
    Route::post('/financas/previsoes', [FinancasController::class, 'storePrevisao'])->name('financas.previsoes.store');
    Route::put('/financas/previsoes/{previsao}', [FinancasController::class, 'updatePrevisao'])->name('financas.previsoes.update');
    Route::delete('/financas/previsoes/{previsao}', [FinancasController::class, 'destroyPrevisao'])->name('financas.previsoes.destroy');
    Route::put('/financas/{transacao}', [FinancasController::class, 'update'])->name('financas.update');
    Route::delete('/financas/{transacao}', [FinancasController::class, 'destroy'])->name('financas.destroy');

    // Categorias & Subcategorias
    // Investimentos (CDB etc.) — aporte/resgate ligados à conta corrente
    Route::get('/financas/investimentos', [\App\Http\Controllers\InvestimentosController::class, 'index'])->name('investimentos.index');
    Route::post('/financas/investimentos', [\App\Http\Controllers\InvestimentosController::class, 'store'])->name('investimentos.store');
    Route::post('/financas/investimentos/vincular', [\App\Http\Controllers\InvestimentosController::class, 'vincular'])->name('investimentos.vincular');
    Route::delete('/financas/investimentos/movimentos/{movimento}', [\App\Http\Controllers\InvestimentosController::class, 'destroyMovimento'])->whereNumber('movimento')->name('investimentos.movimentos.destroy');
    Route::put('/financas/investimentos/{investimento}', [\App\Http\Controllers\InvestimentosController::class, 'update'])->whereNumber('investimento')->name('investimentos.update');
    Route::post('/financas/investimentos/{investimento}/valor', [\App\Http\Controllers\InvestimentosController::class, 'atualizarValor'])->whereNumber('investimento')->name('investimentos.valor');
    Route::post('/financas/investimentos/{investimento}/movimentos', [\App\Http\Controllers\InvestimentosController::class, 'storeMovimento'])->whereNumber('investimento')->name('investimentos.movimentos.store');
    Route::delete('/financas/investimentos/{investimento}', [\App\Http\Controllers\InvestimentosController::class, 'destroy'])->whereNumber('investimento')->name('investimentos.destroy');

    Route::get('/financas/categorias', [CategoriasController::class, 'index'])->name('categorias.index');
    Route::post('/financas/categorias', [CategoriasController::class, 'store'])->name('categorias.store');
    Route::post('/financas/subcategorias', [CategoriasController::class, 'storeSub'])->name('subcategorias.store');
    Route::delete('/financas/categorias/{categoria}', [CategoriasController::class, 'destroy'])->name('categorias.destroy');
    Route::delete('/financas/subcategorias/{subcategoria}', [CategoriasController::class, 'destroySub'])->name('subcategorias.destroy');

    // Cartões
    Route::get('/financas/cartoes', [CartoesController::class, 'index'])->name('cartoes.index');
    Route::post('/financas/cartoes', [CartoesController::class, 'store'])->name('cartoes.store');
    Route::put('/financas/cartoes/{cartao}', [CartoesController::class, 'update'])->name('cartoes.update');
    Route::post('/financas/cartoes/compras', [CartoesController::class, 'storeCompra'])->name('cartoes.compras.store');
    Route::put('/financas/cartoes/compras/{compra}', [CartoesController::class, 'updateCompra'])->name('cartoes.compras.update');
    Route::delete('/financas/cartoes/compras/{compra}', [CartoesController::class, 'destroyCompra'])->name('cartoes.compras.destroy');
    Route::post('/financas/cartoes/previsoes', [CartoesController::class, 'storePrevisao'])->name('cartoes.previsoes.store');
    Route::put('/financas/cartoes/previsoes/{previsao}', [CartoesController::class, 'updatePrevisao'])->name('cartoes.previsoes.update');
    Route::delete('/financas/cartoes/previsoes/{previsao}', [CartoesController::class, 'destroyPrevisao'])->name('cartoes.previsoes.destroy');
    Route::delete('/financas/cartoes/{cartao}', [CartoesController::class, 'destroy'])->name('cartoes.destroy');
    Route::patch('/financas/cartoes/{cartao}/toggle-status', [CartoesController::class, 'toggleStatus'])->name('cartoes.toggle-status');
    Route::post('/financas/cartoes/{cartao}/recalcular', [CartoesController::class, 'recalcular'])->name('cartoes.recalcular');
    Route::put('/financas/cartoes/parcelas/{parcela}', [CartoesController::class, 'updateParcela'])->name('cartoes.parcelas.update');
    Route::post('/financas/cartoes/conciliar-fatura', [CartoesController::class, 'conciliarFatura'])->name('cartoes.conciliar.fatura');
    Route::get('/financas/cartoes/conciliar-fatura/pdf', [CartoesController::class, 'exportarRelatorioConciliacaoPdf'])->name('cartoes.conciliar.pdf');
    Route::post('/financas/cartoes/faturas/{fatura}/reconciliar', [CartoesController::class, 'reconciliarFaturaSalva'])->name('cartoes.faturas.reconciliar');
    Route::get('/financas/cartoes/faturas/{fatura}/download', [CartoesController::class, 'downloadFaturaArquivo'])->name('cartoes.faturas.download');
    Route::delete('/financas/cartoes/faturas/{fatura}', [CartoesController::class, 'destroyFatura'])->name('cartoes.faturas.destroy');
    Route::post('/financas/cartoes/conciliar/lancar-item', [CartoesController::class, 'lancarItemFaltante'])->name('cartoes.conciliar.lancar-item');
    Route::post('/financas/cartoes/conciliar/ajustar-centavos', [CartoesController::class, 'ajustarCentavos'])->name('cartoes.conciliar.ajustar-centavos');
    Route::post('/financas/cartoes/{cartao}/fatura-fechamento', [CartoesController::class, 'toggleFechamentoFatura'])->name('cartoes.fatura.fechamento');
    
    // WhatsApp Resumo
    Route::get('/financas/whatsapp/resumo', [FinancasController::class, 'whatsappResumo'])->name('financas.whatsapp.resumo');

    // Exportações
    Route::get('/financas/export/fatura/{cartao}/{format}', [ExportController::class, 'exportFatura'])->name('export.fatura');
    Route::get('/financas/export/orcamento/{format}', [ExportController::class, 'exportOrcamento'])->name('export.orcamento');
    Route::post('/financas/export/orcamento/{format}', [ExportController::class, 'exportOrcamentoPost'])->name('export.orcamento.post');
    Route::delete('/financas/telegram-logs', [TelegramWebhookController::class, 'clearLogs'])->name('telegram.logs.clear');
    Route::delete('/financas/telegram-logs/{log}', [TelegramWebhookController::class, 'destroyLog'])->name('telegram.logs.destroy');
    
    // Sistema 2 - Horas de Estudo (PWA offline estilo YPT)
    Route::get('/estudos', [EstudosController::class, 'index'])->name('estudos.index');
    Route::post('/estudos/sync', [EstudosController::class, 'sync'])->name('estudos.sync');
    Route::get('/estudos/guruja', [EstudosController::class, 'guruja'])->name('estudos.guruja');
    Route::get('/estudos/guruja/post-meta', [EstudosController::class, 'gurujaPostMeta'])->name('estudos.guruja.post-meta');
    Route::post('/estudos/guruja/atualizar', [EstudosController::class, 'gurujaAtualizar'])->middleware('throttle:10,10')->name('estudos.guruja.atualizar');
    Route::get('/estudos/guruja/auth', [EstudosController::class, 'gurujaAuth'])->name('estudos.guruja.auth');
    Route::get('/estudos/guruja/callback', [EstudosController::class, 'gurujaCallback'])->name('estudos.guruja.callback');
    Route::post('/estudos/guruja/desconectar', [EstudosController::class, 'gurujaDesconectar'])->name('estudos.guruja.desconectar');
    Route::post('/estudos/guruja/importar', [EstudosController::class, 'gurujaImportar'])->name('estudos.guruja.importar');
    Route::post('/estudos/guruja/feita', [EstudosController::class, 'gurujaFeita'])->name('estudos.guruja.feita');
    Route::post('/estudos/guruja/ordem', [EstudosController::class, 'gurujaOrdem'])->name('estudos.guruja.ordem');
    Route::post('/estudos/guruja/comando', [EstudosController::class, 'gurujaComando'])->name('estudos.guruja.comando');
    Route::get('/estudos/token', [EstudosController::class, 'token'])->name('estudos.token');
    Route::delete('/estudos/guruja/comando', [EstudosController::class, 'gurujaComandoApagar'])->name('estudos.guruja.comando.apagar');
    Route::get('/estudos/salas', [StudyRoomsController::class, 'index'])->name('estudos.salas');
    Route::post('/estudos/salas', [StudyRoomsController::class, 'store'])->name('estudos.salas.store');
    Route::post('/estudos/salas/entrar', [StudyRoomsController::class, 'join'])->name('estudos.salas.join');
    Route::post('/estudos/salas/{room}/sair', [StudyRoomsController::class, 'leave'])->whereUuid('room')->name('estudos.salas.leave');
    Route::post('/estudos/salas/{room}/remover/{user}', [StudyRoomsController::class, 'removeMember'])->whereUuid('room')->whereNumber('user')->name('estudos.salas.remove');
    Route::delete('/estudos/salas/{room}', [StudyRoomsController::class, 'destroy'])->whereUuid('room')->name('estudos.salas.destroy');
    Route::get('/estudos/api-tokens', [EstudosApiController::class, 'listTokens'])->name('estudos.api-tokens');
    Route::post('/estudos/api-tokens', [EstudosApiController::class, 'createToken'])->name('estudos.api-tokens.store');
    Route::delete('/estudos/api-tokens', [EstudosApiController::class, 'revokeTokens'])->name('estudos.api-tokens.destroy');

    // Módulo novo de concursos (banco concursos_pgsql; só onde CONCURSOS_ENABLED=true)
    Route::middleware([\App\Http\Middleware\EnsureConcursosHabilitado::class, \App\Http\Middleware\EnsurePlanoConcursos::class, \App\Http\Middleware\RegistraUsoConcursos::class])->prefix('concursos/questoes')->name('concursos.questoes.')->group(function () {
        Route::get('/', [\App\Http\Controllers\Concursos\QuestoesController::class, 'index'])->name('index');
        Route::get('/resolver', [\App\Http\Controllers\Concursos\QuestoesController::class, 'resolver'])->name('resolver');
        Route::get('/{questao}', [\App\Http\Controllers\Concursos\QuestoesController::class, 'show'])->whereNumber('questao')->name('show');
        Route::post('/{questao}/responder', [\App\Http\Controllers\Concursos\QuestoesController::class, 'responder'])->whereNumber('questao')->name('responder');
        Route::post('/tentativas/{tentativa}/motivo', [\App\Http\Controllers\Concursos\QuestoesController::class, 'motivo'])->whereNumber('tentativa')->name('motivo');
    });
    Route::middleware([\App\Http\Middleware\EnsureConcursosHabilitado::class, \App\Http\Middleware\RegistraUsoConcursos::class])->prefix('concursos')->name('concursos.')->group(function () {
        // Telemetria de uso: painel do curador e beacon do tempo visível de cada tela.
        Route::get('/uso', [\App\Http\Controllers\Concursos\UsoController::class, 'index'])->name('uso');
        Route::get('/meu-uso', [\App\Http\Controllers\Concursos\UsoController::class, 'meu'])->name('meu-uso');
        Route::post('/uso/tempo', [\App\Http\Controllers\Concursos\UsoController::class, 'tempo'])->name('uso.tempo');
        Route::get('/meta', [\App\Http\Controllers\Concursos\MetaController::class, 'meta'])->name('meta')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/meta/atividades/{atividade}/feita', [\App\Http\Controllers\Concursos\MetaController::class, 'feita'])->whereNumber('atividade')->name('meta.feita')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/meta/atividades/{atividade}/adiar', [\App\Http\Controllers\Concursos\MetaController::class, 'adiar'])->whereNumber('atividade')->name('meta.adiar')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::get('/perfil', [\App\Http\Controllers\Concursos\MetaController::class, 'perfil'])->name('perfil')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/perfil', [\App\Http\Controllers\Concursos\MetaController::class, 'salvarPerfil'])->name('perfil.salvar')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::get('/painel', [\App\Http\Controllers\Concursos\PainelController::class, 'index'])->name('painel')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::get('/simulados', [\App\Http\Controllers\Concursos\SimuladosController::class, 'index'])->name('simulados')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/simulados', [\App\Http\Controllers\Concursos\SimuladosController::class, 'store'])->name('simulados.store')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::get('/simulados/{simulado}', [\App\Http\Controllers\Concursos\SimuladosController::class, 'show'])->whereNumber('simulado')->name('simulados.show')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/simulados/{simulado}/respostas', [\App\Http\Controllers\Concursos\SimuladosController::class, 'salvar'])->whereNumber('simulado')->name('simulados.salvar')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::post('/simulados/{simulado}/entregar', [\App\Http\Controllers\Concursos\SimuladosController::class, 'entregar'])->whereNumber('simulado')->name('simulados.entregar')->middleware(\App\Http\Middleware\EnsurePlanoConcursos::class);
        Route::get('/curadoria', [\App\Http\Controllers\Concursos\CuradoriaController::class, 'index'])->name('curadoria');
        Route::get('/curadoria/assuntos/{assunto}', [\App\Http\Controllers\Concursos\CuradoriaController::class, 'assunto'])->whereNumber('assunto')->name('curadoria.assunto');
        Route::post('/curadoria/assuntos/{assunto}/aprovar-todos', [\App\Http\Controllers\Concursos\CuradoriaController::class, 'aprovarTodos'])->whereNumber('assunto')->name('curadoria.aprovar-todos');
        Route::post('/curadoria/subtopicos/{subtopico}', [\App\Http\Controllers\Concursos\CuradoriaController::class, 'acao'])->whereNumber('subtopico')->name('curadoria.acao');

        // Material de resumo (cadernos de erros) e lei seca do acervo ctresb/leis
        Route::get('/material', [\App\Http\Controllers\Concursos\MaterialController::class, 'index'])->name('material.index');
        Route::post('/material', [\App\Http\Controllers\Concursos\MaterialController::class, 'store'])->name('material.store');
        Route::get('/revisoes', [\App\Http\Controllers\Concursos\MaterialController::class, 'revisoes'])->name('revisoes');
        Route::get('/material/preparo', [\App\Http\Controllers\Concursos\PreparoController::class, 'index'])->name('material.preparo');
        Route::post('/material/preparo/exportar', [\App\Http\Controllers\Concursos\PreparoController::class, 'exportar'])->name('material.preparo.exportar');
        Route::post('/material/preparo/importar', [\App\Http\Controllers\Concursos\PreparoController::class, 'importar'])->name('material.preparo.importar');
        Route::post('/material/preparo/api', [\App\Http\Controllers\Concursos\PreparoController::class, 'api'])->name('material.preparo.api');
        Route::get('/acompanhar', [\App\Http\Controllers\Concursos\AcompanharController::class, 'ver'])->name('acompanhar');
        Route::get('/acompanhar/tinta', [\App\Http\Controllers\Concursos\AcompanharController::class, 'tintaNova'])->name('acompanhar.tinta');
        Route::post('/acompanhar', [\App\Http\Controllers\Concursos\AcompanharController::class, 'salvar'])->name('acompanhar.salvar');
        Route::post('/tec/cadernos-novos', [\App\Http\Controllers\Concursos\TecVigiaController::class, 'iniciar'])->name('tec.vigia');

        // Flashcards (Anki/SRS) separados por matéria e assunto
        Route::prefix('flashcards')->name('flashcards.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'index'])->name('index');
            Route::get('/overview', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'overview'])->name('overview');
            Route::get('/queue', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'queue'])->name('queue');
            Route::post('/review', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'review'])->name('review');
            Route::post('/suspend', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'suspend'])->name('suspend');
            Route::post('/cards', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'storeCard'])->name('cards.store');
            Route::get('/metrics', [\App\Http\Controllers\Concursos\FlashcardsController::class, 'metrics'])->name('metrics');
        });
        // Material de resumo como livro: capítulos, editor visual, notas na margem e imagens.
        Route::get('/material/{material}', [\App\Http\Controllers\Concursos\LivroController::class, 'show'])->whereNumber('material')->name('material.show');
        Route::get('/material/{material}/capitulos/{capitulo}', [\App\Http\Controllers\Concursos\LivroController::class, 'capitulo'])->whereNumber(['material', 'capitulo'])->name('material.capitulo');
        Route::post('/material/{material}/capitulos', [\App\Http\Controllers\Concursos\LivroController::class, 'criar'])->whereNumber('material')->name('material.capitulos.store');
        Route::post('/material/{material}/capitulos/ordem', [\App\Http\Controllers\Concursos\LivroController::class, 'ordenar'])->whereNumber('material')->name('material.capitulos.ordem');
        Route::patch('/material/capitulos/{capitulo}', [\App\Http\Controllers\Concursos\LivroController::class, 'renomear'])->whereNumber('capitulo')->name('material.capitulos.update');
        Route::delete('/material/capitulos/{capitulo}', [\App\Http\Controllers\Concursos\LivroController::class, 'apagar'])->whereNumber('capitulo')->name('material.capitulos.destroy');
        Route::put('/material/capitulos/{capitulo}/conteudo', [\App\Http\Controllers\Concursos\LivroController::class, 'salvar'])->whereNumber('capitulo')->name('material.capitulos.conteudo');
        Route::get('/material/capitulos/{capitulo}/atual', [\App\Http\Controllers\Concursos\LivroController::class, 'atual'])->whereNumber('capitulo')->name('material.capitulos.atual');
        Route::post('/material/capitulos/{capitulo}/pontos', [\App\Http\Controllers\Concursos\LivroController::class, 'novoPontoNoTexto'])->whereNumber('capitulo')->name('material.capitulos.pontos');
        Route::post('/material/capitulos/{capitulo}/anotacoes', [\App\Http\Controllers\Concursos\LivroController::class, 'anotar'])->whereNumber('capitulo')->name('material.capitulos.anotacoes');
        Route::get('/material/capitulos/{capitulo}/minhas-notas', [\App\Http\Controllers\Concursos\LivroController::class, 'minhasNotasNovas'])->whereNumber('capitulo')->name('material.capitulos.minhas-notas.novas');
        Route::put('/material/capitulos/{capitulo}/minhas-notas', [\App\Http\Controllers\Concursos\LivroController::class, 'salvarMinhasNotas'])->whereNumber('capitulo')->name('material.capitulos.minhas-notas');
        Route::post('/material/{material}/anexos',[\App\Http\Controllers\Concursos\LivroController::class, 'enviarAnexo'])->whereNumber('material')->name('material.anexos.store');
        Route::get('/material/anexos/{anexo}', [\App\Http\Controllers\Concursos\LivroController::class, 'verAnexo'])->whereNumber('anexo')->name('material.anexos.show');
        Route::get('/material/{material}/questoes', [\App\Http\Controllers\Concursos\LivroController::class, 'questoes'])->whereNumber('material')->name('material.questoes');
        Route::get('/material/{material}/buscar', [\App\Http\Controllers\Concursos\LivroController::class, 'buscar'])->whereNumber('material')->name('material.buscar');
        Route::get('/material/{material}/imprimir', [\App\Http\Controllers\Concursos\LivroController::class, 'imprimir'])->whereNumber('material')->name('material.imprimir');
        Route::get('/material/citacao', [\App\Http\Controllers\Concursos\LivroController::class, 'citacao'])->name('material.citacao');
        // Aba "Onde erro": flashcards das questões erradas do capítulo (treino pela fila de flashcards).
        Route::get('/material/capitulos/{capitulo}/onde-erro', [\App\Http\Controllers\Concursos\OndeErroController::class, 'dados'])->whereNumber('capitulo')->name('material.onde-erro');
        Route::post('/material/capitulos/{capitulo}/onde-erro/gerar', [\App\Http\Controllers\Concursos\OndeErroController::class, 'gerar'])->whereNumber('capitulo')->name('material.onde-erro.gerar');
        Route::get('/material/capitulos/{capitulo}/onde-erro/vinculos', [\App\Http\Controllers\Concursos\OndeErroController::class, 'vinculos'])->whereNumber('capitulo')->name('material.onde-erro.vinculos');
        Route::put('/material/capitulos/{capitulo}/onde-erro/vinculos', [\App\Http\Controllers\Concursos\OndeErroController::class, 'vincular'])->whereNumber('capitulo')->name('material.onde-erro.vincular');
        Route::patch('/material/onde-erro/cards/{card}', [\App\Http\Controllers\Concursos\OndeErroController::class, 'atualizar'])->whereNumber('card')->name('material.onde-erro.card');
        Route::delete('/material/onde-erro/cards/{card}', [\App\Http\Controllers\Concursos\OndeErroController::class, 'apagar'])->whereNumber('card')->name('material.onde-erro.card.destroy');
        Route::get('/material/{material}/refazer', [\App\Http\Controllers\Concursos\RefazerController::class, 'index'])->whereNumber('material')->name('material.refazer');
        Route::get('/material/{material}/rodadas/{rodada}', [\App\Http\Controllers\Concursos\RefazerController::class, 'rodada'])->whereNumber(['material', 'rodada'])->name('material.rodada');
        Route::get('/material/{material}/rodadas/{rodada}/resultado', [\App\Http\Controllers\Concursos\RefazerController::class, 'rodadaResultado'])->whereNumber(['material', 'rodada'])->name('material.rodada.resultado');
        Route::post('/material/{material}/rodadas/{rodada}/teste', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarTeste'])->whereNumber(['material', 'rodada'])->name('material.rodada.teste');
        Route::post('/material/{material}/rodadas/{rodada}/entregar', [\App\Http\Controllers\Concursos\RefazerController::class, 'entregar'])->whereNumber(['material', 'rodada'])->name('material.rodada.entregar');
        Route::post('/material/{material}/rodadas/{rodada}/refazer',[\App\Http\Controllers\Concursos\RefazerController::class, 'rodadaRefazer'])->whereNumber(['material', 'rodada'])->name('material.rodada.refazer');
        Route::delete('/material/{material}/rodadas/{rodada}', [\App\Http\Controllers\Concursos\RefazerController::class, 'descartarRodada'])->whereNumber(['material', 'rodada'])->name('material.rodada.descartar');
        Route::post('/material/questoes/{questao}/responder', [\App\Http\Controllers\Concursos\RefazerController::class, 'responder'])->whereNumber('questao')->name('material.questoes.responder');
        Route::post('/material/questoes/{questao}/preparar', [\App\Http\Controllers\Concursos\RefazerController::class, 'preparar'])->whereNumber('questao')->name('material.questoes.preparar');
        Route::get('/material/questoes/{questao}/trechos', [\App\Http\Controllers\Concursos\RefazerController::class, 'trechos'])->whereNumber('questao')->name('material.questoes.trechos');
        Route::get('/material/questoes/{questao}/comentario', [\App\Http\Controllers\Concursos\RefazerController::class, 'comentario'])->whereNumber('questao')->name('material.questoes.comentario');
        Route::put('/material/questoes/{questao}/comentario', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarComentario'])->whereNumber('questao')->name('material.questoes.comentario.salvar');
        Route::post('/material/questoes/{questao}/comentario/gemini', [\App\Http\Controllers\Concursos\RefazerController::class, 'comentarioGemini'])->whereNumber('questao')->name('material.questoes.comentario.gemini');
        Route::put('/material/questoes/{questao}/comentario/gemini', [\App\Http\Controllers\Concursos\RefazerController::class, 'substituirComentario'])->whereNumber('questao')->name('material.questoes.comentario.substituir');
        Route::put('/material/questoes/{questao}/meu-comentario', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarMeuComentario'])->whereNumber('questao')->name('material.questoes.meu-comentario');
        Route::put('/material/questoes/{questao}/tinta', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarTinta'])->whereNumber('questao')->name('material.questoes.tinta');
        Route::post('/material/questoes/{questao}/tinta/guardar', [\App\Http\Controllers\Concursos\RefazerController::class, 'guardarTinta'])->whereNumber('questao')->name('material.questoes.tinta.guardar');
        Route::put('/material/questoes/{questao}/meu-audios', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarMeuAudios'])->whereNumber('questao')->name('material.questoes.meu-audios');
        Route::post('/material/questoes/{questao}/meu-verificar', [\App\Http\Controllers\Concursos\RefazerController::class, 'verificarMeu'])->whereNumber('questao')->name('material.questoes.meu-verificar');
        Route::delete('/material/questoes/{questao}/meu-verificar', [\App\Http\Controllers\Concursos\RefazerController::class, 'apagarVerificacaoMeu'])->whereNumber('questao')->name('material.questoes.meu-verificar.apagar');
        Route::put('/material/questoes/{questao}/meu-tinta', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarMeuTinta'])->whereNumber('questao')->name('material.questoes.meu-tinta');
        Route::put('/material/questoes/{questao}/notas/{nota}', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarNota'])->whereNumber('questao')->where('nota', '[a-z0-9-]{1,40}')->name('material.questoes.nota');
        Route::post('/material/questoes/{questao}/favorita', [\App\Http\Controllers\Concursos\RefazerController::class, 'favoritar'])->whereNumber('questao')->name('material.questoes.favorita');
        Route::post('/material/questoes/{questao}/lacuna', [\App\Http\Controllers\Concursos\RefazerController::class, 'lacuna'])->whereNumber('questao')->name('material.questoes.lacuna');
        Route::post('/material/{material}/revisar-resumo', [\App\Http\Controllers\Concursos\RefazerController::class, 'revisarResumo'])->whereNumber('material')->name('material.revisar-resumo');
        Route::post('/material/tentativas/{tentativa}/explicacao', [\App\Http\Controllers\Concursos\RefazerController::class, 'explicacao'])->whereNumber('tentativa')->name('material.tentativas.explicacao');
        Route::post('/material/tentativas/{tentativa}/motivo', [\App\Http\Controllers\Concursos\RefazerController::class, 'motivo'])->whereNumber('tentativa')->name('material.tentativas.motivo');
        // Caderno de confusões ("eu achava" / "na verdade") e a releitura da semana
        Route::get('/confusoes', [\App\Http\Controllers\Concursos\ConfusoesController::class, 'index'])->name('confusoes.index');
        Route::get('/confusoes/semana', [\App\Http\Controllers\Concursos\ConfusoesController::class, 'semana'])->name('confusoes.semana');
        Route::post('/confusoes/{tentativa}', [\App\Http\Controllers\Concursos\ConfusoesController::class, 'salvar'])->whereNumber('tentativa')->name('confusoes.salvar');
        Route::post('/confusoes/{tentativa}/relida', [\App\Http\Controllers\Concursos\ConfusoesController::class, 'relida'])->whereNumber('tentativa')->name('confusoes.relida');
        // Glossário da matéria (termos e siglas) e a revisão dos erros de um caderno (+ mesmo assunto)
        Route::get('/material/{material}/glossario', [\App\Http\Controllers\Concursos\GlossarioController::class, 'index'])->whereNumber('material')->name('glossario.index');
        Route::post('/material/{material}/glossario', [\App\Http\Controllers\Concursos\GlossarioController::class, 'criar'])->whereNumber('material')->name('glossario.criar');
        Route::put('/material/{material}/glossario/{termo}', [\App\Http\Controllers\Concursos\GlossarioController::class, 'salvar'])->whereNumber(['material', 'termo'])->name('glossario.salvar');
        Route::delete('/material/{material}/glossario/{termo}', [\App\Http\Controllers\Concursos\GlossarioController::class, 'apagar'])->whereNumber(['material', 'termo'])->name('glossario.apagar');
        Route::get('/material/questoes/{questao}/glossario', [\App\Http\Controllers\Concursos\GlossarioController::class, 'daQuestao'])->whereNumber('questao')->name('glossario.questao');
        Route::get('/material/{material}/cadernos/{caderno}/revisar-erros', \App\Http\Controllers\Concursos\RevisaoErrosController::class)->whereNumber('material')->where('caderno', '[0-9]{1,20}')->name('material.revisar-erros');
        // Revisão guiada: a orientação da Guruja (reforços da meta) ou colada, passo a passo
        Route::get('/revisao-guiada', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'index'])->name('revisao-guiada.index');
        Route::post('/revisao-guiada', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'criar'])->name('revisao-guiada.criar');
        Route::post('/revisao-guiada/guruja', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'atualizar'])->name('revisao-guiada.atualizar');
        Route::get('/revisao-guiada/{revisao}', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'show'])->whereNumber('revisao')->name('revisao-guiada.show');
        Route::put('/revisao-guiada/{revisao}', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'salvar'])->whereNumber('revisao')->name('revisao-guiada.salvar');
        Route::delete('/revisao-guiada/{revisao}', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'apagar'])->whereNumber('revisao')->name('revisao-guiada.apagar');
        Route::post('/revisao-guiada/{revisao}/passos/{passo}', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'passo'])->whereNumber(['revisao', 'passo'])->name('revisao-guiada.passo');
        Route::post('/revisao-guiada/{revisao}/sugerir-termos', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'sugerirTermos'])->whereNumber('revisao')->name('revisao-guiada.sugerir-termos');
        Route::post('/revisao-guiada/{revisao}/sugestoes/descartar', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'descartarSugestao'])->whereNumber('revisao')->name('revisao-guiada.descartar-sugestao');
        Route::post('/revisao-guiada/{revisao}/notas/{questao}', [\App\Http\Controllers\Concursos\RevisaoGuiadaController::class, 'nota'])->whereNumber(['revisao', 'questao'])->name('revisao-guiada.nota');
        Route::put('/material/questoes/{questao}', [\App\Http\Controllers\Concursos\RefazerController::class, 'salvarQuestao'])->whereNumber('questao')->name('material.questoes.salvar');
        Route::post('/material/pontos/{ponto}/errei', [\App\Http\Controllers\Concursos\MaterialController::class, 'errei'])->whereNumber('ponto')->name('material.pontos.errei');
        Route::post('/material/pontos/{ponto}/status', [\App\Http\Controllers\Concursos\MaterialController::class, 'status'])->whereNumber('ponto')->name('material.pontos.status');
        // Biblioteca de áudios (inclui gravações próprias) e vídeos, ligados a matéria, capítulo ou questão.
        Route::prefix('midias')->name('midias.')->group(function () {
            Route::get('/audios', [\App\Http\Controllers\Concursos\MidiasController::class, 'audios'])->name('audios');
            Route::get('/videos', [\App\Http\Controllers\Concursos\MidiasController::class, 'videos'])->name('videos');
            Route::get('/vinculos', [\App\Http\Controllers\Concursos\MidiasController::class, 'vinculos'])->name('vinculos');
            Route::post('/partes', [\App\Http\Controllers\Concursos\MidiasController::class, 'parte'])->name('partes');
            Route::post('/', [\App\Http\Controllers\Concursos\MidiasController::class, 'store'])->name('store');
            Route::patch('/{midia}', [\App\Http\Controllers\Concursos\MidiasController::class, 'update'])->whereNumber('midia')->name('update');
            Route::post('/{midia}/trecho', [\App\Http\Controllers\Concursos\MidiasController::class, 'trecho'])->whereNumber('midia')->middleware('throttle:20,1')->name('trecho');
            Route::post('/{midia}/verificar', [\App\Http\Controllers\Concursos\MidiasController::class, 'verificar'])->whereNumber('midia')->middleware('throttle:10,1')->name('verificar');
            Route::post('/{midia}/progresso', [\App\Http\Controllers\Concursos\MidiasController::class, 'progresso'])->whereNumber('midia')->name('progresso');
            Route::get('/{midia}/arquivo', [\App\Http\Controllers\Concursos\MidiasController::class, 'arquivo'])->whereNumber('midia')->name('arquivo');
            Route::delete('/{midia}', [\App\Http\Controllers\Concursos\MidiasController::class, 'destroy'])->whereNumber('midia')->name('destroy');
        });
        // Nota falada (livro e lei seca): áudio gravado no modal da nota + transcrição do Gemini.
        Route::post('/notas-audio', [\App\Http\Controllers\Concursos\NotaAudioController::class, 'store'])->middleware('throttle:30,1')->name('notas-audio.store');
        Route::post('/notas-audio/{audio}/transcrever', [\App\Http\Controllers\Concursos\NotaAudioController::class, 'transcrever'])->whereNumber('audio')->middleware('throttle:20,1')->name('notas-audio.transcrever');
        Route::post('/notas-audio/{audio}/verificar', [\App\Http\Controllers\Concursos\NotaAudioController::class, 'verificar'])->whereNumber('audio')->middleware('throttle:15,1')->name('notas-audio.verificar');
        Route::get('/notas-audio/{audio}/verificacao', [\App\Http\Controllers\Concursos\NotaAudioController::class, 'verificacao'])->whereNumber('audio')->name('notas-audio.verificacao');
        Route::get('/notas-audio/{audio}', [\App\Http\Controllers\Concursos\NotaAudioController::class, 'arquivo'])->whereNumber('audio')->name('notas-audio.arquivo');
        // Concursos abertos pelo Brasil, com mapa (raspados do PCI Concursos, em cache).
        Route::get('/buscar', [\App\Http\Controllers\Concursos\BuscaController::class, 'index'])->name('busca.index');
        Route::get('/buscar/dados', [\App\Http\Controllers\Concursos\BuscaController::class, 'dados'])->name('busca.dados');
        Route::get('/legislacao', [\App\Http\Controllers\Concursos\LeisController::class, 'index'])->name('leis.index');
        Route::get('/legislacao/buscar', [\App\Http\Controllers\Concursos\LeisController::class, 'buscar'])->name('leis.buscar');
        Route::get('/legislacao/acervo', [\App\Http\Controllers\Concursos\LeisController::class, 'acervo'])->name('leis.acervo');
        Route::get('/legislacao/pesquisar', [\App\Http\Controllers\Concursos\LeisController::class, 'pesquisar'])->name('leis.pesquisar');
        Route::post('/legislacao/favoritas/importar', [\App\Http\Controllers\Concursos\LeisController::class, 'importarFavoritas'])->name('leis.favoritas.importar');
        Route::post('/legislacao/{lei}/favorita', [\App\Http\Controllers\Concursos\LeisController::class, 'favoritar'])->where('lei', '[a-z][a-z0-9]*')->name('leis.favoritar');
        Route::get('/jurisprudencia/{tipo}/{numero}', [\App\Http\Controllers\Concursos\LeisController::class, 'juris'])->where(['tipo' => '[a-z]+', 'numero' => '\d{1,6}'])->name('juris.show');
        Route::get('/legislacao/{lei}', [\App\Http\Controllers\Concursos\LeisController::class, 'show'])->where('lei', '[a-z][a-z0-9]*')->name('leis.show');
        Route::get('/legislacao/{lei}/artigos/{artigo}', [\App\Http\Controllers\Concursos\LeisController::class, 'artigo'])->where(['lei' => '[a-z][a-z0-9]*', 'artigo' => '\d+(-[A-Za-z])?'])->name('leis.artigo');
        // Vade Mecum anotável: marcador + nota por artigo e "Levar ao material".
        Route::post('/legislacao/{lei}/marcas/{ancora}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'marcar'])->where(['lei' => '[a-z][a-z0-9]*', 'ancora' => '(adct-)?art-\d+(-[a-z])?'])->name('leis.marcar');
        Route::post('/legislacao/{lei}/marcas/{ancora}/levar', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'levar'])->where(['lei' => '[a-z][a-z0-9]*', 'ancora' => '(adct-)?art-\d+(-[a-z])?'])->name('leis.levar');
        Route::post('/legislacao/{lei}/grifos/{ancora}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'grifar'])->where(['lei' => '[a-z][a-z0-9]*', 'ancora' => '(adct-)?art-\d+(-[a-z])?'])->name('leis.grifar');
        Route::patch('/legislacao/grifos/{grifo}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'recolorir'])->whereNumber('grifo')->name('leis.grifos.update');
        Route::delete('/legislacao/grifos/{grifo}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'desgrifar'])->whereNumber('grifo')->name('leis.grifos.destroy');
        Route::post('/legislacao/{lei}/notas/{ancora}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'anotarPonto'])->where(['lei' => '[a-z][a-z0-9]*', 'ancora' => '(adct-)?art-\d+(-[a-z])?'])->name('leis.notas.store');
        Route::put('/legislacao/notas/{nota}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'atualizarNotaPonto'])->whereNumber('nota')->name('leis.notas.update');
        Route::delete('/legislacao/notas/{nota}', [\App\Http\Controllers\Concursos\VadeMecumController::class, 'apagarNotaPonto'])->whereNumber('nota')->name('leis.notas.destroy');
    });

    // Sistema - Estudo para Concursos (Questões, Simulados, Flashcards, Lei Seca e Edital)
    Route::get('/concursos',[ConcursosController::class, 'index'])->name('concursos.index');
    Route::get('/concursos/__estado', [ConcursosController::class, 'getState'])->name('concursos.state.get');
    Route::post('/concursos/__estado', [ConcursosController::class, 'saveState'])->name('concursos.state.save');
    Route::get('/concursos/{page}', [ConcursosController::class, 'page'])
        ->where('page', '(inicio|caderno|simulados|flashcards|refazer|resumos|leis)\.html')
        ->name('concursos.page');
    Route::get('/concursos/{path}', [ConcursosController::class, 'asset'])
        ->where('path', '(css|js|dados|leis)/.+|icone\.svg')
        ->name('concursos.asset');



    // Compatibilidade com rota antiga
    Route::get('/dashboard', function () {
        return redirect()->route('home');
    })->name('dashboard');

    // Sistema 7 - Simulador & Projetor Salarial (TJMS)
    Route::get('/salario', [SalaryController::class, 'index'])->name('salary.index');
    Route::post('/salario/projetar', [SalaryController::class, 'project'])->name('salary.project');
    Route::post('/salario/perfis', [SalaryController::class, 'saveProfile'])->name('salary.profiles.save');
    Route::put('/salario/perfis/{id}', [SalaryController::class, 'updateProfile'])->name('salary.profiles.update');
    Route::get('/salario/perfis/{id}', [SalaryController::class, 'loadProfile'])->name('salary.profiles.load');
    Route::delete('/salario/perfis/{id}', [SalaryController::class, 'deleteProfile'])->name('salary.profiles.delete');
    Route::post('/salario/perfis/{id}/ativar', [SalaryController::class, 'activateProfile'])->name('salary.profiles.activate');
    Route::patch('/salario/holerites/{mesAno}/outlier', [SalaryController::class, 'toggleOutlier'])
        ->where('mesAno', '\d{4}-\d{2}')
        ->name('salary.payslips.outlier');
});

