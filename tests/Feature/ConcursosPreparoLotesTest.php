<?php

namespace Tests\Feature;

use App\Models\Concursos\Disciplina;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialSecao;
use App\Models\Concursos\MaterialTentativa;
use App\Models\User;
use App\Services\Concursos\ComentarioGemini;
use App\Services\Concursos\PreparoLotes;
use App\Services\GeminiCota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

class ConcursosPreparoLotesTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private User $user;

    private Material $material;

    private MaterialSecao $secao;

    private MaterialCapitulo $capitulo;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create(['is_owner' => true]);
        $disciplina = Disciplina::create(['nome' => 'Direito Inventado']);
        $this->material = Material::create(['user_id' => $this->user->id, 'disciplina_id' => $disciplina->id, 'slug' => 'inv', 'titulo' => 'Inventado']);
        $this->capitulo = MaterialCapitulo::create(['material_id' => $this->material->id, 'chave' => 'c01', 'titulo' => 'Cap', 'ordem' => 1]);
        $this->secao = MaterialSecao::create(['material_id' => $this->material->id, 'chave' => 's01', 'titulo' => 'Seção', 'ordem' => 1]);

        $this->dir = storage_path('framework/testing/preparo-' . uniqid());
        config([
            'concursos.preparo_dir' => $this->dir,
            'services.gemini.key' => 'chave-um',
            'services.gemini.keys' => 'chave-dois',
            'services.openrouter.key' => null,
        ]);
        Cache::flush();
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->dir));
    }

    private function questao(array $attrs = []): MaterialQuestao
    {
        static $n = 0;
        $n++;

        return MaterialQuestao::create(array_merge([
            'material_id' => $this->material->id, 'secao_id' => $this->secao->id, 'capitulo_id' => $this->capitulo->id,
            'chave' => "q{$n}", 'id_externo' => (string) (900000 + $n), 'tipo' => 'ME', 'ordem' => $n,
            'enunciado' => "Enunciado inventado {$n}.",
            'alternativas' => [['letra' => 'A', 'texto' => 'O prazo é sempre de dez dias'], ['letra' => 'B', 'texto' => 'O prazo é de cinco dias']],
            'gabarito' => 'B',
            'comentario' => 'No TEC você marcou A; gabarito B',
        ], $attrs));
    }

    public function test_rodizio_pula_chave_esgotada_no_dia_e_passa_para_a_outra(): void
    {
        Http::fakeSequence('generativelanguage.googleapis.com/*')
            ->push(['error' => ['code' => 429, 'details' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]]], 429)
            ->push(['candidates' => [['content' => ['parts' => [['text' => '**Gabarito: B.** São cinco dias.']]]]]]);

        $html = app(ComentarioGemini::class)->usarModelos(['gemini-x'])->gerar($this->questao());

        $this->assertStringContainsString('São cinco dias', $html);
        $this->assertSame('API do Gemini · gemini-x · chave 2', MaterialQuestao::latest('id')->first()->comentario_origem);
        $this->assertTrue(GeminiCota::esgotado('gemini-x', 'chave-um'));
        $this->assertFalse(GeminiCota::esgotado('gemini-x', 'chave-dois'));
        Http::assertSent(fn ($r) => $r->hasHeader('x-goog-api-key', 'chave-dois') && !str_contains($r->url(), 'key='));
        $this->assertSame([['gemini-x', 'chave-dois']], GeminiCota::tentativas(['gemini-x']));
    }

    public function test_openrouter_e_a_reserva_quando_o_gemini_falha(): void
    {
        config(['services.openrouter.key' => 'or-chave', 'services.openrouter.models' => 'google/gemma-teste:free']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'PerDay']], 429),
            'openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => '**Gabarito: B.** Cinco dias.']]]]),
        ]);

        $html = app(ComentarioGemini::class)->usarModelos(['gemini-x'])->gerar($this->questao());

        $this->assertStringContainsString('Gemma Teste, via OpenRouter', $html);
        $this->assertStringContainsString('Cinco dias', $html);
        $this->assertSame('OpenRouter · google/gemma-teste:free', MaterialQuestao::latest('id')->first()->comentario_origem);

        // No lote noturno a reserva fica de fora.
        $this->assertNull(app(ComentarioGemini::class)->usarModelos(['gemini-y'], reserva: false)->gerar($this->questao()));
    }

    public function test_exporta_lote_com_prioridade_e_importa_resposta(): void
    {
        $solta = $this->questao();
        $respondida = $this->questao();
        MaterialTentativa::create(['questao_id' => $respondida->id, 'user_id' => $this->user->id, 'resposta' => 'A', 'acertou' => false]);
        $pronta = $this->questao(['comentario_html' => '<p>já tem</p>', 'trechos_errados' => ['A' => ['trechos' => [], 'motivo' => 'x', 'corrigida' => 'y']]]);

        $r = app(PreparoLotes::class)->exportar($this->user, 1, 10);

        $this->assertSame(['lotes' => 1, 'questoes' => 2], $r);
        $lote = json_decode(File::get($this->dir . '/lotes/lote-0001.json'), true);
        $this->assertSame([$respondida->id, $solta->id], array_column($lote['questoes'], 'id'));
        $this->assertSame(['comentario', 'trechos'], $lote['questoes'][0]['fazer']);
        $this->assertSame(['A'], $lote['questoes'][0]['erradas']);
        $this->assertNotContains($pronta->id, array_column($lote['questoes'], 'id'));

        // Sem lote novo enquanto o aberto não volta.
        $this->assertSame(0, app(PreparoLotes::class)->exportar($this->user, 1, 10)['lotes']);

        File::put($this->dir . '/respostas/lote-0001.json', "```json\n" . json_encode(['lote' => 1, 'questoes' => [
            ['id' => $respondida->id, 'comentario' => '**Gabarito: B.** Cinco dias.', 'itens' => [['letra' => 'A', 'trechos' => ['sempre de dez dias', 'inexistente'], 'motivo' => 'São cinco.', 'corrigida' => 'O prazo é de cinco dias']]],
            ['id' => 999999, 'comentario' => 'x'],
        ]]) . "\n```");

        $imp = app(PreparoLotes::class)->importar($this->user);

        $this->assertSame(1, $imp['comentarios']);
        $this->assertSame(1, $imp['trechos']);
        $this->assertSame(1, $imp['ignoradas']);
        $respondida->refresh();
        $this->assertStringContainsString('Cinco dias', $respondida->comentario_html);
        $this->assertSame(['sempre de dez dias'], $respondida->trechos_errados['A']['trechos']);
        $this->assertSame('Antigravity · lote 1', $respondida->comentario_origem);
        $this->assertFileExists($this->dir . '/importadas/lote-0001.json');
        $this->assertSame(['lotes' => 0, 'respostas' => 0], PreparoLotes::situacaoArquivos());
    }

    public function test_substituir_comentarios_de_um_caderno(): void
    {
        $cad = [['id' => '777', 'nome' => 'Caderno Inventado', 'data' => null]];
        $comGemini = $this->questao(['cadernos_tec' => $cad, 'comentario_html' => '<p>comentário <b>fraco</b></p>', 'comentario_fonte' => 'gemini', 'trechos_errados' => ['A' => ['trechos' => [], 'motivo' => 'x', 'corrigida' => 'y']]]);
        $doAluno = $this->questao(['cadernos_tec' => $cad, 'comentario_html' => '<p>meu</p>', 'comentario_fonte' => 'aluno']);
        $outroCaderno = $this->questao(['cadernos_tec' => [['id' => '888', 'nome' => 'Outro']], 'comentario_html' => '<p>fica</p>', 'comentario_fonte' => 'gemini']);

        $r = app(PreparoLotes::class)->exportarCaderno($this->user, '777', 25);

        $this->assertSame(['lotes' => 1, 'questoes' => 1, 'caderno' => 'Caderno Inventado'], $r);
        $lote = json_decode(File::get($this->dir . '/lotes/lote-0001.json'), true);
        $this->assertTrue($lote['substituir']);
        $this->assertSame([$comGemini->id], array_column($lote['questoes'], 'id'));
        $this->assertSame(['comentario'], $lote['questoes'][0]['fazer']);
        $this->assertStringContainsString('comentário fraco', $lote['questoes'][0]['comentario_atual']);
        $this->assertArrayHasKey('roteiro_comentario', $lote['questoes'][0]);

        // A resposta tenta trocar também a do aluno e a de outro caderno: só a do lote de substituição muda.
        File::put($this->dir . '/respostas/lote-0001.json', json_encode(['lote' => 1, 'questoes' => [
            ['id' => $comGemini->id, 'comentario' => '**Gabarito: B.** Novo e melhor.'],
            ['id' => $doAluno->id, 'comentario' => 'não pode'],
        ]]));
        $imp = app(PreparoLotes::class)->importar($this->user);

        $this->assertSame(1, $imp['comentarios']);
        $this->assertStringContainsString('Novo e melhor', $comGemini->refresh()->comentario_html);
        $this->assertSame('Antigravity · lote 1 (refeito)', $comGemini->comentario_origem);
        $this->assertSame('<p>meu</p>', $doAluno->refresh()->comentario_html);
        $this->assertSame('<p>fica</p>', $outroCaderno->refresh()->comentario_html);

        // Caderno que não existe: erro.
        $this->artisan('concursos:preparo-lotes', ['--caderno' => '999', '--substituir' => true])->assertFailed();
    }

    public function test_lote_pela_api_para_quando_a_cota_dos_lite_acaba(): void
    {
        $this->questao();
        $this->questao();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'PerDay']], 429)]);

        $r = app(PreparoLotes::class)->processarApi($this->user, 0, null, 0);

        $this->assertSame(0, $r['comentarios'] + $r['trechos']);
        $this->assertSame('acabou a cota dos modelos Lite em todas as chaves', $r['motivo']);
        $this->assertFalse(GeminiCota::temCota(PreparoLotes::MODELOS_LOTE));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'gemini-3.5-flash:'));
    }

    public function test_pagina_e_botoes(): void
    {
        $this->questao();

        $this->actingAs($this->user)->get(route('concursos.material.preparo'))
            ->assertOk()->assertSee('Preparar lotes para o Antigravity')->assertSee('chave 2');

        $this->actingAs($this->user)->post(route('concursos.material.preparo.exportar'), ['lotes' => 2])
            ->assertRedirect()->assertSessionHas('status');
        $this->assertFileExists($this->dir . '/lotes/lote-0001.json');
    }
}
