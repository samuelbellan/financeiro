<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FinancasDispositivo;
use App\Models\FinancasNotificacao;
use App\Services\LancamentoRapidoService;
use App\Services\NotificacaoBancariaService;
use App\Services\PainelMobileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * App de finanças para o celular (PWA em /financas/app): painel, insights e lançamento por voz.
 */
class FinancasAppController extends Controller
{
    public function index(): View
    {
        return view('financas.app');
    }

    public function resumo(Request $request, PainelMobileService $painel): JsonResponse
    {
        $mes = (int) $request->query('mes', (string) now()->month);
        $ano = (int) $request->query('ano', (string) now()->year);
        if ($mes < 1 || $mes > 12 || $ano < 2000 || $ano > 2100) {
            $mes = now()->month;
            $ano = now()->year;
        }

        $dados = $painel->montar($request->user(), $mes, $ano);
        $dados['notificacoes'] = NotificacaoBancariaService::pendentes($request->user());

        return response()->json($dados);
    }

    /**
     * Cria o token do app Android para mandar notificações de banco. O token só aparece aqui, uma vez.
     */
    public function dispositivo(Request $request): JsonResponse
    {
        $dados = $request->validate(['nome' => 'nullable|string|max:80']);
        $token = 'fin_' . Str::random(48);

        FinancasDispositivo::create([
            'user_id'    => $request->user()->id,
            'nome'       => $dados['nome'] ?? 'Celular',
            'token_hash' => hash('sha256', $token),
        ]);

        return response()->json([
            'token'    => $token,
            'endpoint' => url('/api/financas/notificacoes'),
        ], 201);
    }

    public function ignorarNotificacao(Request $request, FinancasNotificacao $notificacao): JsonResponse
    {
        abort_unless($notificacao->user_id === $request->user()->id, 404);
        if ($notificacao->status === 'pendente') {
            $notificacao->update(['status' => 'ignorada']);
        }

        return response()->json(['ok' => true]);
    }

    public function interpretar(Request $request, LancamentoRapidoService $servico): JsonResponse
    {
        $dados = $request->validate(['texto' => 'required|string|max:500']);

        return response()->json($servico->interpretar($request->user(), $dados['texto']));
    }

    public function lancar(Request $request, LancamentoRapidoService $servico): JsonResponse
    {
        $userId = $request->user()->id;

        $dados = $request->validate([
            'destino'         => 'required|in:conta,cartao',
            'cartao_id'       => [
                'required_if:destino,cartao', 'nullable', 'integer',
                Rule::exists('cartoes', 'id')->where('user_id', $userId),
            ],
            'tipo'            => 'required|in:despesa,receita',
            'tipo_compra'     => 'nullable|in:avista,parcelada,recorrente',
            'numero_parcelas' => 'nullable|integer|min:1|max:48',
            'valor'           => 'required|numeric|gt:0|max:10000000',
            'descricao'       => 'required|string|max:255',
            'categoria'       => 'nullable|string|max:255',
            'subcategoria'    => 'nullable|string|max:255',
            'data'            => 'required|date',
            'notificacao_id'  => [
                'nullable', 'integer',
                Rule::exists('financas_notificacoes', 'id')->where('user_id', $userId)->where('status', 'pendente'),
            ],
        ]);

        if ($dados['destino'] === 'cartao' && $dados['tipo'] === 'receita') {
            return response()->json(['message' => 'Receita não vai no cartão. Escolha a conta.'], 422);
        }

        $resultado = $servico->lancar($request->user(), $dados);

        if (!empty($dados['notificacao_id'])) {
            FinancasNotificacao::whereKey($dados['notificacao_id'])->update([
                'status'          => 'lancada',
                'lancamento_tipo' => $resultado['tipo'],
                'lancamento_id'   => $resultado['id'],
            ]);
        }

        return response()->json($resultado, 201);
    }
}
