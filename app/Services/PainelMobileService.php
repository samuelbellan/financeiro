<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Cartao;
use App\Models\CartaoCompra;
use App\Models\CartaoParcela;
use App\Models\Categoria;
use App\Models\Transacao;
use App\Models\User;
use Carbon\Carbon;

/**
 * Dados do app do celular: números do mês, gastos por categoria, cartões e insights.
 * Os totais do mês vêm do FinancialSummaryService (mesma conta do resumo do WhatsApp/PDF).
 */
class PainelMobileService
{
    public function montar(User $user, int $mes, int $ano): array
    {
        $resumo = FinancialSummaryService::generateSummary($user, $mes, $ano);
        $inicio = Carbon::create($ano, $mes, 1)->startOfDay();
        $fim = $inicio->copy()->endOfMonth();

        $gastosMes = $this->gastosPorCategoria($user, $inicio, $fim);
        $mediaAnterior = $this->mediaCategoriasMesesAnteriores($user, $inicio, 3);

        $categorias = [];
        foreach ($gastosMes as $cat => $valor) {
            $categorias[] = [
                'categoria' => $cat,
                'valor'     => round($valor, 2),
                'media'     => round($mediaAnterior[$cat] ?? 0, 2),
            ];
        }

        return [
            'mes'          => $mes,
            'ano'          => $ano,
            'mes_nome'     => ucfirst($inicio->copy()->locale('pt_BR')->translatedFormat('F \d\e Y')),
            'atualizado'   => now()->format('d/m H:i'),
            'numeros'      => [
                'saldo_conta'         => round($resumo['saldo_cc'], 2),
                'previsao_fim_mes'    => round($resumo['saldo_final_conta'], 2),
                'entradas_realizadas' => round($resumo['entradas_realizadas'], 2),
                'entradas_faltam'     => round($resumo['entradas_faltam'], 2),
                'saidas_realizadas'   => round($resumo['saidas_realizadas'], 2),
                'saidas_faltam'       => round($resumo['saidas_faltam'], 2),
                'faturas_abertas'     => round($resumo['faturas_abertas'], 2),
                'resultado_mes'       => round($resumo['resultado_liquido_mes'], 2),
            ],
            'categorias'   => $categorias,
            'limites'      => array_map(fn ($l) => [
                'categoria' => $l['categoria'],
                'cartao'    => $l['cartao'],
                'gasto'     => round($l['gasto'], 2),
                'limite'    => round($l['limite'], 2),
            ], $resumo['limites_categoria']),
            'cartoes'      => $this->cartoes($user, $mes, $ano),
            'ultimos'      => $this->ultimosLancamentos($user),
            'insights'     => $this->insights($user, $resumo, $categorias, $inicio, $fim),
            'opcoes'       => [
                'cartoes'    => Cartao::where('user_id', $user->id)->where('ativo', true)->orderBy('nome')->get(['id', 'nome'])->toArray(),
                'categorias' => Categoria::where('user_id', $user->id)->orderBy('nome')->pluck('nome')->values()->toArray(),
            ],
        ];
    }

    /**
     * Despesas da conta (sem pagamento de fatura) + parcelas de cartão que vencem no período, por categoria.
     *
     * @return array<string, float> ordenado do maior para o menor
     */
    public function gastosPorCategoria(User $user, Carbon $inicio, Carbon $fim): array
    {
        $porSlug = [];
        $rotulos = [];
        $somar = function (?string $categoria, float $valor) use (&$porSlug, &$rotulos, $user) {
            $rotulo = trim((string) $categoria) === '' ? 'Sem categoria' : CategorySanitizer::sanitize($categoria, $this->categoriasDoUsuario($user));
            $slug = CategorySanitizer::slug($rotulo);
            $porSlug[$slug] = ($porSlug[$slug] ?? 0) + $valor;
            // "Saúde", "SAUDE" e "Saude" viram uma linha só; fica a grafia cadastrada ou a acentuada.
            if (!isset($rotulos[$slug]) || (strlen($rotulo) !== mb_strlen($rotulo) && strlen($rotulos[$slug]) === mb_strlen($rotulos[$slug]))) {
                $rotulos[$slug] = $rotulo;
            }
        };

        Transacao::where('user_id', $user->id)
            ->where('tipo', 'despesa')
            ->whereDate('data', '>=', $inicio->toDateString())
            ->whereDate('data', '<=', $fim->toDateString())
            ->get(['categoria', 'valor', 'descricao'])
            ->each(function ($t) use ($somar) {
                if (self::ehPagamentoDeFatura($t->categoria, $t->descricao)) {
                    return; // já contado pelas parcelas do cartão
                }
                $somar($t->categoria, (float) $t->valor);
            });

        CartaoParcela::whereHas('compra.cartao', fn ($q) => $q->where('user_id', $user->id))
            ->whereDate('data_vencimento', '>=', $inicio->toDateString())
            ->whereDate('data_vencimento', '<=', $fim->toDateString())
            ->with('compra:id,categoria')
            ->get(['id', 'cartao_compra_id', 'valor_parcela'])
            ->each(fn ($p) => $somar($p->compra->categoria ?? null, (float) $p->valor_parcela));

        $totais = [];
        foreach ($porSlug as $slug => $valor) {
            if ($valor > 0.004) {
                $totais[$rotulos[$slug]] = $valor;
            }
        }
        arsort($totais);

        return $totais;
    }

    /** @var array<int, array<int, string>> */
    private array $categoriasCache = [];

    private function categoriasDoUsuario(User $user): array
    {
        return $this->categoriasCache[$user->id] ??= Categoria::where('user_id', $user->id)->pluck('nome')->toArray();
    }

    /** @return array<string, float> */
    protected function mediaCategoriasMesesAnteriores(User $user, Carbon $inicioMes, int $meses): array
    {
        $soma = [];
        for ($i = 1; $i <= $meses; $i++) {
            $ini = $inicioMes->copy()->subMonthsNoOverflow($i);
            foreach ($this->gastosPorCategoria($user, $ini, $ini->copy()->endOfMonth()) as $cat => $v) {
                $soma[$cat] = ($soma[$cat] ?? 0) + $v;
            }
        }

        return array_map(fn ($v) => $v / $meses, $soma);
    }

    protected function cartoes(User $user, int $mes, int $ano): array
    {
        return Cartao::where('user_id', $user->id)->where('ativo', true)->orderBy('nome')->get()
            ->map(function (Cartao $c) use ($mes, $ano) {
                $parcelas = CartaoParcela::whereHas('compra', fn ($q) => $q->where('cartao_id', $c->id));
                $faturaMes = (float) (clone $parcelas)->whereMonth('data_vencimento', $mes)->whereYear('data_vencimento', $ano)->sum('valor_parcela');
                $emAberto = (float) (clone $parcelas)->where('status', '!=', 'paga')->sum('valor_parcela');
                $limite = (float) $c->limite;

                return [
                    'id'              => $c->id,
                    'nome'            => $c->nome,
                    'cor'             => $c->cor,
                    'fatura_mes'      => round($faturaMes, 2),
                    'limite'          => round($limite, 2),
                    'limite_usado'    => round($emAberto, 2),
                    'dia_vencimento'  => $c->dia_vencimento,
                    'dia_fechamento'  => $c->dia_fechamento,
                ];
            })->values()->toArray();
    }

    protected function ultimosLancamentos(User $user, int $limite = 10): array
    {
        $conta = Transacao::where('user_id', $user->id)->orderByDesc('data')->orderByDesc('id')->limit($limite)->get()
            ->map(fn ($t) => [
                'origem'    => 'conta',
                'data'      => $t->data?->toDateString(),
                'descricao' => $t->descricao,
                'categoria' => $t->categoria,
                'valor'     => (float) $t->valor * ($t->tipo === 'receita' ? 1 : -1),
                'criado'    => $t->created_at?->timestamp ?? 0,
            ]);

        $cartao = CartaoCompra::whereHas('cartao', fn ($q) => $q->where('user_id', $user->id))
            ->with('cartao:id,nome')->orderByDesc('data_compra')->orderByDesc('id')->limit($limite)->get()
            ->map(fn ($c) => [
                'origem'    => $c->cartao->nome ?? 'Cartão',
                'data'      => Carbon::parse($c->data_compra)->toDateString(),
                'descricao' => $c->descricao . ($c->tipo === 'parcelada' ? " ({$c->numero_parcelas}x)" : ''),
                'categoria' => $c->categoria,
                'valor'     => -(float) $c->valor_total,
                'criado'    => $c->created_at?->timestamp ?? 0,
            ]);

        return $conta->concat($cartao)
            ->sortByDesc(fn ($l) => [$l['data'], $l['criado']])
            ->take($limite)
            ->map(fn ($l) => array_diff_key($l, ['criado' => true]))
            ->values()->toArray();
    }

    /**
     * Frases curtas e acionáveis, da mais importante para a menos.
     *
     * @return array<int, array{nivel: string, texto: string}>
     */
    protected function insights(User $user, array $resumo, array $categorias, Carbon $inicio, Carbon $fim): array
    {
        $r = fn (float $v) => 'R$ ' . LancamentoRapidoService::moeda($v);
        $lista = [];

        if ($resumo['saldo_final_conta'] < 0) {
            $lista[] = ['nivel' => 'alerta', 'texto' => 'A conta deve fechar o mês negativa em ' . $r(abs($resumo['saldo_final_conta'])) . '. Segure gastos que não são essenciais.'];
        }

        foreach ($resumo['limites_categoria'] as $l) {
            if ($l['ultrapassou'] > 0) {
                $lista[] = ['nivel' => 'alerta', 'texto' => "{$l['categoria']} passou do teto em " . $r($l['ultrapassou']) . " ({$r($l['gasto'])} de {$r($l['limite'])})."];
            } elseif ($l['limite'] > 0 && $l['gasto'] / $l['limite'] >= 0.8) {
                $lista[] = ['nivel' => 'atencao', 'texto' => "{$l['categoria']} já usou " . (int) round($l['gasto'] / $l['limite'] * 100) . '% do teto. Restam ' . $r($l['falta']) . '.'];
            }
        }

        // Categorias bem acima da média dos 3 meses anteriores.
        $acima = [];
        foreach ($categorias as $c) {
            if ($c['media'] > 0 && $c['valor'] > $c['media'] * 1.3 && $c['valor'] - $c['media'] >= 50) {
                $acima[] = $c + ['pct' => (int) round(($c['valor'] / $c['media'] - 1) * 100)];
            }
        }
        usort($acima, fn ($a, $b) => ($b['valor'] - $b['media']) <=> ($a['valor'] - $a['media']));
        foreach (array_slice($acima, 0, 2) as $c) {
            $lista[] = ['nivel' => 'atencao', 'texto' => "{$c['categoria']}: {$r($c['valor'])} este mês, {$c['pct']}% acima da sua média ({$r($c['media'])})."];
        }

        // Ritmo dos gastos da conta no mês corrente.
        $hoje = now();
        if ($hoje->between($inicio, $fim) && $hoje->day >= 5 && $hoje->day <= $fim->day - 3) {
            $gastoAteHoje = $resumo['saidas_realizadas'];
            $projecao = $gastoAteHoje / $hoje->day * $fim->day;
            $lista[] = ['nivel' => 'info', 'texto' => 'Neste ritmo, as saídas da conta fecham o mês em ' . $r($projecao) . ' (' . $r($gastoAteHoje / $hoje->day) . ' por dia).'];
        }

        // Maior categoria do mês.
        $total = array_sum(array_column($categorias, 'valor'));
        if ($total > 0 && !empty($categorias)) {
            $top = $categorias[0];
            $lista[] = ['nivel' => 'info', 'texto' => "Maior gasto do mês: {$top['categoria']}, " . (int) round($top['valor'] / $total * 100) . '% do total (' . $r($top['valor']) . ').'];
        }

        if ($resumo['total_a_prazo'] > 0 && $resumo['total_a_prazo'] > $resumo['total_a_vista']) {
            $lista[] = ['nivel' => 'atencao', 'texto' => 'Parcelas de compras antigas (' . $r($resumo['total_a_prazo']) . ') pesam mais que as compras à vista na fatura. Evite parcelar de novo agora.'];
        }

        if ($resumo['resultado_liquido_mes'] > 0 && $resumo['saldo_final_conta'] >= 0) {
            $lista[] = ['nivel' => 'bom', 'texto' => 'O mês deve fechar com sobra de ' . $r($resumo['resultado_liquido_mes']) . '. Que tal guardar ' . $r($resumo['resultado_liquido_mes'] * 0.2) . ' (20%)?'];
        }

        return array_slice($lista, 0, 7);
    }

    public static function ehPagamentoDeFatura(?string $categoria, ?string $descricao): bool
    {
        $texto = mb_strtolower(($categoria ?? '') . ' ' . ($descricao ?? ''));

        return str_contains($texto, 'fatura') || str_contains($texto, 'pagamento cartao') || str_contains($texto, 'pagamento cartão');
    }
}
