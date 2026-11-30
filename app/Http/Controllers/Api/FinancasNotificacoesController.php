<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FinancasDispositivo;
use App\Services\NotificacaoBancariaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe as notificações de banco que o app Android capturou (token do aparelho, sem sessão).
 */
class FinancasNotificacoesController extends Controller
{
    public function store(Request $request, NotificacaoBancariaService $servico): JsonResponse
    {
        $dispositivo = FinancasDispositivo::porToken($request->bearerToken());
        if (!$dispositivo) {
            return response()->json(['message' => 'Token ausente ou inválido.'], 401);
        }

        $dados = $request->validate([
            'itens'              => 'required|array|min:1|max:50',
            'itens.*.pacote'     => 'required|string|max:150',
            'itens.*.app'        => 'nullable|string|max:100',
            'itens.*.titulo'     => 'nullable|string|max:500',
            'itens.*.texto'      => 'required|string|max:4000',
            'itens.*.postada_em' => 'nullable|integer|min:0',
        ]);

        return response()->json($servico->receber($dispositivo, $dados['itens']));
    }
}
