<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Investimento;
use App\Models\InvestimentoMovimento;
use App\Models\Transacao;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Área de investimentos (CDB etc.).
 *
 * Aporte = sai da conta corrente (lançamento de despesa, categoria "Investimentos").
 * Resgate = volta para a conta corrente (lançamento de receita, categoria "Investimentos").
 * Esses lançamentos mexem no saldo da conta, mas não contam como receita/despesa do mês.
 */
class InvestimentosController extends Controller
{
    public const CATEGORIA = 'Investimentos';

    public function index()
    {
        $userId = Auth::id();

        $investimentos = Investimento::where('user_id', $userId)
            ->with('movimentos.transacao')
            ->orderByDesc('ativo')
            ->orderBy('nome')
            ->get();

        $ativos = $investimentos->where('ativo', true);
        $totalAtual = (float) $ativos->sum('valor_atual');
        $totalLiquido = (float) $ativos->sum(fn ($i) => $i->totalAplicadoLiquido());

        // Lançamentos da conta que parecem aplicação/resgate e ainda não estão ligados a nenhum investimento.
        $sugestoes = Transacao::where('user_id', $userId)
            ->semInvestimento()
            ->where(function ($q) {
                foreach (['%cdb%', '%lci%', '%lca%', '%tesouro%', '%resgate%', '%aplica%', '%invest%'] as $termo) {
                    $q->orWhereRaw('LOWER(descricao) LIKE ?', [$termo]);
                }
                $q->orWhere('categoria', self::CATEGORIA);
            })
            ->whereRaw('LOWER(descricao) NOT LIKE ?', ['%remunera%'])
            ->whereRaw('LOWER(descricao) NOT LIKE ?', ['%remun %'])
            ->orderByDesc('data')
            ->limit(30)
            ->get();

        $saldoConta = (float) (Transacao::where('user_id', $userId)
            ->selectRaw("SUM(CASE WHEN tipo = 'receita' THEN valor ELSE -valor END) as total")
            ->value('total') ?? 0);

        return view('financas.investimentos', [
            'investimentos' => $investimentos,
            'totalAtual'    => $totalAtual,
            'totalLiquido'  => $totalLiquido,
            'sugestoes'     => $sugestoes,
            'saldoConta'    => $saldoConta,
            'tipos'         => Investimento::TIPOS,
        ]);
    }

    public function store(Request $request)
    {
        $dados = $this->validarInvestimento($request);
        $dados['user_id'] = Auth::id();
        $dados['valor_atual'] = (float) ($dados['valor_atual'] ?? 0);
        $dados['valor_atual_em'] = now()->toDateString();

        Investimento::create($dados);

        return redirect()->route('investimentos.index')->with('success', 'Investimento cadastrado!');
    }

    public function update(Request $request, Investimento $investimento)
    {
        $this->autorizar($investimento);
        $dados = $this->validarInvestimento($request);

        if (array_key_exists('valor_atual', $dados) && $dados['valor_atual'] !== null
            && round((float) $dados['valor_atual'], 2) !== round((float) $investimento->valor_atual, 2)) {
            $dados['valor_atual_em'] = now()->toDateString();
        } else {
            unset($dados['valor_atual']);
        }
        $dados['ativo'] = $request->boolean('ativo', true);

        $nomeAntigo = $investimento->nome;
        $investimento->update($dados);

        // Mantém a subcategoria dos lançamentos ligados com o nome novo.
        if ($nomeAntigo !== $investimento->nome) {
            Transacao::whereIn('id', $investimento->movimentos()->whereNotNull('transacao_id')->pluck('transacao_id'))
                ->where('categoria', self::CATEGORIA)
                ->update(['subcategoria' => $investimento->nome]);
        }

        return redirect()->route('investimentos.index')->with('success', 'Investimento atualizado!');
    }

    /** Atualiza só o valor atual (rendimento do mês, extrato do banco). */
    public function atualizarValor(Request $request, Investimento $investimento)
    {
        $this->autorizar($investimento);
        $dados = $request->validate(['valor_atual' => 'required|numeric|min:0']);

        $investimento->update([
            'valor_atual'    => $dados['valor_atual'],
            'valor_atual_em' => now()->toDateString(),
        ]);

        return redirect()->route('investimentos.index')->with('success', 'Valor atual de ' . $investimento->nome . ' atualizado!');
    }

    public function destroy(Investimento $investimento)
    {
        $this->autorizar($investimento);
        // Os lançamentos da conta ficam (o dinheiro realmente saiu/entrou); só perdem o vínculo.
        $investimento->delete();

        return redirect()->route('investimentos.index')->with('success', 'Investimento removido. Os lançamentos da conta corrente foram mantidos.');
    }

    /** Aporte ou resgate novo; por padrão lança também na conta corrente. */
    public function storeMovimento(Request $request, Investimento $investimento)
    {
        $this->autorizar($investimento);
        $dados = $request->validate([
            'tipo'       => 'required|in:aporte,resgate',
            'valor'      => 'required|numeric|min:0.01',
            'data'       => 'required|date',
            'observacao' => 'nullable|string|max:255',
        ]);
        $lancarNaConta = $request->boolean('lancar_na_conta', true);
        $valor = round((float) $dados['valor'], 2);

        if ($dados['tipo'] === 'resgate' && $valor > (float) $investimento->valor_atual + 0.001) {
            return back()->withErrors(['valor' => 'O resgate é maior que o valor atual do investimento (R$ '
                . number_format((float) $investimento->valor_atual, 2, ',', '.') . '). Atualize o valor atual antes, se ele rendeu.'])->withInput();
        }

        DB::transaction(function () use ($investimento, $dados, $valor, $lancarNaConta) {
            $transacaoId = null;
            if ($lancarNaConta) {
                $transacao = Transacao::create([
                    'user_id'      => $investimento->user_id,
                    'descricao'    => ($dados['tipo'] === 'aporte' ? 'Aplicação ' : 'Resgate ') . $investimento->nome,
                    'valor'        => $valor,
                    'tipo'         => $dados['tipo'] === 'aporte' ? 'despesa' : 'receita',
                    'categoria'    => self::CATEGORIA,
                    'subcategoria' => $investimento->nome,
                    'data'         => $dados['data'],
                    'memo'         => $dados['observacao'] ?? null,
                ]);
                $transacaoId = $transacao->id;
            }

            InvestimentoMovimento::create([
                'investimento_id'     => $investimento->id,
                'user_id'             => $investimento->user_id,
                'tipo'                => $dados['tipo'],
                'valor'               => $valor,
                'data'                => $dados['data'],
                'transacao_id'        => $transacaoId,
                'transacao_criada'    => $lancarNaConta,
                'ajustou_valor_atual' => true,
                'observacao'          => $dados['observacao'] ?? null,
            ]);

            $investimento->valor_atual = round((float) $investimento->valor_atual + ($dados['tipo'] === 'aporte' ? $valor : -$valor), 2);
            $investimento->save();
        });

        $msg = $dados['tipo'] === 'aporte' ? 'Aporte registrado' : 'Resgate registrado';
        $msg .= $lancarNaConta ? ' e lançado na conta corrente!' : ' (sem lançamento na conta).';

        return redirect()->route('investimentos.index')->with('success', $msg);
    }

    /** Liga um lançamento que já existe na conta (ex.: veio do extrato) a um investimento. */
    public function vincular(Request $request)
    {
        $dados = $request->validate([
            'transacao_id'    => 'required|integer',
            'investimento_id' => 'required|integer',
            'somar_ao_valor'  => 'nullable|boolean',
        ]);
        $userId = Auth::id();
        $transacao = Transacao::where('user_id', $userId)->findOrFail($dados['transacao_id']);
        $investimento = Investimento::where('user_id', $userId)->findOrFail($dados['investimento_id']);

        if ($transacao->investimentoMovimento()->exists()) {
            return back()->withErrors(['vincular' => 'Esse lançamento já está ligado a um investimento.']);
        }

        $somar = $request->boolean('somar_ao_valor');
        $tipo = $transacao->tipo === 'despesa' ? 'aporte' : 'resgate';
        $valor = round((float) $transacao->valor, 2);

        DB::transaction(function () use ($transacao, $investimento, $tipo, $valor, $somar) {
            InvestimentoMovimento::create([
                'investimento_id'     => $investimento->id,
                'user_id'             => $investimento->user_id,
                'tipo'                => $tipo,
                'valor'               => $valor,
                'data'                => $transacao->data,
                'transacao_id'        => $transacao->id,
                'transacao_criada'    => false,
                'ajustou_valor_atual' => $somar,
            ]);

            $transacao->update(['categoria' => self::CATEGORIA, 'subcategoria' => $investimento->nome]);

            if ($somar) {
                $investimento->valor_atual = max(0, round((float) $investimento->valor_atual + ($tipo === 'aporte' ? $valor : -$valor), 2));
                $investimento->save();
            }
        });

        return redirect()->route('investimentos.index')->with('success', 'Lançamento "' . $transacao->descricao . '" ligado a ' . $investimento->nome . '.');
    }

    public function destroyMovimento(InvestimentoMovimento $movimento)
    {
        if ($movimento->user_id !== Auth::id()) {
            abort(403);
        }

        DB::transaction(function () use ($movimento) {
            $transacao = $movimento->transacao;
            if ($movimento->transacao_criada && $transacao) {
                // Apaga o lançamento da conta; o evento em Transacao desfaz o valor e o movimento cai junto (cascade).
                $transacao->delete();
                return;
            }

            $movimento->desfazerNoValorAtual();
            $movimento->delete(); // lançamento do extrato fica na conta, só perde o vínculo
        });

        return redirect()->route('investimentos.index')->with('success', 'Movimento removido.');
    }

    private function validarInvestimento(Request $request): array
    {
        return $request->validate([
            'nome'          => 'required|string|max:120',
            'tipo'          => 'required|string|max:30',
            'instituicao'   => 'nullable|string|max:120',
            'rentabilidade' => 'nullable|string|max:60',
            'liquidez'      => 'nullable|string|max:60',
            'vencimento'    => 'nullable|date',
            'valor_atual'   => 'nullable|numeric|min:0',
        ]);
    }

    private function autorizar(Investimento $investimento): void
    {
        if ($investimento->user_id !== Auth::id()) {
            abort(403);
        }
    }
}
