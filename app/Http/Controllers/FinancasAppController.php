<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\LancamentoRapidoService;
use App\Services\PainelMobileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        return response()->json($painel->montar($request->user(), $mes, $ano));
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
        ]);

        if ($dados['destino'] === 'cartao' && $dados['tipo'] === 'receita') {
            return response()->json(['message' => 'Receita não vai no cartão. Escolha a conta.'], 422);
        }

        return response()->json($servico->lancar($request->user(), $dados), 201);
    }
}
