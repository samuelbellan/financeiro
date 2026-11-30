<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cartao;
use App\Models\CartaoCompra;
use App\Models\CartaoParcela;
use App\Models\Transacao;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lançamento rápido do app do celular (voz ou texto livre).
 * Interpreta a frase com o mesmo motor do bot do Telegram (Gemini, com regex de reserva),
 * devolve um rascunho para o usuário conferir e só grava depois da confirmação.
 */
class LancamentoRapidoService
{
    public function __construct(
        protected GeminiService $gemini,
        protected WhatsappMessageParser $parser,
    ) {
    }

    /**
     * Transforma a frase em um rascunho de lançamento, um comando respondido ou um erro.
     *
     * @return array{tipo: string, rascunho?: array, resposta?: string, erro?: string}
     */
    public function interpretar(User $user, string $texto): array
    {
        $texto = trim($texto);
        if ($texto === '') {
            return ['tipo' => 'invalido', 'erro' => 'Não ouvi nada. Tente de novo.'];
        }

        $parsed = $this->gemini->parseMessage($texto, $user->id);
        if (($parsed['tipo'] ?? 'invalido') === 'invalido') {
            $parsed = $this->parser->parse($texto, $user->id);
        }

        $tipo = $parsed['tipo'] ?? 'invalido';

        if ($tipo === 'comando') {
            return ['tipo' => 'comando', 'resposta' => $this->responderComando($user, $parsed)];
        }

        if ($tipo !== 'transacao' || empty($parsed['valor']) || (float) $parsed['valor'] == 0.0) {
            return [
                'tipo' => 'invalido',
                'erro' => $parsed['erro'] ?? 'Não entendi. Exemplo: "gastei 45 no mercado no cartão" ou "recebi 3200 de salário".',
            ];
        }

        return ['tipo' => 'transacao', 'rascunho' => $this->montarRascunho($user, $parsed)];
    }

    /**
     * Normaliza a saída do interpretador no formato do formulário de confirmação.
     */
    public function montarRascunho(User $user, array $parsed): array
    {
        $cartoes = Cartao::where('user_id', $user->id)->where('ativo', true)->get();
        $destino = ($parsed['transacao_destino'] ?? 'casa') === 'cartao' && $cartoes->isNotEmpty() ? 'cartao' : 'conta';

        $cartaoId = null;
        if ($destino === 'cartao') {
            $cartaoId = $cartoes->firstWhere('id', (int) ($parsed['cartao_id'] ?? 0))?->id ?? $cartoes->first()->id;
        }

        $tipoCompra = $parsed['cartao_tipo_compra'] ?? 'avista';
        if (!in_array($tipoCompra, ['avista', 'parcelada', 'recorrente'], true)) {
            $tipoCompra = 'avista';
        }
        $parcelas = max(1, (int) ($parsed['numero_parcelas'] ?? 1));
        if ($tipoCompra === 'parcelada' && $parcelas < 2) {
            $tipoCompra = 'avista';
        }

        $data = now()->toDateString();
        if (!empty($parsed['data'])) {
            try {
                $data = Carbon::parse($parsed['data'])->toDateString();
            } catch (\Throwable) {
                // data inválida: fica hoje
            }
        }

        return [
            'destino'         => $destino,
            'cartao_id'       => $cartaoId,
            'tipo'            => ($parsed['transacao_tipo'] ?? 'despesa') === 'receita' ? 'receita' : 'despesa',
            'tipo_compra'     => $tipoCompra,
            'numero_parcelas' => $tipoCompra === 'parcelada' ? $parcelas : 1,
            'valor'           => round(abs((float) $parsed['valor']), 2),
            'descricao'       => ucfirst(trim((string) ($parsed['descricao'] ?? 'Lançamento'))),
            'categoria'       => $parsed['categoria'] ?? null,
            'subcategoria'    => $parsed['subcategoria'] ?? null,
            'data'            => $data,
        ];
    }

    /**
     * Grava o lançamento já conferido. $dados vem validado do controller.
     *
     * @return array{mensagem: string, tipo: string, id: int}
     */
    public function lancar(User $user, array $dados): array
    {
        if ($dados['destino'] === 'cartao') {
            $cartao = Cartao::where('user_id', $user->id)->findOrFail($dados['cartao_id']);
            $tipoCompra = $dados['tipo_compra'] ?? 'avista';
            $parcelas = $tipoCompra === 'parcelada' ? max(2, (int) $dados['numero_parcelas']) : 1;

            $compra = DB::transaction(function () use ($cartao, $dados, $tipoCompra, $parcelas) {
                $compra = CartaoCompra::create([
                    'cartao_id'       => $cartao->id,
                    'descricao'       => $dados['descricao'],
                    'valor_total'     => abs((float) $dados['valor']),
                    'tipo'            => $tipoCompra,
                    'numero_parcelas' => $parcelas,
                    'data_compra'     => $dados['data'],
                    'categoria'       => $dados['categoria'] ?? null,
                ]);
                self::gerarParcelas($compra);

                return $compra;
            });

            $extra = match ($tipoCompra) {
                'parcelada'  => " em {$parcelas}x",
                'recorrente' => ' (recorrente)',
                default      => '',
            };

            return [
                'tipo'     => 'cartao',
                'id'       => $compra->id,
                'mensagem' => "Compra de R$ " . self::moeda((float) $compra->valor_total) . "{$extra} lançada no {$cartao->nome}.",
            ];
        }

        $transacao = Transacao::create([
            'user_id'      => $user->id,
            'descricao'    => $dados['descricao'],
            'valor'        => abs((float) $dados['valor']),
            'tipo'         => $dados['tipo'],
            'categoria'    => $dados['categoria'] ?? null,
            'subcategoria' => $dados['subcategoria'] ?? null,
            'data'         => $dados['data'],
        ]);

        $rotulo = $transacao->tipo === 'receita' ? 'Receita' : 'Despesa';

        return [
            'tipo'     => 'conta',
            'id'       => $transacao->id,
            'mensagem' => "{$rotulo} de R$ " . self::moeda((float) $transacao->valor) . " lançada na conta.",
        ];
    }

    /**
     * Mesma regra do CartoesController: centavo de arredondamento na 1ª parcela; recorrente gera 12 meses.
     */
    public static function gerarParcelas(CartaoCompra $compra): void
    {
        $numParcelas = $compra->tipo === 'parcelada' ? (int) $compra->numero_parcelas : 1;
        $valorTotal = (float) $compra->valor_total;
        $valorBase = round($valorTotal / $numParcelas, 2);
        $diferenca = round($valorTotal - ($valorBase * $numParcelas), 2);
        $dataCompra = Carbon::parse($compra->data_compra);
        $cartao = $compra->cartao;

        for ($i = 1; $i <= $numParcelas; $i++) {
            $valor = $i === 1 ? round($valorBase + $diferenca, 2) : $valorBase;

            CartaoParcela::create([
                'cartao_compra_id' => $compra->id,
                'numero_parcela'   => $i,
                'valor_parcela'    => $valor,
                'data_vencimento'  => CreditCardService::calcularVencimentoParcela($cartao, $dataCompra, $i),
                'status'           => 'aberta',
            ]);

            if ($compra->tipo === 'recorrente' && $i === 1) {
                for ($j = 2; $j <= 12; $j++) {
                    CartaoParcela::create([
                        'cartao_compra_id' => $compra->id,
                        'numero_parcela'   => $j,
                        'valor_parcela'    => $valor,
                        'data_vencimento'  => CreditCardService::calcularVencimentoParcela($cartao, $dataCompra->copy()->addMonths($j - 1), 1),
                        'status'           => 'aberta',
                    ]);
                }
            }
        }
    }

    /**
     * Respostas curtas para perguntas faladas ("qual meu saldo", "quanto está a fatura do visa", "últimos lançamentos").
     */
    protected function responderComando(User $user, array $parsed): string
    {
        $comando = $parsed['comando'] ?? '';
        $mes = (int) ($parsed['mes'] ?? now()->month);
        $ano = (int) ($parsed['ano'] ?? now()->year);
        $nomeMes = Carbon::create($ano, $mes, 1)->locale('pt_BR')->translatedFormat('F/Y');

        if ($comando === 'saldo' || $comando === 'fatura_pdf') {
            $destino = $parsed['saldo_destino'] ?? $parsed['fatura_destino'] ?? 'casa';
            if ($destino === 'cartao') {
                $cartao = Cartao::where('user_id', $user->id)->find($parsed['cartao_id'] ?? 0)
                    ?? Cartao::where('user_id', $user->id)->where('ativo', true)->first();
                if (!$cartao) {
                    return 'Nenhum cartão cadastrado.';
                }
                $fatura = (float) CartaoParcela::whereHas('compra', fn ($q) => $q->where('cartao_id', $cartao->id))
                    ->whereMonth('data_vencimento', $mes)->whereYear('data_vencimento', $ano)
                    ->sum('valor_parcela');

                return "Fatura do {$cartao->nome} em {$nomeMes}: R$ " . self::moeda($fatura) . '.';
            }

            $resumo = FinancialSummaryService::generateSummary($user, $mes, $ano);

            return 'Saldo em conta: R$ ' . self::moeda($resumo['saldo_cc'])
                . ". Previsão para o fim de {$nomeMes}: R$ " . self::moeda($resumo['saldo_final_conta']) . '.';
        }

        if ($comando === 'listar') {
            $ultimas = Transacao::where('user_id', $user->id)->orderByDesc('data')->orderByDesc('id')->limit(5)->get();
            if ($ultimas->isEmpty()) {
                return 'Nenhum lançamento ainda.';
            }

            return "Últimos lançamentos:\n" . $ultimas->map(fn ($t) => $t->data->format('d/m') . ' · '
                . ($t->tipo === 'receita' ? '+' : '−') . 'R$ ' . self::moeda((float) $t->valor) . ' · ' . $t->descricao)->implode("\n");
        }

        return 'Fale um gasto ("gastei 30 de uber"), uma compra no cartão ("comprei um tênis de 600 em 3x no visa"), '
            . 'uma receita ("recebi 3200 de salário") ou pergunte "qual meu saldo" / "quanto está a fatura".';
    }

    public static function moeda(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }
}
