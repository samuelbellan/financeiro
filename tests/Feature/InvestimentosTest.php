<?php

namespace Tests\Feature;

use App\Models\Investimento;
use App\Models\InvestimentoMovimento;
use App\Models\Transacao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestimentosTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Investimento $cdb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user)->post(route('investimentos.store'), [
            'nome' => 'CDB', 'tipo' => 'CDB', 'valor_atual' => 769,
        ])->assertRedirect(route('investimentos.index'));
        $this->cdb = Investimento::firstOrFail();
    }

    private function saldoConta(): float
    {
        return (float) Transacao::where('user_id', $this->user->id)
            ->selectRaw("SUM(CASE WHEN tipo = 'receita' THEN valor ELSE -valor END) as t")->value('t');
    }

    public function test_valor_inicial_nao_lanca_na_conta(): void
    {
        $this->assertSame('769.00', $this->cdb->valor_atual);
        $this->assertSame(0, Transacao::count());
    }

    public function test_aporte_sai_da_conta_e_soma_no_investimento(): void
    {
        Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Salário', 'valor' => 3000, 'tipo' => 'receita', 'data' => now()->toDateString()]);

        $this->actingAs($this->user)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'aporte', 'valor' => 500, 'data' => now()->toDateString(), 'lancar_na_conta' => '1',
        ])->assertRedirect();

        $this->assertSame('1269.00', $this->cdb->fresh()->valor_atual);
        $this->assertEqualsWithDelta(2500, $this->saldoConta(), 0.001);
        $t = Transacao::where('categoria', 'Investimentos')->firstOrFail();
        $this->assertSame('despesa', $t->tipo);

        // Aporte não conta como despesa do mês na tela de finanças.
        $resp = $this->actingAs($this->user)->get(route('financas.index'));
        $resp->assertOk();
        $this->assertEqualsWithDelta(0, (float) $resp->viewData('despesasMes'), 0.001);
        $this->assertEqualsWithDelta(1269, $resp->viewData('totalInvestido'), 0.001);
    }

    public function test_resgate_volta_para_a_conta_e_nao_passa_do_valor_atual(): void
    {
        $this->actingAs($this->user)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'resgate', 'valor' => 1000, 'data' => now()->toDateString(),
        ])->assertSessionHasErrors('valor');

        $this->actingAs($this->user)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'resgate', 'valor' => 269, 'data' => now()->toDateString(), 'lancar_na_conta' => '1',
        ])->assertRedirect();

        $this->assertSame('500.00', $this->cdb->fresh()->valor_atual);
        $this->assertEqualsWithDelta(269, $this->saldoConta(), 0.001);
    }

    public function test_apagar_movimento_apaga_lancamento_e_desfaz_valor(): void
    {
        $this->actingAs($this->user)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'aporte', 'valor' => 100, 'data' => now()->toDateString(), 'lancar_na_conta' => '1',
        ]);
        $mov = InvestimentoMovimento::firstOrFail();

        $this->actingAs($this->user)->delete(route('investimentos.movimentos.destroy', $mov))->assertRedirect();

        $this->assertSame('769.00', $this->cdb->fresh()->valor_atual);
        $this->assertSame(0, Transacao::count());
        $this->assertSame(0, InvestimentoMovimento::count());
    }

    public function test_apagar_lancamento_na_conta_desfaz_no_investimento(): void
    {
        $this->actingAs($this->user)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'aporte', 'valor' => 100, 'data' => now()->toDateString(), 'lancar_na_conta' => '1',
        ]);
        $t = Transacao::firstOrFail();

        $this->actingAs($this->user)->delete(route('financas.destroy', $t))->assertRedirect();

        $this->assertSame('769.00', $this->cdb->fresh()->valor_atual);
        $this->assertSame(0, InvestimentoMovimento::count());
    }

    public function test_vincular_lancamento_do_extrato_nao_mexe_no_valor(): void
    {
        $t = Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Aplicação CDB', 'valor' => 2000, 'tipo' => 'despesa', 'categoria' => 'Outros', 'data' => '2026-07-08']);

        $this->actingAs($this->user)->get(route('investimentos.index'))->assertOk()->assertSee('Aplicação CDB');

        $this->actingAs($this->user)->post(route('investimentos.vincular'), [
            'transacao_id' => $t->id, 'investimento_id' => $this->cdb->id,
        ])->assertRedirect();

        $this->assertSame('769.00', $this->cdb->fresh()->valor_atual);
        $this->assertSame('Investimentos', $t->fresh()->categoria);
        $this->assertEqualsWithDelta(2000, $this->cdb->fresh()->load('movimentos')->totalAplicadoLiquido(), 0.001);

        // Desligar mantém o lançamento na conta.
        $this->actingAs($this->user)->delete(route('investimentos.movimentos.destroy', InvestimentoMovimento::firstOrFail()));
        $this->assertNotNull($t->fresh());
    }

    public function test_outro_usuario_nao_mexe(): void
    {
        $outro = User::factory()->create();
        $this->actingAs($outro)->post(route('investimentos.movimentos.store', $this->cdb), [
            'tipo' => 'aporte', 'valor' => 10, 'data' => now()->toDateString(),
        ])->assertForbidden();
    }
}
