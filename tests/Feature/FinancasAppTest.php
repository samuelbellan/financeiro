<?php

namespace Tests\Feature;

use App\Models\Cartao;
use App\Models\CartaoCompra;
use App\Models\Transacao;
use App\Models\User;
use App\Services\GeminiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class FinancasAppTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Cartao $cartao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->cartao = Cartao::create([
            'user_id' => $this->user->id,
            'nome' => 'VISA SX',
            'bandeira' => 'Visa',
            'cor' => '#1d4ed8',
            'limite' => 5000,
            'dia_fechamento' => 5,
            'dia_vencimento' => 12,
            'ativo' => true,
        ]);
    }

    private function fakeGemini(array $resposta): void
    {
        $mock = Mockery::mock(GeminiService::class);
        $mock->shouldReceive('parseMessage')->andReturn($resposta);
        $this->app->instance(GeminiService::class, $mock);
    }

    public function test_pagina_do_app_abre_com_manifest(): void
    {
        $this->actingAs($this->user)->get('/financas/app')
            ->assertOk()
            ->assertSee('financas.webmanifest', false)
            ->assertSee('/financas-sw.js', false);
    }

    public function test_app_exige_login(): void
    {
        $this->get('/financas/app')->assertRedirect('/login');
        $this->getJson('/financas/app/resumo')->assertUnauthorized();
    }

    public function test_resumo_traz_numeros_categorias_cartoes_e_insights(): void
    {
        Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Salário', 'valor' => 5000, 'tipo' => 'receita', 'categoria' => 'Salário', 'data' => now()->startOfMonth()->toDateString()]);
        Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Mercado', 'valor' => 800, 'tipo' => 'despesa', 'categoria' => 'Alimentação', 'data' => now()->toDateString()]);
        Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Mercado', 'valor' => 300, 'tipo' => 'despesa', 'categoria' => 'Alimentação', 'data' => now()->subMonthNoOverflow()->startOfMonth()->toDateString()]);

        $res = $this->actingAs($this->user)->getJson('/financas/app/resumo')->assertOk();

        $res->assertJsonPath('numeros.saldo_conta', 3900)
            ->assertJsonPath('cartoes.0.nome', 'VISA SX')
            ->assertJsonPath('opcoes.cartoes.0.id', $this->cartao->id);

        $alimentacao = collect($res->json('categorias'))->firstWhere('categoria', 'Alimentação');
        $this->assertEquals(800, $alimentacao['valor']);
        $this->assertEquals(100, $alimentacao['media']); // 300 / 3 meses

        $textos = collect($res->json('insights'))->pluck('texto')->implode(' | ');
        $this->assertStringContainsString('Alimentação', $textos);
    }

    public function test_interpretar_compra_parcelada_no_cartao_devolve_rascunho_sem_gravar(): void
    {
        $this->fakeGemini([
            'tipo' => 'transacao', 'transacao_destino' => 'cartao', 'cartao_id' => $this->cartao->id,
            'cartao_tipo_compra' => 'parcelada', 'numero_parcelas' => 3, 'transacao_tipo' => 'despesa',
            'valor' => 600, 'descricao' => 'tênis', 'categoria' => 'Vestuário', 'data' => '2026-11-28',
        ]);

        $this->actingAs($this->user)->postJson('/financas/app/interpretar', ['texto' => 'comprei um tênis de 600 em 3x no visa'])
            ->assertOk()
            ->assertJsonPath('tipo', 'transacao')
            ->assertJsonPath('rascunho.destino', 'cartao')
            ->assertJsonPath('rascunho.cartao_id', $this->cartao->id)
            ->assertJsonPath('rascunho.tipo_compra', 'parcelada')
            ->assertJsonPath('rascunho.numero_parcelas', 3)
            ->assertJsonPath('rascunho.descricao', 'Tênis')
            ->assertJsonPath('rascunho.data', '2026-11-28');

        $this->assertSame(0, CartaoCompra::count());
    }

    public function test_interpretar_usa_regex_quando_gemini_falha(): void
    {
        $this->fakeGemini(['tipo' => 'invalido', 'erro' => 'sem IA']);

        $this->actingAs($this->user)->postJson('/financas/app/interpretar', ['texto' => 'despesa 45.90 mercado'])
            ->assertOk()
            ->assertJsonPath('tipo', 'transacao')
            ->assertJsonPath('rascunho.destino', 'conta')
            ->assertJsonPath('rascunho.valor', 45.9);
    }

    public function test_interpretar_pergunta_de_saldo_responde_texto(): void
    {
        $this->fakeGemini(['tipo' => 'comando', 'comando' => 'saldo', 'saldo_destino' => 'casa']);
        Transacao::create(['user_id' => $this->user->id, 'descricao' => 'Pix', 'valor' => 150, 'tipo' => 'receita', 'data' => now()->toDateString()]);

        $this->actingAs($this->user)->postJson('/financas/app/interpretar', ['texto' => 'qual meu saldo'])
            ->assertOk()
            ->assertJsonPath('tipo', 'comando')
            ->assertJson(fn ($json) => $json->where('resposta', fn ($r) => str_contains($r, 'R$ 150,00'))->etc());
    }

    public function test_lancar_despesa_na_conta(): void
    {
        $this->actingAs($this->user)->postJson('/financas/app/lancar', [
            'destino' => 'conta', 'tipo' => 'despesa', 'valor' => 23.5, 'descricao' => 'Uber',
            'categoria' => 'Transporte', 'data' => '2026-11-29',
        ])->assertCreated()->assertJsonPath('tipo', 'conta');

        $this->assertDatabaseHas('transacoes', ['user_id' => $this->user->id, 'descricao' => 'Uber', 'tipo' => 'despesa', 'categoria' => 'Transporte']);
    }

    public function test_lancar_compra_parcelada_gera_parcelas_com_centavo_na_primeira(): void
    {
        $this->actingAs($this->user)->postJson('/financas/app/lancar', [
            'destino' => 'cartao', 'cartao_id' => $this->cartao->id, 'tipo' => 'despesa', 'tipo_compra' => 'parcelada',
            'numero_parcelas' => 3, 'valor' => 100, 'descricao' => 'Fone', 'data' => '2026-11-29',
        ])->assertCreated()->assertJsonPath('tipo', 'cartao');

        $compra = CartaoCompra::firstOrFail();
        $this->assertSame('parcelada', $compra->tipo);
        $this->assertEquals([33.34, 33.33, 33.33], $compra->parcelas()->orderBy('numero_parcela')->pluck('valor_parcela')->map(fn ($v) => (float) $v)->all());
    }

    public function test_nao_lanca_em_cartao_de_outro_usuario(): void
    {
        $outro = User::factory()->create();
        $cartaoAlheio = Cartao::create(['user_id' => $outro->id, 'nome' => 'Alheio', 'limite' => 100, 'dia_fechamento' => 1, 'dia_vencimento' => 10, 'ativo' => true]);

        $this->actingAs($this->user)->postJson('/financas/app/lancar', [
            'destino' => 'cartao', 'cartao_id' => $cartaoAlheio->id, 'tipo' => 'despesa', 'valor' => 10, 'descricao' => 'x', 'data' => '2026-11-29',
        ])->assertUnprocessable()->assertJsonValidationErrors('cartao_id');

        $this->assertSame(0, CartaoCompra::count());
    }

    public function test_receita_no_cartao_e_recusada(): void
    {
        $this->actingAs($this->user)->postJson('/financas/app/lancar', [
            'destino' => 'cartao', 'cartao_id' => $this->cartao->id, 'tipo' => 'receita', 'valor' => 10, 'descricao' => 'x', 'data' => '2026-11-29',
        ])->assertUnprocessable();
    }
}
