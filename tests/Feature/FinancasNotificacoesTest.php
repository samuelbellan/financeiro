<?php

namespace Tests\Feature;

use App\Models\Cartao;
use App\Models\CartaoCompra;
use App\Models\FinancasNotificacao;
use App\Models\User;
use App\Services\GeminiService;
use App\Services\NotificacaoBancariaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class FinancasNotificacoesTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Cartao $cartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->cartao = Cartao::create([
            'user_id' => $this->user->id, 'nome' => 'VISA SX', 'limite' => 5000,
            'dia_fechamento' => 5, 'dia_vencimento' => 12, 'ativo' => true,
        ]);
    }

    private function fakeGemini(array $resposta): void
    {
        $mock = Mockery::mock(GeminiService::class);
        $mock->shouldReceive('parseMessage')->andReturn($resposta);
        $this->app->instance(GeminiService::class, $mock);
    }

    private function token(): string
    {
        return $this->actingAs($this->user)->postJson('/financas/app/dispositivo', ['nome' => 'Android'])
            ->assertCreated()->json('token');
    }

    private function enviar(string $token, array $itens)
    {
        // Sem sessão: o app Android só manda o token.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->postJson('/api/financas/notificacoes', ['itens' => $itens]);
    }

    public function test_token_do_aparelho_e_obrigatorio(): void
    {
        $this->postJson('/api/financas/notificacoes', ['itens' => [['pacote' => 'x', 'texto' => 'R$ 1']]])->assertUnauthorized();
        $this->withToken('fin_invalido')->postJson('/api/financas/notificacoes', ['itens' => [['pacote' => 'x', 'texto' => 'R$ 1']]])->assertUnauthorized();
    }

    public function test_compra_no_cartao_vira_pendente_e_repetida_e_descartada(): void
    {
        $this->fakeGemini([
            'tipo' => 'transacao', 'transacao_destino' => 'cartao', 'cartao_id' => $this->cartao->id,
            'cartao_tipo_compra' => 'avista', 'transacao_tipo' => 'despesa', 'valor' => 45.9, 'descricao' => 'padaria pão quente',
        ]);
        $token = $this->token();
        $item = ['pacote' => 'com.nu.production', 'app' => 'Nubank', 'titulo' => 'Compra aprovada',
            'texto' => 'Compra de R$ 45,90 APROVADA em PADARIA PAO QUENTE', 'postada_em' => 1796000000000];

        $this->enviar($token, [$item])->assertOk()->assertJson(['recebidas' => 1, 'pendentes' => 1]);
        $this->enviar($token, [$item])->assertOk()->assertJson(['repetidas' => 1, 'pendentes' => 0]);

        $n = FinancasNotificacao::sole();
        $this->assertSame('pendente', $n->status);
        $this->assertSame('cartao', $n->rascunho['destino']);
        $this->assertEquals(45.9, $n->rascunho['valor']);
        $this->assertSame($n->recebida_em->toDateString(), $n->rascunho['data']);
        $this->assertSame(0, CartaoCompra::count()); // nada é lançado sozinho
    }

    public function test_aviso_sem_valor_ou_oferta_nao_vira_pendente(): void
    {
        $this->fakeGemini(['tipo' => 'invalido']);
        $token = $this->token();

        $this->enviar($token, [
            ['pacote' => 'com.itau', 'texto' => 'Seu código de acesso é 123456'],
            ['pacote' => 'com.itau', 'texto' => 'Você tem R$ 10.000,00 de empréstimo pré-aprovado'],
        ])->assertOk()->assertJson(['recebidas' => 2, 'pendentes' => 0, 'ignoradas' => 2]);
    }

    public function test_sem_gemini_usa_regras_locais(): void
    {
        $this->assertSame('casa', NotificacaoBancariaService::regrasLocais('Pix enviado', 'Você enviou um Pix de R$ 120,00 para JOAO SILVA')['transacao_destino']);
        $receita = NotificacaoBancariaService::regrasLocais('Pix recebido', 'Você recebeu R$ 1.250,50 de MARIA');
        $this->assertSame('receita', $receita['transacao_tipo']);
        $this->assertEquals(1250.5, $receita['valor']);
        $this->assertSame('cartao', NotificacaoBancariaService::regrasLocais('Compra aprovada', 'Compra no crédito de R$ 89,90 em MERCADO BOM')['transacao_destino']);
        $this->assertNull(NotificacaoBancariaService::regrasLocais('Oferta', 'Seu limite subiu para R$ 3.000,00'));

        $this->fakeGemini(['tipo' => 'invalido', 'erro' => 'Nenhuma Inteligência Artificial respondeu no momento.']);
        $this->enviar($this->token(), [['pacote' => 'com.nu.production', 'titulo' => 'Pix enviado', 'texto' => 'Você enviou um Pix de R$ 120,00 para JOAO SILVA']])
            ->assertJson(['pendentes' => 1]);
        $this->assertSame('JOAO SILVA', FinancasNotificacao::sole()->rascunho['descricao']);
    }

    public function test_pendente_aparece_no_resumo_e_e_marcada_ao_lancar(): void
    {
        $this->fakeGemini(['tipo' => 'transacao', 'transacao_destino' => 'casa', 'transacao_tipo' => 'despesa', 'valor' => 120, 'descricao' => 'Pix João']);
        $this->enviar($this->token(), [['pacote' => 'com.nu.production', 'texto' => 'Pix de R$ 120,00 enviado']]);
        $n = FinancasNotificacao::sole();

        $this->actingAs($this->user)->getJson('/financas/app/resumo')
            ->assertJsonPath('notificacoes.0.id', $n->id)
            ->assertJsonPath('notificacoes.0.rascunho.valor', 120);

        $this->actingAs($this->user)->postJson('/financas/app/lancar', $n->rascunho + ['notificacao_id' => $n->id])->assertCreated();

        $n->refresh();
        $this->assertSame('lancada', $n->status);
        $this->assertSame('conta', $n->lancamento_tipo);
        $this->assertDatabaseHas('transacoes', ['id' => $n->lancamento_id, 'valor' => 120]);

        // Não dá para lançar a mesma notificação de novo.
        $this->actingAs($this->user)->postJson('/financas/app/lancar', $n->rascunho + ['notificacao_id' => $n->id])
            ->assertUnprocessable()->assertJsonValidationErrors('notificacao_id');
    }

    public function test_ignorar_so_a_propria_notificacao(): void
    {
        $this->fakeGemini(['tipo' => 'transacao', 'transacao_destino' => 'casa', 'transacao_tipo' => 'despesa', 'valor' => 10, 'descricao' => 'x']);
        $this->enviar($this->token(), [['pacote' => 'p', 'texto' => 'Pix de R$ 10,00 enviado']]);
        $n = FinancasNotificacao::sole();

        $outro = User::factory()->create();
        $this->actingAs($outro)->postJson("/financas/app/notificacoes/{$n->id}/ignorar")->assertNotFound();
        $this->actingAs($this->user)->postJson("/financas/app/notificacoes/{$n->id}/ignorar")->assertOk();
        $this->assertSame('ignorada', $n->fresh()->status);
        $this->actingAs($this->user)->getJson('/financas/app/resumo')->assertJsonCount(0, 'notificacoes');
    }
}
