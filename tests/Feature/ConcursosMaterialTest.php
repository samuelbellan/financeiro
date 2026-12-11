<?php

namespace Tests\Feature;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialPonto;
use App\Models\User;
use App\Services\Concursos\Leis\AcervoLeis;
use App\Services\Concursos\MaterialImportador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

/** Leis e material inventados: o repositório é público. */
class ConcursosMaterialTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private const LEI = <<<'MD'
---
titulo: "Lei Inventada nº 1"
ementa: "Dispõe sobre coisas inventadas."
fonte: "https://exemplo.test/lei-1"
---
# Lei Inventada nº 1

### TÍTULO I — DISPOSIÇÕES

**Art. 1º** Tudo aqui é inventado.

**Art. 2º** O prazo é de cinco dias.

**Parágrafo único.** Salvo <script>alert(1)</script> disposição em contrário.

**Art. 2-A.** Artigo incluído depois.

# ATO DAS DISPOSIÇÕES CONSTITUCIONAIS TRANSITÓRIAS

**Art. 1º** Regra transitória inventada.
MD;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create();

        $dir = storage_path('framework/testing/leis-' . uniqid());
        config([
            'concursos.leis.dir' => $dir,
            'concursos.leis.raw' => 'https://leis.test/',
            'concursos.leis.catalogo' => [
                'li' => ['sigla' => 'LI', 'nome' => 'Lei Inventada', 'path' => 'li.md'],
                'adct' => ['sigla' => 'ADCT', 'nome' => 'Transitórias', 'path' => 'li.md', 'de' => 'li', 'prefixo' => 'adct-'],
            ],
        ]);
        Http::fake(['leis.test/*' => Http::response(self::LEI)]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));
    }

    private function importar(?int $userId = null): Material
    {
        return app(MaterialImportador::class)->importar([
            'slug' => 'inventado',
            'titulo' => 'Direito Inventado',
            'secoes' => [[
                'chave' => 'c01',
                'titulo' => 'C01 · Prazos',
                'intro' => 'Padrão: **trocar dias**.',
                'pontos' => [
                    ['chave' => 'q1', 'titulo' => 'Prazo de cinco dias', 'armadilha' => 'A banca diz dez.', 'regra' => 'São cinco dias, [[li 2]].', 'base_legal' => '[[li 2, p.ú.]] e [[adct 1]]', 'questoes' => [111111]],
                    ['chave' => 'q2', 'titulo' => 'Artigo letrado', 'regra' => 'Ver [[li 2-a]] e [[xx 9]].'],
                ],
            ]],
        ], $userId ?? $this->user->id)['material'];
    }

    public function test_analisa_artigos_com_ancoras_e_adct(): void
    {
        $r = AcervoLeis::analisar(self::LEI);
        $ancoras = array_values(array_filter(array_column($r['blocos'], 'ancora')));

        $this->assertSame('Dispõe sobre coisas inventadas.', $r['meta']['ementa']);
        $this->assertSame(['art-1', 'art-2', 'art-2-a', 'adct-art-1'], $ancoras);
        $art2 = collect($r['blocos'])->firstWhere('ancora', 'art-2');
        $this->assertStringContainsString('Parágrafo único', $art2['md']);
    }

    public function test_reimportar_atualiza_texto_sem_perder_o_progresso(): void
    {
        $material = $this->importar();
        $ponto = MaterialPonto::where('chave', 'q1')->first();
        $ponto->update(['status' => 'dominado', 'vezes_errado' => 4]);

        $r = app(MaterialImportador::class)->importar([
            'slug' => 'inventado', 'titulo' => 'Direito Inventado 2',
            'secoes' => [['chave' => 'c01', 'titulo' => 'C01', 'pontos' => [['chave' => 'q1', 'titulo' => 'Novo título', 'regra' => 'Nova regra.']]]],
        ], $this->user->id);

        $ponto->refresh();
        $this->assertSame([0, 1], [$r['novos'], $r['atualizados']]);
        $this->assertSame(['Novo título', 'dominado', 4], [$ponto->titulo, $ponto->status, $ponto->vezes_errado]);
        $this->assertSame(1, Material::count());
        $this->assertSame($material->id, $ponto->secao->material_id);
    }

    public function test_material_mostra_citacoes_como_links_para_a_lei(): void
    {
        $material = $this->importar();

        $this->actingAs($this->user)->get($this->capitulo($material))
            ->assertOk()
            ->assertSee('Prazo de cinco dias')
            ->assertSee('href="' . route('concursos.leis.show', 'li') . '#art-2"', false)
            ->assertSee('LI, art. 2, p.ú.')
            ->assertSee('href="' . route('concursos.leis.show', 'adct') . '#adct-art-1"', false)
            ->assertSee('#art-2-a"', false)
            ->assertSee('xx 9') // sigla fora do catálogo fica como texto
            ->assertSee('Questões do TEC: 111111');
    }

    /** Abre o livro (que converte as seções em capítulos) e devolve a URL do primeiro capítulo. */
    private function capitulo(Material $material): string
    {
        $this->actingAs($this->user)->get(route('concursos.material.show', $material))->assertOk();

        return route('concursos.material.capitulo', [$material, $material->capitulos()->firstOrFail()]);
    }

    public function test_material_e_so_do_proprio_aluno(): void
    {
        $outro = User::factory()->create();
        $material = $this->importar($outro->id);
        $ponto = MaterialPonto::first();

        $this->actingAs($this->user)->get(route('concursos.material.show', $material))->assertNotFound();
        $this->actingAs($this->user)->postJson(route('concursos.material.pontos.errei', $ponto))->assertNotFound();
        $this->actingAs($this->user)->get(route('concursos.material.index'))->assertDontSee('Direito Inventado');
    }

    public function test_errei_de_novo_e_status(): void
    {
        $this->importar();
        $ponto = MaterialPonto::where('chave', 'q1')->first();
        $ponto->update(['status' => 'dominado']);

        $this->actingAs($this->user)->postJson(route('concursos.material.pontos.errei', $ponto))
            ->assertOk()->assertJson(['status' => 'errando', 'vezes_errado' => 2]);

        $this->actingAs($this->user)->postJson(route('concursos.material.pontos.status', $ponto), ['status' => 'revisando'])
            ->assertOk()->assertJson(['status' => 'revisando']);
        $this->actingAs($this->user)->postJson(route('concursos.material.pontos.status', $ponto), ['status' => 'xyz'])
            ->assertUnprocessable();
    }

    public function test_lei_tem_ancoras_escapa_html_e_aponta_o_resumo(): void
    {
        $this->importar();

        $this->actingAs($this->user)->get(route('concursos.leis.show', 'li'))
            ->assertOk()
            ->assertSee('id="art-2"', false)
            ->assertSee('id="art-2-a"', false)
            ->assertDontSee('id="adct-art-1"', false) // o ADCT tem página própria
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('No resumo:', false)
            ->assertSee('Prazo de cinco dias');

        $this->actingAs($this->user)->get(route('concursos.leis.show', 'adct'))
            ->assertOk()->assertSee('id="adct-art-1"', false)->assertDontSee('id="art-2"', false);

        Http::assertSentCount(1); // CF e ADCT dividem o mesmo arquivo baixado
    }

    public function test_artigo_em_json(): void
    {
        $this->actingAs($this->user)->getJson(route('concursos.leis.artigo', ['li', '2-a']))
            ->assertOk()->assertJson(['lei' => 'LI', 'rotulo' => 'Art. 2-A']);
        $this->actingAs($this->user)->getJson(route('concursos.leis.artigo', ['li', '99']))->assertNotFound();
        $this->actingAs($this->user)->get('/concursos/legislacao/nao')->assertNotFound();
    }

    public function test_override_local_substitui_arquivo_incompleto_do_acervo(): void
    {
        $acervoLocal = storage_path('framework/testing/acervo-' . uniqid());
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($acervoLocal));
        File::ensureDirectoryExists($acervoLocal . '/federal/leis-ordinarias/2021');
        File::put($acervoLocal . '/federal/leis-ordinarias/2021/lei-14133-2021-04-01.md', "---\ntitulo: \"Lei 14.133\"\n---\n\"**Art. 37** apenas vetos.\"\n");
        config(['concursos.leis.local' => $acervoLocal]);

        $overrides = config('concursos.leis.dir') . '/overrides';
        File::ensureDirectoryExists($overrides);
        File::put($overrides . '/lei14133.md', "---\ntitulo: \"Lei nº 14.133 de 01/04/2021\"\ndata: 2021-04-01\n---\n**Art. 1º** Texto completo da lei.\n");

        $this->actingAs($this->user)->get(route('concursos.leis.show', 'lei14133'))
            ->assertOk()
            ->assertSee('id="art-1"', false)
            ->assertSee('Texto completo da lei.');

        $this->actingAs($this->user)->getJson(route('concursos.leis.artigo', ['lei14133', '1']))
            ->assertOk()
            ->assertJson(['rotulo' => 'Art. 1']);
    }

    public function test_sem_plano_ve_so_resumos_e_leis(): void
    {
        $this->user->forceFill(['concursos_plano' => false])->save();

        $this->actingAs($this->user)->get('/concursos')->assertRedirect(route('concursos.material.index'));
        foreach (['/concursos/meta', '/concursos/questoes', '/concursos/painel', '/concursos/simulados', '/concursos/perfil'] as $url) {
            $this->actingAs($this->user)->get($url)->assertRedirect(route('concursos.material.index'));
        }
        $this->actingAs($this->user)->get(route('concursos.material.index'))
            ->assertOk()
            ->assertSee('>Resumos<', false)
            ->assertSee('>Leis<', false)
            ->assertDontSee('Meta do dia')
            ->assertDontSee('>Simulados<', false);
    }

    public function test_com_plano_ve_o_planejamento_no_menu(): void
    {
        $this->assertTrue($this->user->fresh()->temPlanoConcursos()); // padrão para alunos novos

        $this->actingAs($this->user)->get(route('concursos.material.index'))
            ->assertOk()->assertSee('Meta do dia')->assertSee('>Simulados<', false)->assertSee('>Resumos<', false);
    }

    /** Monta uma "cópia local" mínima do repositório numa pasta temporária. */
    private function copiaLocal(): string
    {
        $raiz = storage_path('framework/testing/acervo-' . uniqid());
        File::put(tap($raiz . '/li.md', fn ($f) => File::ensureDirectoryExists(dirname($f))), self::LEI);
        $lei = $raiz . '/federal/leis-ordinarias/1999/lei-9999-1999-01-02.md';
        File::ensureDirectoryExists(dirname($lei));
        File::put($lei, "---\ntitulo: \"Lei nº 9.999\"\n---\n# Lei 9.999\n\n**Art. 1º** Regra inventada da lei 9.999.\n");
        $sv = $raiz . '/jurisprudencia/stf/sumulas-vinculantes/sumula-vinculante-7.md';
        File::ensureDirectoryExists(dirname($sv));
        File::put($sv, "---\ntitulo: \"Súmula vinculante nº 7 do STF\"\n---\n\n# Súmula vinculante nº 7 do STF\n\n## Questão\n\nEnunciado inventado da súmula sete.\n\n## Tese\n\nnão informado\n\n## Registro original do CNJ\n\n```json\n{\"bruto\": true}\n```\n");
        File::put($raiz . '/jurisprudencia/nota.md', "# Nota\n\nTexto solto do acervo.\n");
        config(['concursos.leis.local' => $raiz]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($raiz));

        return $raiz;
    }

    public function test_com_copia_local_le_do_disco_e_aceita_qualquer_lei_federal(): void
    {
        $this->copiaLocal();

        $this->actingAs($this->user)->get(route('concursos.leis.show', 'li'))->assertOk()->assertSee('id="art-2"', false);
        $this->actingAs($this->user)->get(route('concursos.leis.show', 'lei9999'))->assertOk()->assertSee('Regra inventada da lei 9.999');
        $this->actingAs($this->user)->getJson(route('concursos.leis.artigo', ['lei9999', '1']))->assertOk()->assertJson(['titulo' => 'Lei 9.999/1999, Art. 1']);
        $this->actingAs($this->user)->get(route('concursos.leis.show', 'lei1234'))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_sumula_vinculante_em_pagina_e_json_sem_o_registro_bruto(): void
    {
        $this->copiaLocal();

        $this->actingAs($this->user)->get(route('concursos.juris.show', ['sv', 7]))
            ->assertOk()->assertSee('Enunciado inventado da súmula sete')->assertDontSee('bruto')->assertDontSee('não informado');
        $this->actingAs($this->user)->getJson(route('concursos.juris.show', ['sv', 7]))
            ->assertOk()->assertJson(['titulo' => 'SV 7']);
        $this->actingAs($this->user)->getJson(route('concursos.juris.show', ['sv', 99]))->assertNotFound();
        $this->actingAs($this->user)->get('/concursos/jurisprudencia/xyz/1')->assertNotFound();
    }

    public function test_citacoes_de_jurisprudencia_e_lei_dinamica_no_material(): void
    {
        $this->copiaLocal();
        $material = $this->importar();
        MaterialPonto::where('chave', 'q2')->first()->update(['base_legal' => '[[sv 7]] · [[sumstj 1234]] · [[lei9999 1]]']);

        $this->actingAs($this->user)->get($this->capitulo($material))
            ->assertOk()
            ->assertSee('>SV 7</a>', false)
            ->assertSee('>Súmula 1.234/STJ</a>', false)
            ->assertSee('>Lei 9.999/1999, art. 1</a>', false)
            ->assertSee('data-json="' . route('concursos.juris.show', ['sv', 7]) . '"', false);
    }

    public function test_navega_no_acervo_e_bloqueia_saida_da_pasta(): void
    {
        $this->copiaLocal();

        $this->actingAs($this->user)->get(route('concursos.leis.acervo'))->assertOk()->assertSee('jurisprudencia')->assertSee('federal');
        $this->actingAs($this->user)->get(route('concursos.leis.acervo', ['p' => 'jurisprudencia/nota.md']))->assertOk()->assertSee('Texto solto do acervo');
        $this->actingAs($this->user)->get(route('concursos.leis.acervo', ['p' => 'federal/leis-ordinarias/1999/lei-9999-1999-01-02.md']))
            ->assertRedirect(route('concursos.leis.show', 'lei9999'));
        $this->actingAs($this->user)->get(route('concursos.leis.acervo', ['p' => '../']))->assertNotFound();
        $this->actingAs($this->user)->get(route('concursos.leis.acervo', ['p' => 'C:/Windows']))->assertNotFound();

        $this->actingAs($this->user)->get(route('concursos.leis.buscar', ['tipo' => 'sv', 'numero' => '7']))->assertRedirect(route('concursos.juris.show', ['sv', 7]));
        $this->actingAs($this->user)->get(route('concursos.leis.buscar', ['tipo' => 'lei', 'numero' => '9999']))->assertRedirect(route('concursos.leis.show', 'lei9999'));
    }

    public function test_sem_copia_local_o_acervo_nao_existe(): void
    {
        $this->actingAs($this->user)->get(route('concursos.leis.acervo'))->assertNotFound();
        $this->actingAs($this->user)->get(route('concursos.leis.show', 'lei9999'))->assertNotFound();
    }

    private function importarQuestoes(): void
    {
        $this->importar();
        $r = app(\App\Services\Concursos\MaterialQuestoesImportador::class)->importar([
            'material' => 'inventado',
            'secoes' => [['secao' => 'c01', 'questoes' => [
                ['chave' => 'q111111', 'id' => '111111', 'origem' => 'BANCA X', 'tipo' => 'ME', 'enunciado' => 'Qual o prazo inventado? I. um II. dois',
                    'alternativas' => [['letra' => 'A', 'texto' => 'dez dias'], ['letra' => 'B', 'texto' => 'cinco dias']], 'gabarito' => 'B', 'comentario' => 'Comentário inventado.'],
                ['chave' => 'q222222', 'id' => '222222', 'tipo' => 'CE', 'enunciado' => 'Item inventado.', 'alternativas' => [], 'gabarito' => 'E'],
                ['chave' => 'q333333', 'id' => '333333', 'tipo' => 'ME', 'enunciado' => 'Sem alternativas.', 'alternativas' => [], 'gabarito' => 'D', 'incompleta' => true],
            ]]],
        ], $this->user->id);
        $this->assertSame([2, 1, ['q222222']], [$r['novas'], $r['puladas'], $r['sem_ponto']]);
    }

    public function test_questoes_filtra_responde_move_de_caixa_e_conta_o_erro_no_ponto(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $ponto = MaterialPonto::where('chave', 'q1')->first();
        $this->assertSame($ponto->id, $q1->ponto_id); // ligada pelo nº do TEC na lista do ponto

        $this->actingAs($this->user)->get(route('concursos.material.show', $material))
            ->assertSee('Questões (2 para hoje)');
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $q1->fresh()->capitulo_id]))
            ->assertSee('Refazer as que ainda erro');

        $tela = $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'iniciar' => 1]))->assertOk();
        $tela->assertSee('Qual o prazo inventado?')->assertSee('Item inventado.')
            ->assertSee('"tec_n":"' . $q1->id_externo . '"', false)
            ->assertDontSee('Comentário inventado.'); // gabarito e comentário só depois de responder
        $this->assertStringContainsString('inventado?\\nI. um\\nII. dois', $tela->getContent()); // itens em linhas

        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A'])
            ->assertOk()->assertJson(['acertou' => false, 'gabarito' => 'B', 'comentario' => 'Comentário inventado.', 'caixa' => 'Caixa 1: volta amanhã.', 'pontos' => [['titulo' => 'Prazo de cinco dias']]]);
        $this->assertSame(2, $ponto->fresh()->vezes_errado);
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'Z'])->assertUnprocessable();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])->assertOk()->assertJson(['acertou' => true]);

        // Acertou na última: sai de "ainda erro", continua em "todas".
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'iniciar' => 1, 'situacao' => 'errando']))
            ->assertDontSee('Qual o prazo inventado?')->assertSee('Item inventado.');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'iniciar' => 1, 'situacao' => 'todas', 'ponto' => $ponto->id]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');
    }

    public function test_preparo_adianta_o_gemini_antes_da_resposta_sem_revelar_nada(): void
    {
        config(['services.gemini.key' => 'chave-teste']);
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q1->forceFill(['comentario' => '', 'comentario_html' => null])->save();
        $trechos = ['itens' => [['letra' => 'A', 'trechos' => ['DEZ  dias'], 'motivo' => 'São cinco dias.', 'corrigida' => 'Cinco dias.']]];
        Http::fake(fn ($req) => Http::response(['candidates' => [['content' => ['parts' => [['text' => isset($req->data()['generationConfig']['responseSchema'])
            ? json_encode($trechos) : 'O prazo é de **cinco** dias.']]]]]]));

        // A tela recebe o endereço do preparo enquanto falta algo.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'ids' => $q1->id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee(str_replace('/', '\/', route('concursos.material.questoes.preparar', $q1)), false);

        // Antes de responder: gera e salva, mas não devolve nada da questão.
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.preparar', $q1))->assertOk()
            ->assertExactJson(['situacao' => 'preparada']);
        Http::assertSentCount(2);
        $q1->refresh();
        $this->assertSame('Cinco dias.', $q1->trechos_errados['A']['corrigida']);
        $this->assertSame('gemini', $q1->comentario_fonte);

        // Depois da resposta, vem do banco, sem chamar o Gemini de novo; e o preparo já não faz nada.
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])->assertOk();
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertOk()->assertJsonPath('trechos.A.corrigida', 'Cinco dias.');
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.comentario', $q1))->assertOk()->assertJsonPath('fonte', 'gemini');
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.preparar', $q1))->assertExactJson(['situacao' => 'pronta']);
        Http::assertSentCount(2);
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'ids' => $q1->id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertDontSee(str_replace('/', '\/', route('concursos.material.questoes.preparar', $q1)), false);

        // Com as vagas ocupadas, não gera (a tela de depois da resposta gera, como antes).
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $travas = array_map(fn ($n) => tap(\Illuminate\Support\Facades\Cache::lock("concursos-ia:vaga:{$n}", 60))->get(), range(1, \App\Services\Concursos\PreparoQuestao::VAGAS));
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.preparar', $q2))->assertExactJson(['situacao' => 'ocupado']);
        array_walk($travas, fn ($t) => $t->release());
        Http::assertSentCount(2);

        $this->actingAs(User::factory()->create())->postJson(route('concursos.material.questoes.preparar', $q1))->assertNotFound();
    }

    public function test_trechos_errados_vem_do_gemini_uma_vez_e_so_depois_de_responder(): void
    {
        config(['services.gemini.key' => 'chave-teste']);
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $resposta = ['itens' => [
            ['letra' => 'A', 'trechos' => ['DEZ  dias', 'inexistente'], 'motivo' => 'São cinco dias.', 'corrigida' => 'O prazo é de cinco dias.'],
            ['letra' => 'B', 'trechos' => ['cinco'], 'motivo' => 'É o gabarito, não entra.'],
        ]];
        $gemini = fn ($json) => ['candidates' => [['content' => ['parts' => [['text' => json_encode($json)]]]]]];
        Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()->push($gemini($resposta))
            ->push($gemini(['itens' => [['letra' => 'E', 'trechos' => ['inventado'], 'motivo' => 'x']]]))]);

        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertForbidden();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A'])->assertOk();
        $esperado = ['trechos' => ['A' => ['trechos' => ['DEZ  dias'], 'motivo' => 'São cinco dias.', 'corrigida' => 'O prazo é de cinco dias.']]];
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertOk()->assertExactJson($esperado);
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertOk()->assertExactJson($esperado);
        Http::assertSentCount(1); // a segunda vem do banco
        $this->assertStringContainsString('"corrigida"', json_encode(Http::recorded()[0][0]->data()));

        // Certo/Errado com gabarito E: o grifo vai no enunciado.
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'C'])->assertOk();
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q2))->assertOk()
            ->assertJsonPath('trechos.enunciado.trechos', ['inventado']);

        $outro = User::factory()->create();
        $this->actingAs($outro)->getJson(route('concursos.material.questoes.trechos', $q1))->assertNotFound();
    }

    public function test_marcacao_antiga_sem_corrigida_e_refeita_e_fica_se_o_gemini_falhar(): void
    {
        config(['services.gemini.key' => 'chave-teste', 'services.gemini.keys' => '', 'services.openrouter.key' => null]);
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $antiga =['A' => ['trechos' => ['DEZ  dias'], 'motivo' => 'Velho.']];
        $q1->forceFill(['trechos_errados' => $antiga])->save();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])->assertOk();

        $novo = ['itens' => [['letra' => 'A', 'trechos' => ['DEZ  dias'], 'motivo' => 'São cinco dias.', 'corrigida' => 'Cinco dias.']]];
        $falha = Http::sequence();
        for ($k = 0; $k < 4; $k++) {
            $falha->push('erro', 500); // os quatro modelos falham na primeira vez
        }
        Http::fake(['generativelanguage.googleapis.com/*' => $falha->push(['candidates' => [['content' => ['parts' => [['text' => json_encode($novo)]]]]]])]);
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertOk()->assertExactJson(['trechos' => $antiga]);

        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.trechos', $q1))->assertOk()
            ->assertJsonPath('trechos.A.corrigida', 'Cinco dias.');
        $this->assertSame('Cinco dias.', $q1->fresh()->trechos_errados['A']['corrigida']);
    }

    public function test_painel_de_desempenho_filtros_por_assunto_e_data_e_historico(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $q1->update(['assunto' => 'Prazos Inventados']);
        $q2->update(['assunto' => 'Itens Inventados']);
        $responder = fn ($q, $r, $c = 'sei') => $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => $r, 'certeza' => $c])->assertOk();
        $responder($q1, 'A');
        $responder($q1, 'A');
        $responder($q1, 'B', 'chute');
        \App\Models\Concursos\MaterialTentativa::query()->update(['created_at' => now()->subDays(10)]);
        $responder($q2, 'E');

        $tela = $this->actingAs($this->user)->get(route('concursos.material.refazer', $material))->assertOk();
        $tela->assertSee('Pontos de atenção')->assertSee('Prazos Inventados')
            ->assertSee('1 errada 2+ vezes no app')->assertSee('1 acerto no chute')
            ->assertSee('Já refeitas no app')->assertSee('3×')->assertSee('1/3');

        // Assunto do TEC.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'assunto' => 'Itens Inventados', 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Item inventado.')->assertDontSee('Qual o prazo inventado?');
        // Refeita no app num período: q1 foi há 10 dias, q2 hoje.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'de' => today()->toDateString(), 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Item inventado.')->assertDontSee('Qual o prazo inventado?');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'ate' => today()->subDays(5)->toDateString(), 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');
        // Situações novas.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'situacao' => 'reincidentes', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'situacao' => 'chute', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');

        $this->actingAs($this->user)->get(route('concursos.revisoes'))->assertOk()
            ->assertSee('Desempenho por matéria')->assertDontSee('Pontos de atenção');
    }

    public function test_causa_do_erro_favorita_selos_e_tempo_viram_estatistica(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first(); // gabarito B
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first(); // CE, gabarito E
        $u = $this->actingAs($this->user);

        // Errou com selos (letra inválida e selo desconhecido somem) e tempo.
        $r = $u->postJson(route('concursos.material.questoes.responder', $q1), [
            'resposta' => 'A', 'certeza' => 'acho', 'tempo' => 42, 'selos' => json_encode(['A' => 'acho', 'B' => 'errada', 'C' => 'acho', 'A ' => 'x']),
        ])->assertOk()->assertJson(['acertou' => false, 'motivo' => null]);
        $t = \App\Models\Concursos\MaterialTentativa::sole();
        $this->assertSame([42, ['A' => 'acho', 'B' => 'errada']], [$t->tempo_seg, $t->selos]);
        $this->assertSame(route('concursos.material.tentativas.motivo', $t), $r->json('motivo_url'));

        // Causa do erro: marca, troca, inválida recusa; acerto não tem causa.
        $u->postJson($r->json('motivo_url'), ['motivo' => 'confusao'])->assertOk()->assertJson(['motivo' => 'confusao']);
        $u->postJson($r->json('motivo_url'), ['motivo' => 'inventado'])->assertStatus(422);
        $this->assertSame('confusao', $t->fresh()->motivo_erro);
        $ok = $u->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'E', 'certeza' => 'sei', 'tempo' => 10])->json();
        $this->assertNull($ok['motivo_url']);
        $acerto = \App\Models\Concursos\MaterialTentativa::where('questao_id', $q2->id)->sole();
        $u->postJson(route('concursos.material.tentativas.motivo', $acerto), ['motivo' => 'atencao'])->assertNotFound();
        // De outro aluno, não.
        $outro = User::factory()->create();
        $this->actingAs($outro)->postJson(route('concursos.material.tentativas.motivo', $t), ['motivo' => 'atencao'])->assertNotFound();
        $this->actingAs($outro)->postJson(route('concursos.material.questoes.favorita', $q1))->assertNotFound();

        // Favorita: liga, aparece no filtro e no livro (capítulo e topo); desliga.
        $u = $this->actingAs($this->user);
        $u->postJson(route('concursos.material.questoes.favorita', $q1), ['favorita' => 1])->assertJson(['favorita' => true]);
        $u->get(route('concursos.material.refazer', [$material, 'situacao' => 'favoritas', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.')->assertSee('"favorita":true', false);
        $u->get(route('concursos.material.show', $material))->assertSee('★ Favoritas (1)');
        $u->get(route('concursos.material.capitulo', [$material, $q1->fresh()->capitulo_id]))
            ->assertSee(route('concursos.material.refazer', [$material, 'ids' => (string) $q1->id, 'situacao' => 'todas', 'iniciar' => 1]));

        // Estatísticas no painel da matéria.
        $u->get(route('concursos.material.refazer', $material))->assertOk()
            ->assertSee('Como estou resolvendo')->assertSeeInOrder(['Por que errei', 'Confusão conceitual', '1 · 100%'])
            ->assertSeeInOrder(['Tempo por questão', 'Média', '26s', 'Nas que acertei', '10s', 'Nas que errei', '42s'])
            ->assertSeeInOrder(['Certeza por alternativa', '? Acho que é', '1 ·', '0%', '✗ Certeza que está errada', '1 ·', '0%'])
            ->assertSee('★ 1 favorita');

        $u->postJson(route('concursos.material.questoes.favorita', $q1))->assertJson(['favorita' => false]);
        $u->get(route('concursos.material.show', $material))->assertDontSee('★ Favoritas (');
    }

    public function test_revisoes_lista_cadernos_adicionados_feitos_e_a_semana(): void
    {
        $this->importarQuestoes();
        $this->travelTo(\Carbon\Carbon::parse('2026-11-26 10:00')); // quinta
        $q = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->firstOrFail();
        $q->forceFill(['cadernos_tec' => [
            ['id' => '900', 'nome' => 'C01. Feito no TEC', 'data' => '2026-11-24', 'errou' => false, 'feita' => true],
            ['id' => '901', 'nome' => 'C02. Para fazer APP', 'data' => null, 'errou' => false, 'feita' => false],
        ]])->save();

        $this->actingAs($this->user)->get(route('concursos.revisoes'))->assertOk()
            ->assertSeeInOrder(['Últimos cadernos adicionados', 'C02. Para fazer APP', 'para fazer no app', 'Últimos cadernos feitos', '100%', 'C01. Feito no TEC', 'no TEC', 'Esta semana · 23/11 a 29/11', 'Ter 24/11', 'Caderno no TEC']);
        // Resposta às 02h UTC de quinta é noite de quarta no fuso do aluno.
        $t = \App\Models\Concursos\MaterialTentativa::create(['questao_id' => $q->id, 'user_id' => $this->user->id, 'resposta' => $q->gabarito, 'acertou' => true, 'certeza' => 'sei']);
        $t->forceFill(['created_at' => '2026-11-26 02:00:00'])->save();
        $this->actingAs($this->user)->get(route('concursos.revisoes'))->assertSeeInOrder(['Qua 25/11', 'Refeitas no app']);
        // Semana anterior: nada.
        $this->actingAs($this->user)->get(route('concursos.revisoes', ['semana' => 1]))->assertOk()
            ->assertSee('0/7 dias')->assertDontSee('Caderno no TEC');
    }

    public function test_filtra_pelo_caderno_do_tec_mesmo_com_nomes_iguais(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $raiz = sys_get_temp_dir() . '/tec-cads-' . uniqid();
        mkdir("{$raiz}/inv", 0777, true);
        config(['concursos.tec.subpastas' => ['inv' => ['material' => $material->slug, 'prefixo' => '']]]);
        file_put_contents("{$raiz}/cadernos-tec.json", json_encode([
            ['id' => '900', 'nome' => 'C01. INV (Teste)', 'data' => '05/01/2026'],
            ['id' => '901', 'nome' => 'C01. INV (Teste)', 'data' => '22/11/2026'],
        ]));
        file_put_contents("{$raiz}/inv/900-C01.json", json_encode(['cadernoId' => '900', 'caderno' => 'C01. INV (Teste)', 'questoes' => [['id' => 111111, 'errou' => true], ['id' => 222222]]]));
        file_put_contents("{$raiz}/inv/901-C01.json", json_encode(['cadernoId' => '901', 'caderno' => 'C01. INV (Teste)', 'questoes' => [['id' => 222222]]]));
        // Sem a lista da pasta o nome vem do arquivo.
        file_put_contents("{$raiz}/inv/902-C09.json", json_encode(['cadernoId' => '902', 'caderno' => 'C09. Avulso', 'questoes' => [['id' => 111111]]]));

        $tec = new \App\Services\Concursos\TecDatas($raiz);
        $this->assertSame(2, $tec->cadernos($this->user->id));
        $this->assertSame(0, $tec->cadernos($this->user->id));
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $this->assertSame(['900', '901'], array_column($q2->cadernos_tec, 'id'));

        $this->actingAs($this->user)->get(route('concursos.material.refazer', $material))->assertOk()
            ->assertSee('C01. INV (Teste) · 05/01/2026 (2, 1 erradas)')->assertSee('C01. INV (Teste) · 22/11/2026 (1')->assertSee('C09. Avulso · nº 902 (1');
        // Todas de um caderno viram uma rodada dele.
        $this->actingAs($this->user)->followingRedirects()->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '901', 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Item inventado.')->assertDontSee('Qual o prazo inventado?');
        $this->actingAs($this->user)->followingRedirects()->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '902', 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');
    }

    public function test_caderno_do_tec_vira_atividade_que_continua_e_mostra_o_resultado(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $cad = fn (bool $errou) => [['id' => '900', 'nome' => 'C01. INV (Teste)', 'data' => '2026-11-20', 'errou' => $errou]];
        $q1->forceFill(['cadernos_tec' => $cad(true)])->save();
        $q2->forceFill(['cadernos_tec' => $cad(true)])->save();
        $comecar = route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'fila', 'iniciar' => 1]);
        $u = $this->actingAs($this->user);

        // 1. Nunca feita: começa pelas erradas.
        $rodadaUrl = $u->get($comecar)->assertRedirect()->headers->get('Location');
        $rodada = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame([$q1->id, $q2->id], $rodada->questoes);
        $u->get($rodadaUrl)->assertOk()->assertSee('Atividade:')->assertSee('Qual o prazo inventado?');

        // 2. Em andamento: volta para a mesma, com a respondida já mostrada.
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A', 'rodada' => $rodada->id])->assertOk();
        $this->assertSame($rodadaUrl, $u->get($comecar)->headers->get('Location'));
        $u->get($rodadaUrl)->assertSee('"feita":', false);
        $this->assertNull($rodada->fresh()->terminada_em);

        // 3. Terminada: mostra o resultado e deixa refazer as erradas.
        $u->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'E', 'rodada' => $rodada->id])->assertOk();
        $this->assertNotNull($rodada->fresh()->terminada_em);
        $u->get($comecar)->assertRedirect(route('concursos.material.rodada.resultado', [$material, $rodada]));
        $u->get(route('concursos.material.rodada.resultado', [$material, $rodada]))->assertOk()
            ->assertSee('1/2')->assertSee('Refazer as 1 que errei');
        $u->post(route('concursos.material.rodada.refazer', [$material, $rodada]), ['quais' => 'erradas'])->assertRedirect();
        $this->assertSame([$q1->id], \App\Models\Concursos\MaterialRodada::latest('id')->first()->questoes);

        // Com uma rodada do caderno em andamento, começar outra volta para ela.
        $aberta = \App\Models\Concursos\MaterialRodada::latest('id')->first();
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'todas', 'modo' => 'estudo', 'iniciar' => 1]))
            ->assertRedirect(route('concursos.material.rodada', [$material, $aberta]));
        // Rodada de outro aluno não abre.
        $outro = User::factory()->create();
        $this->actingAs($outro)->get($rodadaUrl)->assertNotFound();
    }

    public function test_rodada_pela_metade_aparece_em_andamento_sem_depender_do_acompanhar(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        foreach ([$q1, $q2] as $q) {
            $q->forceFill(['cadernos_tec' => [['id' => '900', 'nome' => 'C01. INV (Teste)', 'data' => '2026-11-20', 'errou' => true]]])->save();
        }
        $u = $this->actingAs($this->user);
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'fila', 'iniciar' => 1]))->assertRedirect();
        $rodada = \App\Models\Concursos\MaterialRodada::sole();
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A', 'rodada' => $rodada->id])->assertOk();
        \Illuminate\Support\Facades\Cache::flush(); // o "acompanhar" já expirou (aparelhos largados abertos)

        $continuar = route('concursos.material.rodada', [$material, $rodada]);
        $u->get(route('concursos.revisoes'))->assertOk()
            ->assertSee('Em andamento')->assertSee('1/2 respondidas')->assertSee($continuar)->assertSee('Continuar de onde parou');
        $outra = Material::create(['user_id' => $this->user->id, 'slug' => 'outra', 'titulo' => 'Outra matéria']);
        $u->get(route('concursos.material.refazer', $outra))->assertOk()->assertSee('Continuar de onde parou')->assertSee($continuar);

        // Terminada, sai da lista.
        $u->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'E', 'rodada' => $rodada->id])->assertOk();
        $u->get(route('concursos.revisoes'))->assertOk()->assertDontSee('Continuar de onde parou');
    }

    /** q1 (ME, gabarito B) errada e q2 (CE, gabarito E) certa no caderno 900. */
    private function cadernoComCertaEErrada(): Material
    {
        $this->importarQuestoes();
        foreach (['q111111' => true, 'q222222' => false] as $chave => $errou) {
            \App\Models\Concursos\MaterialQuestao::where('chave', $chave)->first()
                ->forceFill(['cadernos_tec' => [['id' => '900', 'nome' => 'C01. INV', 'data' => '2026-11-20', 'errou' => $errou, 'feita' => true]]])->save();
        }

        return Material::first();
    }

    public function test_rodada_do_caderno_com_as_certas_ou_todas(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $u = $this->actingAs($this->user);

        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'certas_tec', 'modo' => 'estudo', 'iniciar' => 1]))->assertRedirect();
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame([$q2->id], $r->questoes);
        $this->assertSame('certas_tec', $r->tipo);
        $u->get(route('concursos.material.rodada', [$material, $r]))->assertSee('certas no TEC');
        $u->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'E', 'rodada' => $r->id])->assertOk();

        // Do resultado: nova rodada com todas do caderno.
        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertOk()->assertSee('todas do caderno (2)');
        $u->post(route('concursos.material.rodada.refazer', [$material, $r]), ['quais' => 'todas_caderno', 'modo' => 'estudo'])->assertRedirect();
        $this->assertCount(2, \App\Models\Concursos\MaterialRodada::latest('id')->first()->questoes);
    }

    public function test_nova_rodada_com_as_erradas_e_as_que_nao_fiz_do_caderno(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $u = $this->actingAs($this->user);

        // Rodada só com a errada no TEC (q1), respondida errada; q2 nunca foi feita no app.
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'erradas_tec', 'modo' => 'estudo', 'iniciar' => 1]))->assertRedirect();
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $errada = $q1->tipo === 'CE' ? ($q1->gabarito === 'C' ? 'E' : 'C') : ($q1->gabarito === 'A' ? 'B' : 'A');
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => $errada, 'rodada' => $r->id])->assertOk();
        $r->forceFill(['terminada_em' => now()])->save();

        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertOk()
            ->assertSee('as que errei + as que não fiz (2)', false)->assertSee('Erradas + as 1 que não fiz');
        // Uma rodada aberta e nunca respondida do caderno não atrapalha: some.
        $vazia = \App\Models\Concursos\MaterialRodada::create(['material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '900', 'titulo' => 'x', 'questoes' => [$q1->id, $q2->id], 'tipo' => 'todas', 'modo' => 'estudo']);
        $u->post(route('concursos.material.rodada.refazer', [$material, $r]), ['quais' => 'erradas_nf'])->assertRedirect();
        $this->assertNull(\App\Models\Concursos\MaterialRodada::find($vazia->id));
        $nova = \App\Models\Concursos\MaterialRodada::latest('id')->first();
        $this->assertSame([$q1->id, $q2->id], array_map('intval', $nova->questoes));
        $this->assertSame('refazer_erradas_nf', $nova->tipo);
    }

    public function test_resultado_da_rodada_abre_a_questao_e_muda_o_por_que_errei(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $u = $this->actingAs($this->user);
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'erradas_tec', 'modo' => 'estudo', 'iniciar' => 1]))->assertRedirect();
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $errada = $q1->tipo === 'CE' ? ($q1->gabarito === 'C' ? 'E' : 'C') : ($q1->gabarito === 'A' ? 'B' : 'A');
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => $errada, 'rodada' => $r->id])->assertOk();
        $r->forceFill(['terminada_em' => now()])->save();
        $t = \App\Models\Concursos\MaterialTentativa::where('questao_id', $q1->id)->latest('id')->first();

        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertOk()
            ->assertSee(route('concursos.material.rodada', [$material, $r]) . '?q=' . $q1->id, false)
            ->assertSee(route('concursos.material.tentativas.motivo', $t), false);
        $u->postJson(route('concursos.material.tentativas.motivo', $t), ['motivo' => 'atencao'])->assertOk();
        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertSee('<option value="atencao" title', false)
            ->assertSee('value="atencao" title="Sabia, mas errei por descuido (&quot;dei mole&quot;)." selected', false);
    }

    public function test_so_visualizar_mostra_as_resolvidas_com_o_resultado_sem_criar_rodada(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        // q1 só feita no TEC (marcou A); q2 refeita no app (certa, com selos).
        $q1->forceFill(['resultado_tec' => 'errada', 'comentario' => 'No TEC você marcou A; gabarito B.'])->save();
        \App\Models\Concursos\MaterialTentativa::create(['questao_id' => $q2->id, 'user_id' => $this->user->id, 'resposta' => 'E', 'acertou' => true, 'certeza' => 'sei', 'selos' => ['E' => 'certeza']]);
        $u = $this->actingAs($this->user);
        $ver = fn (string $situacao) => $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => $situacao, 'modo' => 'ver', 'iniciar' => 1]));

        $resp = $ver('todas')->assertOk()->assertSee('Só visualizando');
        $fila = collect($this->viewData($resp, 'fila'))->keyBy('id');
        $this->assertSame([$q1->id, $q2->id], $fila->keys()->sort()->values()->all());
        $this->assertSame(['A', 'TEC', false], [$fila[$q1->id]['feita']['letra'], $fila[$q1->id]['feita']['r']['onde'], $fila[$q1->id]['feita']['r']['acertou']]);
        $this->assertSame(['E', 'app', ['E' => 'certeza']], [$fila[$q2->id]['feita']['letra'], $fila[$q2->id]['feita']['r']['onde'], $fila[$q2->id]['feita']['selos']]);
        $this->assertSame(0, \App\Models\Concursos\MaterialRodada::count());

        // Erradas no TEC: só a q1 (a do caderno, mesmo que no app tenha outro resultado).
        $this->assertSame([$q1->id], array_column($this->viewData($ver('erradas_tec'), 'fila'), 'id'));

        // Não resolvida em lugar nenhum não aparece.
        $q1->forceFill(['resultado_tec' => null])->save();
        $this->assertSame([$q2->id], array_column($this->viewData($ver('todas'), 'fila'), 'id'));

        // Nas Revisões, o caderno abre a escolha da bateria.
        $u->get(route('concursos.revisoes'))->assertOk()->assertSee('data-escolher', false)
            ->assertSee('Só visualizar as resolvidas')->assertSee('Erradas no TEC');
    }

    public function test_modo_teste_so_corrige_na_entrega_e_guarda_o_tempo(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $u = $this->actingAs($this->user);

        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'todas', 'modo' => 'teste', 'limite' => 30, 'iniciar' => 1]))->assertRedirect();
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame(['teste', 30, [$q1->id, $q2->id]], [$r->modo, $r->limite_min, $r->questoes]);
        $u->get(route('concursos.material.rodada', [$material, $r]))->assertOk()
            ->assertSee('Teste:')->assertSee('Entregar')->assertDontSee('Comentário inventado.')->assertDontSee('tecconcursos.com.br/questoes', false);

        // Sem gabarito antes da hora: responder pela rota normal e ver o resultado não valem.
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A', 'rodada' => $r->id])->assertStatus(409);
        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertRedirect(route('concursos.material.rodada', [$material, $r]));

        // Autosave: guarda resposta, certeza e tempo; letra inválida e questão de fora são ignoradas.
        $dados = fn (array $resp, int $tempo) => ['dados' => json_encode(['respostas' => $resp, 'tempo' => $tempo])];
        $u->postJson(route('concursos.material.rodada.teste', [$material, $r]), $dados([
            $q1->id => ['r' => 'A', 'certeza' => 'chute', 'seg' => 40, 'selos' => ['A' => 'acho', 'B' => 'errada', 'Z' => 'acho', 'A2' => 'x']], $q2->id => ['r' => 'X', 'seg' => 5], 999999 => ['r' => 'A'],
        ], 50))->assertOk()->assertJson(['ok' => true, 'tempo' => 50]);
        $r->refresh();
        $this->assertSame(['r' => 'A', 'certeza' => 'chute', 'selos' => ['A' => 'acho', 'B' => 'errada'], 'seg' => 40], $r->respostas[$q1->id]);
        $this->assertNull($r->respostas[$q2->id]['r']);
        $this->assertSame(0, \App\Models\Concursos\MaterialTentativa::count());
        // O tempo não volta para trás (aba antiga mandando menos).
        $u->postJson(route('concursos.material.rodada.teste', [$material, $r]), $dados([], 10))->assertJson(['tempo' => 50]);
        $u->get(route('concursos.material.rodada', [$material, $r]))->assertSee('"tempo":50', false)->assertSee('"certeza":"chute"', false);

        // Entrega: q1 errada (A), q2 em branco.
        $u->post(route('concursos.material.rodada.entregar', [$material, $r]), $dados([$q1->id => ['r' => 'A', 'certeza' => 'chute', 'seg' => 45, 'selos' => ['A' => 'acho', 'B' => 'errada']]], 70))
            ->assertRedirect(route('concursos.material.rodada.resultado', [$material, $r]));
        $r->refresh();
        $this->assertNotNull($r->terminada_em);
        $this->assertSame(70, $r->tempo_seg);
        $t = \App\Models\Concursos\MaterialTentativa::sole();
        $this->assertSame([$q1->id, 'A', false, 'chute', $r->id, 45, ['A' => 'acho', 'B' => 'errada']], [$t->questao_id, $t->resposta, $t->acertou, $t->certeza, $t->rodada_id, $t->tempo_seg, $t->selos]);
        $this->assertSame(1, $q1->fresh()->caixa);
        $u->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertOk()
            ->assertSee('0/2')->assertSee('em branco')->assertSee('1min 10s de prova')->assertSee('0min 45s')
            ->assertSee('Refazer as 2 que errei ou deixei em branco');
        // Depois de entregue não muda mais.
        $u->postJson(route('concursos.material.rodada.teste', [$material, $r]), $dados([], 99))->assertStatus(409);
        // Refazer as erradas + em branco, de novo em teste.
        $u->post(route('concursos.material.rodada.refazer', [$material, $r]), ['quais' => 'erradas', 'modo' => 'teste'])->assertRedirect();
        $nova = \App\Models\Concursos\MaterialRodada::latest('id')->first();
        $this->assertSame(['teste', 'refazer_erradas', [$q1->id, $q2->id]], [$nova->modo, $nova->tipo, $nova->questoes]);
    }

    public function test_rodada_aberta_ganha_as_questoes_do_caderno_que_chegaram_depois(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $q2->forceFill(['cadernos_tec' => null])->save(); // ainda não importada no caderno quando começou
        $u = $this->actingAs($this->user);
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'todas', 'modo' => 'teste', 'iniciar' => 1]));
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame([$q1->id], $r->questoes);

        $q2->forceFill(['cadernos_tec' => [['id' => '900', 'nome' => 'C01. INV', 'data' => '2026-11-20', 'errou' => false, 'feita' => true]]])->save();
        $u->get(route('concursos.material.rodada', [$material, $r]))->assertOk();
        $this->assertSame([$q1->id, $q2->id], $r->fresh()->questoes);
    }

    public function test_teste_com_limite_estourado_e_entregue_ao_abrir(): void
    {
        $material = $this->cadernoComCertaEErrada();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $u = $this->actingAs($this->user);
        $u->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'todas', 'modo' => 'teste', 'limite' => 1, 'iniciar' => 1]));
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $r->forceFill(['tempo_seg' => 200, 'respostas' => [$q2->id => ['r' => 'E', 'certeza' => null, 'seg' => 200]]])->save();

        $u->get(route('concursos.material.rodada', [$material, $r]))->assertRedirect(route('concursos.material.rodada.resultado', [$material, $r]));
        $this->assertTrue(\App\Models\Concursos\MaterialTentativa::sole()->acertou);
    }

    public function test_revisao_de_caderno_com_outra_situacao_vira_rodada_que_da_para_acompanhar_e_descartar(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        foreach (['q111111', 'q222222'] as $chave) {
            \App\Models\Concursos\MaterialQuestao::where('chave', $chave)->first()
                ->forceFill(['cadernos_tec' => [['id' => '900', 'nome' => 'C01. INV', 'data' => '2026-11-20', 'errou' => true]]])->save();
        }
        $u = $this->actingAs($this->user);
        $url = route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'situacao' => 'nunca', 'iniciar' => 1]);
        $u->get($url)->assertRedirect();
        $u->get($url)->assertRedirect(); // recarregar volta para a mesma
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame([null, 'montada', 'estudo'], [$r->caderno_tec, $r->tipo, $r->modo]);
        $this->assertStringContainsString('Nunca refeitas no app · C01. INV', $r->titulo);

        // O tablet consegue acompanhar.
        $q1 = (int) $r->questoes[0];
        $u->postJson(route('concursos.acompanhar.salvar'), ['material' => $material->id, 'rodada' => $r->id, 'questao' => $q1, 'pos' => 1, 'total' => 2, 'aparelho' => 'pc'])->assertOk();
        $this->assertSame($r->id, $u->getJson(route('concursos.acompanhar'))->json('ativa.rodada'));

        // Respondeu uma e descartou: some de "Em andamento" e do acompanhar; a resposta fica no histórico.
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A', 'rodada' => $r->id])->assertOk();
        $u->get(route('concursos.revisoes'))->assertSee('Em andamento')->assertSee(route('concursos.material.rodada.descartar', [$material, $r]));
        $this->actingAs(User::factory()->create())->delete(route('concursos.material.rodada.descartar', [$material, $r]))->assertNotFound();
        $u->actingAs($this->user)->delete(route('concursos.material.rodada.descartar', [$material, $r]))->assertRedirect();
        $this->assertSame(0, \App\Models\Concursos\MaterialRodada::count());
        $this->assertNull(\App\Models\Concursos\MaterialTentativa::sole()->rodada_id);
        $this->assertNull($u->getJson(route('concursos.acompanhar'))->json('ativa'));
        $u->get(route('concursos.revisoes'))->assertDontSee('Continuar de onde parou');
    }

    public function test_revisao_montada_em_modo_teste_vira_rodada_sem_caderno(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'situacao' => 'todas', 'modo' => 'teste', 'iniciar' => 1]))->assertRedirect();
        $r = \App\Models\Concursos\MaterialRodada::sole();
        $this->assertSame([null, 'montada', 'teste', 2], [$r->caderno_tec, $r->tipo, $r->modo, count($r->questoes)]);
        $this->actingAs($this->user)->post(route('concursos.material.rodada.entregar', [$material, $r]))->assertRedirect();
        $this->actingAs($this->user)->get(route('concursos.material.rodada.resultado', [$material, $r]))->assertOk()->assertSee('revisão montada');
    }

    public function test_caderno_do_app_entra_sem_resultado_e_fora_da_fila(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $r = app(\App\Services\Concursos\MaterialQuestoesImportador::class)->importarTodas(['secoes' => [['secao' => 'c02', 'questoes' => [
            ['chave' => 'q444444', 'id' => '444444', 'tipo' => 'CE', 'enunciado' => 'Item do app.', 'alternativas' => [], 'gabarito' => 'C', 'resultado' => null],
            ['chave' => 'q111111', 'id' => '111111', 'tipo' => 'ME', 'enunciado' => 'x', 'alternativas' => [], 'gabarito' => 'B', 'resultado' => null],
        ]]]], $this->user->id, $material->slug);
        $this->assertSame([1, 0, 1], [$r['novas'], $r['certas'], $r['existentes']]);
        $nova = \App\Models\Concursos\MaterialQuestao::where('chave', 'q444444')->first();
        $this->assertSame([null, null], [$nova->resultado_tec, $nova->caixa]);
        $this->assertSame('errada', \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first()->resultado_tec); // não mexe na existente

        // Caderno sem nenhuma feita no TEC: aparece como "para fazer no app" e "Começar" leva o caderno todo.
        $nova->forceFill(['cadernos_tec' => [['id' => '777', 'nome' => 'C02. INV APP', 'data' => null, 'errou' => false, 'feita' => false]]])->save();
        $this->actingAs($this->user)->get(route('concursos.material.refazer', $material))->assertSee('C02. INV APP · nº 777 (1) · para fazer no app');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '777', 'situacao' => 'fila', 'modo' => 'teste', 'iniciar' => 1]))->assertRedirect();
        $this->assertSame([[$nova->id], 'todas'], [\App\Models\Concursos\MaterialRodada::sole()->questoes, \App\Models\Concursos\MaterialRodada::sole()->tipo]);
    }

    public function test_respostas_feitas_antes_da_rodada_entram_nela(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q1->forceFill(['cadernos_tec' => [['id' => '900', 'nome' => 'C01. INV', 'data' => '2026-11-20', 'errou' => true]]])->save();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])->assertOk();

        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'caderno_tec' => '900', 'iniciar' => 1]))
            ->assertRedirectContains('/resultado');
        $this->assertNotNull(\App\Models\Concursos\MaterialRodada::sole()->terminada_em);
    }

    public function test_data_do_tec_vem_da_lista_de_cadernos_e_filtra(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $raiz = sys_get_temp_dir() . '/tec-datas-' . uniqid();
        mkdir("{$raiz}/inv", 0777, true);
        config(['concursos.tec.subpastas' => ['inv' => ['material' => $material->slug, 'prefixo' => '']]]);
        file_put_contents("{$raiz}/cadernos-tec.json", json_encode([
            ['id' => '900', 'nome' => 'C01. INV', 'dataCriacao' => '2026-01-01', 'dataUltimaResolucao' => '2026-10-05T14:00:00-03:00'],
            ['id' => '901', 'nome' => 'C02. INV', 'data' => '12/09/2026'],
            ['id' => '902', 'nome' => 'C03. INV'], // sem data
        ]));
        file_put_contents("{$raiz}/inv/900-C01.json", json_encode(['cadernoId' => '900', 'questoes' => [['id' => 111111, 'resolvida' => true], ['id' => 222222, 'resolvida' => true]]]));
        file_put_contents("{$raiz}/inv/901-C02.json", json_encode(['cadernoId' => '901', 'questoes' => [['id' => 222222, 'resolvida' => true], ['id' => 111111, 'resolvida' => false]]]));

        $r = (new \App\Services\Concursos\TecDatas($raiz))->atualizar($this->user->id);
        $this->assertSame(2, $r['lista']);
        $this->assertSame(['questoes' => 2, 'atualizadas' => 2], $r['materiais'][$material->slug]);
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $this->assertSame('2026-10-05', $q1->data_tec->toDateString()); // prefere a data de resolução à de criação
        $this->assertSame('2026-09-12', $q2->data_tec->toDateString()); // a primeira vez em que resolveu
        $this->assertSame(0, (new \App\Services\Concursos\TecDatas($raiz))->atualizar($this->user->id)['materiais'][$material->slug]['atualizadas']);

        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'tec_ate' => '2026-09-30', 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Item inventado.')->assertDontSee('Qual o prazo inventado?');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'tec_de' => '2026-10-01', 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertSee('Qual o prazo inventado?')->assertDontSee('Item inventado.');
        $this->actingAs($this->user)->get(route('concursos.material.refazer', $material))->assertOk()
            ->assertSee('Por mês no TEC (2)')->assertSee('Outubro de 2026');

        array_map('unlink', glob("{$raiz}/inv/*") ?: []);
        array_map('unlink', glob("{$raiz}/*.json") ?: []);
        rmdir("{$raiz}/inv");
        rmdir($raiz);
    }

    public function test_comentario_sem_professor_vem_do_gemini_e_pode_ser_editado_com_imagem(): void
    {
        config(['services.gemini.key' => 'chave-teste']);
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q1->forceFill(['comentario' => "No TEC você marcou A; gabarito B.\n\nAssunto: Prazos"])->save();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => "O prazo é de **cinco dias** (art. 5º).\n\n<script>alert(1)</script>\n- **A)** dez dias está errado."],
        ]]]]])]);

        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.comentario', $q1))->assertForbidden();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A'])
            ->assertOk()->assertJson(['gerar_comentario' => true, 'comentario_html' => null]);
        $html = $this->actingAs($this->user)->getJson(route('concursos.material.questoes.comentario', $q1))
            ->assertOk()->assertJsonPath('fonte', 'gemini')->json('html');
        $this->assertStringContainsString('<strong>cinco dias</strong>', $html);
        $this->assertStringContainsString('No TEC você marcou A; gabarito B.', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes.comentario', $q1))->assertOk();
        Http::assertSentCount(1); // a segunda vem do banco
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])
            ->assertJson(['gerar_comentario' => false, 'comentario_fonte' => 'gemini']);

        // Edição: limpa scripts, atributos e imagens de fora; mantém as anexadas ao material.
        $this->actingAs($this->user)->putJson(route('concursos.material.questoes.comentario.salvar', $q1), [
            'html' => '<p onclick="x()">Meu <b>texto</b></p><img src="http://localhost/concursos/material/anexos/7" onerror="x" width="250" style="width:9px"><img src="https://mal.com/a.png"><script>alert(1)</script><a href="javascript:x">link</a>',
        ])->assertOk()->assertJsonPath('fonte', 'aluno')
            ->assertJsonPath('html', '<p>Meu <b>texto</b></p><img src="/concursos/material/anexos/7" alt="" width="250"><a>link</a>');

        // Vazio volta ao comentário do caderno.
        $this->actingAs($this->user)->putJson(route('concursos.material.questoes.comentario.salvar', $q1), ['html' => '<p> </p>'])
            ->assertOk()->assertJsonPath('html', null)->assertJsonPath('fonte', null);

        // Questão com comentário de professor não chama o Gemini.
        $this->assertFalse(\App\Services\Concursos\ComentarioGemini::semComentarioReal("No TEC você marcou A.\n\nComentário do prof. Fulano:\nO prazo é..."));

        $outro = User::factory()->create();
        $this->actingAs($outro)->putJson(route('concursos.material.questoes.comentario.salvar', $q1), ['html' => 'x'])->assertNotFound();
    }

    public function test_comentario_do_gemini_a_pedido_e_substituir_o_do_professor(): void
    {
        config(['services.gemini.key' => 'chave-teste']);
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q1->forceFill(['comentario' => "No TEC você marcou A; gabarito B.\n\nComentário do professor: o prazo é curto."])->save();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'O prazo é de **cinco dias**.'],
        ]]]]])]);
        $url = route('concursos.material.questoes.comentario.gemini', $q1);

        $this->actingAs($this->user)->postJson($url)->assertForbidden(); // antes de responder
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A'])
            ->assertOk()->assertJson(['gerar_comentario' => false]);

        // Só mostra: o comentário do professor continua.
        $html = $this->actingAs($this->user)->postJson($url)->assertOk()->json('html');
        $this->assertStringContainsString('<strong>cinco dias</strong>', $html);
        $this->assertNull($q1->fresh()->comentario_html);

        // Substituir usa o mesmo texto (sem chamar o Gemini de novo) e tira o do professor.
        $novo = $this->actingAs($this->user)->putJson(route('concursos.material.questoes.comentario.substituir', $q1))
            ->assertOk()->assertJsonPath('fonte', 'gemini')->json('html');
        Http::assertSentCount(1);
        $this->assertStringContainsString('No TEC você marcou A; gabarito B.', $novo);
        $this->assertStringContainsString('<strong>cinco dias</strong>', $novo);
        $this->assertStringNotContainsString('professor', $novo);
        $this->assertStringContainsString('o prazo é curto', $q1->fresh()->comentario); // original intacto

        $outro = User::factory()->create();
        $this->actingAs($outro)->postJson($url)->assertNotFound();
    }

    public function test_meus_comentarios_da_questao(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $url = route('concursos.material.questoes.meu-comentario', $q1);

        $this->actingAs($this->user)->putJson($url, [
            'html' => '<p>Errei pelo <mark>prazo</mark></p><img src="/concursos/material/anexos/3" width="200"><script>x</script>',
        ])->assertOk()->assertJsonPath('html', '<p>Errei pelo <mark>prazo</mark></p><img src="/concursos/material/anexos/3" alt="" width="200">');
        $this->assertSame('<p>Errei pelo <mark>prazo</mark></p><img src="/concursos/material/anexos/3" alt="" width="200">', $q1->fresh()->meu_comentario);
        $this->assertNull($q1->fresh()->comentario_html); // não mexe no comentário do professor

        // Vai junto com a questão na fila e aparece ao lado dela.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertOk()->assertSee('Meus comentários')->assertSee('Errei pelo', false);

        $this->actingAs($this->user)->putJson($url, ['html' => '<p> </p>'])->assertOk()->assertJsonPath('html', null);
        $this->assertNull($q1->fresh()->meu_comentario);

        $this->actingAs(User::factory()->create())->putJson($url, ['html' => 'x'])->assertNotFound();
    }

    public function test_nota_falada_num_trecho_da_questao(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();

        // O trecho fica marcado no HTML com o id da nota (outros atributos do <mark> caem fora).
        $this->actingAs($this->user)->putJson(route('concursos.material.questoes.salvar', $q1), [
            'enunciado' => '<p>O <mark data-nota="nabc1" class="x">resultado</mark> do <mark data-nota="X Y">modelo</mark></p>',
        ])->assertOk();
        $this->assertSame('<p>O <mark data-nota="nabc1">resultado</mark> do <mark>modelo</mark></p>', $q1->fresh()->enunciado_html);

        $url = route('concursos.material.questoes.nota', [$q1, 'nabc1']);
        $this->actingAs($this->user)->putJson($url, ['texto' => '', 'audios' => [['id' => 7, 'dur' => 12, 'txt' => 'lembrar do prazo']]])
            ->assertOk()->assertJsonPath('nota.audios.0.txt', 'lembrar do prazo');
        $this->assertSame([['id' => 7, 'dur' => 12, 'txt' => 'lembrar do prazo']], $q1->fresh()->notas['nabc1']['audios']);

        // Vai junto com a questão na fila.
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertOk()->assertSee('lembrar do prazo', false)->assertSee('data-nota-falar', false);

        // Vazia sai da lista.
        $this->actingAs($this->user)->putJson($url, ['texto' => ' '])->assertOk()->assertJsonPath('nota', null);
        $this->assertNull($q1->fresh()->notas);

        $this->actingAs(User::factory()->create())->putJson($url, ['texto' => 'x'])->assertNotFound();
    }

    public function test_verificar_meus_comentarios_com_gemini_le_texto_audio_e_caneta(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $url = route('concursos.material.questoes.meu-verificar', $q1);

        // Nada escrito: nem chama o Gemini.
        config(['services.gemini.key' => 'chave-teste']);
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['candidates' => [['content' => ['parts' => [['text' => "**O que li na caneta:** prazo de 5 dias\n\n- ✅ O prazo é de 5 dias."]]]]]])]);
        $this->actingAs($this->user)->postJson($url, [])->assertStatus(422);
        \Illuminate\Support\Facades\Http::assertNothingSent();

        $q1->forceFill(['meu_comentario' => '<p>Errei pelo <b>prazo</b></p>', 'meu_audios' => [['id' => 3, 'dur' => 4, 'txt' => 'lembrar da exceção']]])->save();
        $png = 'data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\nfalso");
        $this->actingAs($this->user)->postJson($url, ['imagens' => [$png, 'data:image/png;base64,bmFvLWVoLXBuZw==']])
            ->assertOk()->assertJsonPath('html', fn ($h) => str_contains($h, '<strong>O que li na caneta:</strong>') && str_contains($h, 'O prazo é de 5 dias.'));

        \Illuminate\Support\Facades\Http::assertSent(function ($req) {
            $parts = $req['contents'][0]['parts'];
            $imgs = array_values(array_filter($parts, fn ($p) => isset($p['inline_data'])));

            return count($imgs) === 1 // o que não é PNG cai fora
                && str_contains($parts[0]['text'], 'Errei pelo prazo')
                && str_contains($parts[0]['text'], 'lembrar da exceção')
                && str_contains($parts[0]['text'], 'GABARITO OFICIAL');
        });

        // Fica guardada na questão e volta com ela na tela, até fechar no ✕.
        $this->assertStringContainsString('O prazo é de 5 dias.', $q1->fresh()->meu_verificacao['html']);
        $this->assertNotNull($q1->fresh()->meu_verificacao['em']);
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertOk()->assertSee('meu_verificacao', false)->assertSee('de 5 dias.', false);
        $this->actingAs($this->user)->deleteJson($url)->assertOk();
        $this->assertNull($q1->fresh()->meu_verificacao);

        $this->actingAs(User::factory()->create())->postJson($url, [])->assertNotFound();
    }

    public function test_caneta_na_pagina_de_meus_comentarios(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $url = route('concursos.material.questoes.meu-tinta', $q1);

        $this->actingAs($this->user)->putJson($url, ['tracos' => [
            ['c' => 'verde', 'p' => [10, 20, 0.5, 30, 40, 0.6]],
            ['c' => 'azul', 'w' => 3, 'p' => [1, 2, 0.5]],
            ['c' => 'azul', 'w' => 9, 'p' => [1, 2, 0.5]],
            ['c' => 'preto', 'w' => 1, 'e' => 0.123, 'k' => '#7c3aed', 'p' => [1, 2, 0.5]],
            ['c' => 'marca', 'e' => 999, 'k' => 'red;x', 'p' => [1, 2, 0.5]],
        ], 'extra' => 99999])->assertOk();
        $tinta = $q1->fresh()->meu_tinta;
        $this->assertArrayNotHasKey('w', $tinta['tracos'][0]); // média: sem w
        $this->assertSame(3, $tinta['tracos'][1]['w']); // grossa
        $this->assertArrayNotHasKey('w', $tinta['tracos'][2]); // espessura inválida cai fora
        $this->assertSame(['c' => 'preto', 'e' => 0.5, 'k' => '#7c3aed'], array_diff_key($tinta['tracos'][3], ['p' => 1])); // espessura livre vence o w
        $this->assertEquals(60, $tinta['tracos'][4]['e']); // presa ao limite
        $this->assertArrayNotHasKey('k', $tinta['tracos'][4]); // cor que não é #rrggbb cai fora
        $this->assertSame(20000, $tinta['extra']); // a página cresce mais que o espaço da questão
        $this->assertSame('verde', $tinta['tracos'][0]['c']);
        $this->assertSame(0, \App\Models\Concursos\MaterialTinta::count()); // não mexe nos rabiscos da questão

        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertOk()->assertSee('data-meu-pagina', false)->assertSee('"meu_tinta_url"', false);

        $this->actingAs($this->user)->putJson($url, ['tracos' => [], 'extra' => 0])->assertOk();
        $this->assertNull($q1->fresh()->meu_tinta);
        $this->actingAs(User::factory()->create())->putJson($url, ['tracos' => []])->assertNotFound();
    }

    public function test_rabiscos_da_caneta_na_questao(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $url = route('concursos.material.questoes.tinta', $q1);

        $this->actingAs($this->user)->putJson($url, [
            'tracos' => [['c' => 'azul', 'p' => [10, 20, 0.5, 30, 99999, 2]], ['c' => 'roxo', 'p' => [1, 2, 0.5]], 'lixo'],
            'extra' => 99999,
        ])->assertOk();
        $tinta = \App\Models\Concursos\MaterialTinta::sole()->tinta;
        $this->assertSame(4000, $tinta['extra']);
        $this->assertCount(2, $tinta['tracos']);
        $this->assertSame([10, 20, 0.5, 30, 20000, 1], $tinta['tracos'][0]['p']); // presos aos limites
        $this->assertSame('preto', $tinta['tracos'][1]['c']); // tinta desconhecida vira preto

        // Vai junto com a questão na fila (é a avulsa de hoje).
        $this->actingAs($this->user)->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1]))
            ->assertOk()->assertSee('✍ Caneta')->assertSee('"tinta_url"', false)->assertSee('"extra":4000', false);

        $this->actingAs($this->user)->putJson($url, ['tracos' => [], 'extra' => 0])->assertOk();
        $this->assertSame(0, \App\Models\Concursos\MaterialTinta::count());

        $this->actingAs(User::factory()->create())->putJson($url, ['tracos' => []])->assertNotFound();
    }

    public function test_audios_da_pagina_meus_comentarios(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $u = $this->actingAs($this->user);
        $url = route('concursos.material.questoes.meu-audios', $q1);

        $u->putJson($url, ['audios' => [['id' => 5, 'dur' => 12, 'txt' => "Lembrar do prazo\r"], ['id' => 5, 'dur' => 1], ['id' => 'x'], ['id' => 7]]])
            ->assertOk()->assertJsonPath('audios', [['id' => 5, 'dur' => 12, 'txt' => 'Lembrar do prazo'], ['id' => 7, 'dur' => null, 'txt' => null]]);
        $this->assertSame(5, $q1->fresh()->meu_audios[0]['id']);

        $u->putJson($url, ['audios' => []])->assertOk();
        $this->assertNull($q1->fresh()->meu_audios);

        $this->actingAs(User::factory()->create())->putJson($url, ['audios' => []])->assertNotFound();
    }

    public function test_caneta_de_um_aparelho_chega_no_outro(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $r = \App\Models\Concursos\MaterialRodada::create([
            'material_id' => $q1->material_id, 'user_id' => $this->user->id, 'caderno_tec' => '1', 'titulo' => 'C19',
            'questoes' => [$q1->id], 'tipo' => 'todas', 'modo' => 'estudo',
        ]);
        $u = $this->actingAs($this->user);
        $desde = \App\Http\Controllers\Concursos\AcompanharController::agoraMs() - 1;
        $traco = ['tracos' => [['c' => 'azul', 'p' => [10, 20, 0.5, 30, 40, 0.5], 'e' => 6, 'k' => '#7c3aed']], 'extra' => 0];

        $u->putJson(route('concursos.material.questoes.tinta', ['questao' => $q1, 'rodada' => $r->id]), $traco, ['X-Aparelho' => 'tablet'])->assertOk();
        $u->putJson(route('concursos.material.questoes.meu-tinta', $q1), $traco, ['X-Aparelho' => 'tablet'])->assertOk();

        $pc = $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'pc']))->assertOk();
        $this->assertSame(['tinta', 'meu_tinta'], array_column($pc->json('itens'), 'campo'));
        $this->assertSame($r->id, $pc->json('itens.0.rodada'));
        $this->assertSame('#7c3aed', $pc->json('itens.0.tinta.tracos.0.k'));

        // O próprio tablet não recebe de volta; depois de "agora", nada de novo.
        $this->assertSame([], $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'tablet']))->json('itens'));
        $this->assertSame([], $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $pc->json('agora'), 'aparelho' => 'pc']))->json('itens'));
        $this->assertSame([], $this->actingAs(User::factory()->create())->getJson(route('concursos.acompanhar.tinta', ['desde' => 0]))->json('itens'));
    }

    public function test_questao_resolvida_num_aparelho_aparece_resolvida_no_outro(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $r = \App\Models\Concursos\MaterialRodada::create([
            'material_id' => $q1->material_id, 'user_id' => $this->user->id, 'caderno_tec' => '1', 'titulo' => 'C19',
            'questoes' => [$q1->id], 'tipo' => 'todas', 'modo' => 'estudo',
        ]);
        $u = $this->actingAs($this->user);
        $desde = \App\Http\Controllers\Concursos\AcompanharController::agoraMs() - 1;

        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => $q1->gabarito, 'rodada' => $r->id], ['X-Aparelho' => 'pc'])->assertOk();

        $tablet = $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'tablet']))->assertOk();
        $this->assertSame('resposta', $tablet->json('itens.0.campo'));
        $this->assertSame($r->id, $tablet->json('itens.0.rodada'));
        $this->assertSame($q1->gabarito, $tablet->json('itens.0.resposta.letra'));
        $this->assertTrue($tablet->json('itens.0.resposta.r.acertou'));
        $this->assertSame([], $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'pc']))->json('itens'));

        // Fora de rodada (questão avulsa) não manda nada.
        $agora = $tablet->json('agora');
        $u->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => $q1->gabarito], ['X-Aparelho' => 'pc'])->assertOk();
        $this->assertSame([], $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $agora, 'aparelho' => 'tablet']))->json('itens'));
    }

    public function test_acompanhar_a_rodada_aberta_em_outro_aparelho(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $material = $q1->material;
        $r = \App\Models\Concursos\MaterialRodada::create([
            'material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '1', 'titulo' => 'C19. TINFO',
            'questoes' => [$q1->id], 'tipo' => 'todas', 'modo' => 'estudo',
        ]);
        $u = $this->actingAs($this->user);
        $u->getJson(route('concursos.acompanhar'))->assertExactJson(['ativa' => null]);

        $aviso = ['material' => $material->id, 'rodada' => $r->id, 'questao' => $q1->id, 'pos' => 1, 'total' => 1, 'aparelho' => 'pc'];
        $u->postJson(route('concursos.acompanhar.salvar'), $aviso)->assertOk();
        $u->getJson(route('concursos.acompanhar'))->assertJsonPath('ativa.rodada', $r->id)->assertJsonPath('ativa.questao', $q1->id)
            ->assertJsonPath('ativa.titulo', 'C19. TINFO')->assertJsonPath('ativa.url', route('concursos.material.rodada', [$material, $r]));
        $u->get(route('concursos.revisoes'))->assertOk()->assertSee('data-acompanhar', false);
        $u->get(route('concursos.material.rodada', [$material, $r, 'q' => $q1->id, 'seguir' => 1]))->assertOk();

        // Questão de fora da rodada ou rodada de outro aluno: recusa.
        $u->postJson(route('concursos.acompanhar.salvar'), ['questao' => 999999] + $aviso)->assertNotFound();
        $outro = User::factory()->create();
        $this->actingAs($outro)->postJson(route('concursos.acompanhar.salvar'), $aviso)->assertNotFound();
        $this->actingAs($outro)->getJson(route('concursos.acompanhar'))->assertExactJson(['ativa' => null]);

        // O tablet "fechando" não apaga o que o PC avisou; o PC fechando, sim.
        $u = $this->actingAs($this->user);
        $u->postJson(route('concursos.acompanhar.salvar'), ['aparelho' => 'tablet', 'fechou' => true] + $aviso)->assertOk();
        $u->getJson(route('concursos.acompanhar'))->assertJsonPath('ativa.aparelho', 'pc');

        // O tablet troca de questão: o PC continua o principal e recebe o pedido para ir junto.
        $desde = \App\Http\Controllers\Concursos\AcompanharController::agoraMs() - 1;
        $u->postJson(route('concursos.acompanhar.salvar'), ['aparelho' => 'tablet', 'ir' => true] + $aviso)->assertOk();
        $u->getJson(route('concursos.acompanhar'))->assertJsonPath('ativa.aparelho', 'pc');
        $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'pc']))
            ->assertJsonPath('itens.0.campo', 'ir')->assertJsonPath('itens.0.questao', $q1->id)->assertJsonPath('itens.0.rodada', $r->id);
        $this->assertSame([], $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'tablet']))->json('itens'));

        // A mesma busca traz o "onde estou" (o tablet não precisa de outra) e avisa o PC que tem alguém acompanhando.
        $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'pc']))
            ->assertJsonPath('ativa.questao', $q1->id)->assertJsonPath('ativa.aparelho', 'pc')->assertJsonPath('espelho_ms', null);
        $u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'tablet', 'seguindo' => 1]))
            ->assertJsonPath('ativa.rodada', $r->id)->assertJsonPath('espelho_ms', null); // ele mesmo não conta
        $this->assertIsInt($u->getJson(route('concursos.acompanhar.tinta', ['desde' => $desde, 'aparelho' => 'pc']))->json('espelho_ms'));

        $u->postJson(route('concursos.acompanhar.salvar'), ['fechou' => true] + $aviso)->assertOk();
        $u->getJson(route('concursos.acompanhar'))->assertExactJson(['ativa' => null]);
    }

    public function test_rabiscos_separados_por_vez_que_a_questao_foi_feita(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $material = $q1->material;
        $u = $this->actingAs($this->user);
        $nova = fn () => \App\Models\Concursos\MaterialRodada::create([
            'material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '1', 'titulo' => 'C22',
            'questoes' => [$q1->id], 'tipo' => 'todas', 'modo' => 'estudo',
        ]);
        $traco = fn (string $c) => ['tracos' => [['c' => $c, 'p' => [10, 20, 0.5, 30, 40, 0.5]]], 'extra' => 0];

        $r1 = $nova();
        $u->putJson(route('concursos.material.questoes.tinta', ['questao' => $q1, 'rodada' => $r1->id]), $traco('azul'))->assertOk();
        $u->putJson(route('concursos.material.questoes.tinta', ['questao' => $q1, 'rodada' => $r1->id]), $traco('verde'))->assertOk(); // a mesma vez
        $this->assertSame('verde', \App\Models\Concursos\MaterialTinta::sole()->tinta['tracos'][0]['c']);

        // Rodada nova: folha limpa, e a de antes aparece para consultar.
        $r2 = $nova();
        $tela = fn ($r) => collect($this->viewData($u->get(route('concursos.material.rodada', [$material, $r])), 'fila'))->first();
        $q = $tela($r2);
        $this->assertNull($q['tinta']);
        $this->assertStringContainsString('rodada=' . $r2->id, $q['tinta_url']);
        $this->assertCount(1, $q['tintas_antes']);
        $this->assertSame('verde', $q['tintas_antes'][0]['tinta']['tracos'][0]['c']);
        $this->assertStringStartsWith('Rodada de ', $q['tintas_antes'][0]['rotulo']);

        $u->putJson($q['tinta_url'], $traco('vermelho'))->assertOk();
        $this->assertSame(2, \App\Models\Concursos\MaterialTinta::count());
        // Rever a primeira rodada mostra os rabiscos dela, com os da segunda entre os de outras vezes.
        $q = $tela($r1);
        $this->assertSame('verde', $q['tinta']['tracos'][0]['c']);
        $this->assertSame('vermelho', $q['tintas_antes'][0]['tinta']['tracos'][0]['c']);

        // Fora de rodada é a avulsa do dia; rodada de outro aluno ou sem a questão não vale.
        $u->putJson(route('concursos.material.questoes.tinta', $q1), $traco('preto'))->assertOk();
        $this->assertSame(1, \App\Models\Concursos\MaterialTinta::whereNull('rodada_id')->count());
        $outra = \App\Models\Concursos\MaterialRodada::create([
            'material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '1', 'titulo' => 'X',
            'questoes' => [], 'tipo' => 'todas', 'modo' => 'estudo',
        ]);
        $u->putJson(route('concursos.material.questoes.tinta', ['questao' => $q1, 'rodada' => $outra->id]), $traco('azul'))->assertNotFound();
    }

    public function test_guardar_rabiscos_limpa_a_questao_e_manda_para_o_historico(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $u = $this->actingAs($this->user);
        $traco = fn (string $c) => ['tracos' => [['c' => $c, 'p' => [10, 20, 0.5, 30, 40, 0.5]]], 'extra' => 0];
        $guardar = route('concursos.material.questoes.tinta.guardar', $q1);

        $u->putJson(route('concursos.material.questoes.tinta', $q1), $traco('azul'))->assertOk();
        $resp = $u->postJson($guardar)->assertOk()->assertJsonPath('tinta', null);
        $this->assertSame('azul', $resp->json('tintas_antes.0.tinta.tracos.0.c'));
        $this->assertStringContainsString('guardada às', $resp->json('tintas_antes.0.rotulo'));

        // No mesmo dia, a próxima vez começa limpa e não mexe na guardada.
        $q = collect($this->viewData($u->get(route('concursos.material.refazer', [$q1->material_id, 'situacao' => 'todas', 'iniciar' => 1])), 'fila'))
            ->firstWhere('id', $q1->id);
        $this->assertNull($q['tinta']);
        $this->assertCount(1, $q['tintas_antes']);
        $u->putJson(route('concursos.material.questoes.tinta', $q1), $traco('verde'))->assertOk();
        $this->assertSame(2, \App\Models\Concursos\MaterialTinta::count());
        $this->assertSame('azul', \App\Models\Concursos\MaterialTinta::whereNotNull('guardada_em')->sole()->tinta['tracos'][0]['c']);

        $this->actingAs(User::factory()->create())->postJson($guardar)->assertNotFound();
    }

    private function viewData($resp, string $key)
    {
        return $resp->assertOk()->viewData($key);
    }

    public function test_questao_editada_com_imagem_e_restaurada(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $url = route('concursos.material.questoes.salvar', $q1);

        $r = $this->actingAs($this->user)->putJson($url, [
            'enunciado' => '<p onclick="x()">Qual o <b>prazo</b>?</p><img src="http://localhost/concursos/material/anexos/9"><img src="https://mal.com/a.png"><script>alert(1)</script>',
            'alternativas' => ['A' => '<p>dez&nbsp;dias</p>', 'Z' => 'ignorada'],
        ])->assertOk()->assertJsonPath('editada', true)
            ->assertJsonPath('enunciado_html', '<p>Qual o <b>prazo</b>?</p><img src="/concursos/material/anexos/9" alt="">')
            ->assertJsonPath('alternativas.0.html', "<p>dez\u{00A0}dias</p>")
            ->assertJsonPath('alternativas.1.texto', 'cinco dias');
        $q1->refresh();
        $this->assertSame("Qual o prazo?\n\n[imagem]", $q1->enunciado); // texto puro para Gemini, busca e grifos
        $this->assertSame(['dez dias', 'cinco dias'], array_column($q1->alternativas, 'texto'));
        $this->assertSame('Qual o prazo inventado? I. um II. dois', $q1->original_questao['enunciado']);

        // Segunda edição não perde o original; alternativa vazia é recusada.
        $this->actingAs($this->user)->putJson($url, ['enunciado' => '<p>De novo</p>'])->assertOk();
        $this->actingAs($this->user)->putJson($url, ['enunciado' => '<p>x</p>', 'alternativas' => ['B' => '<p> </p>']])->assertUnprocessable();
        $this->actingAs($this->user)->putJson($url, ['enunciado' => '<script>x</script>'])->assertUnprocessable();

        $this->actingAs($this->user)->putJson($url, ['restaurar' => true])->assertOk()
            ->assertJsonPath('editada', false)->assertJsonPath('enunciado_html', null)
            ->assertJsonPath('alternativas.0.html', null);
        $q1->refresh();
        $this->assertSame('Qual o prazo inventado? I. um II. dois', $q1->enunciado);
        $this->assertSame('dez dias', $q1->alternativas[0]['texto']);
        $this->assertNull($q1->original_questao);

        // Marca-texto do navegador (span com background) vira <mark>.
        $this->actingAs($this->user)->putJson($url, ['enunciado' => 'Um <span style="background-color: rgb(255, 243, 163);">trecho</span> <u>sublinhado</u>'])
            ->assertOk()->assertJsonPath('enunciado_html', 'Um <mark>trecho</mark> <u>sublinhado</u>');
        $this->actingAs($this->user)->putJson($url, ['restaurar' => true])->assertOk();

        // Certo/Errado: só o enunciado.
        $this->actingAs($this->user)->putJson(route('concursos.material.questoes.salvar', $q2), ['enunciado' => 'Item <i>corrigido</i>.'])
            ->assertOk()->assertJsonPath('enunciado_html', 'Item <i>corrigido</i>.')->assertJsonPath('alternativas.0.texto', 'Certo');

        $outro = User::factory()->create();
        $this->actingAs($outro)->putJson($url, ['enunciado' => 'x'])->assertNotFound();
    }

    public function test_pacotes_e_importacao_de_trechos_errados_pelo_chat(): void
    {
        $this->importarQuestoes();
        $this->user->forceFill(['is_owner' => true])->save();
        // Pasta temporária: não pode apagar os pacotes de verdade em storage/concursos/trechos.
        $base = storage_path('framework/testing/trechos-' . uniqid());
        $real = $this->app->storagePath();
        $this->app->useStoragePath($base);
        $this->beforeApplicationDestroyed(function () use ($base, $real) {
            $this->app->useStoragePath($real);
            File::deleteDirectory($base);
        });
        $dir = storage_path('concursos/trechos');
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();

        $this->artisan('concursos:trechos-pacotes', ['--lote' => 1])->assertSuccessful();
        $pacotes = File::glob($dir . '/trechos-lote-*.json');
        $this->assertCount(2, $pacotes);
        $p1 = json_decode(File::get($pacotes[0]), true)['questoes'][0];
        $this->assertSame(['id' => $q1->id, 'tipo' => 'ME', 'gabarito' => 'B', 'enunciado' => $q1->enunciado,
            'alternativas' => [['letra' => 'A', 'texto' => 'dez dias'], ['letra' => 'B', 'texto' => 'cinco dias']], 'erradas' => ['A']], $p1);
        $this->assertSame('Errado', json_decode(File::get($pacotes[1]), true)['questoes'][0]['gabarito']);

        File::put($dir . '/respostas/r1.json', "```json\n" . json_encode(['lote' => 1, 'questoes' => [
            ['id' => $q1->id, 'itens' => [['letra' => 'A', 'trechos' => ['dez', 'vinte'], 'motivo' => 'São cinco.']]],
            ['id' => $q2->id, 'itens' => [['letra' => 'E', 'trechos' => ['Item'], 'motivo' => 'x']]],
            ['id' => 999999, 'itens' => []],
        ]]) . "\n```");
        $this->artisan('concursos:trechos-importar')->assertSuccessful()
            ->expectsOutputToContain('2 questões marcadas; 2 de 3 trechos conferem');
        $this->assertSame(['A' => ['trechos' => ['dez'], 'motivo' => 'São cinco.']], $q1->fresh()->trechos_errados);
        $this->assertSame(['Item'], $q2->fresh()->trechos_errados['enunciado']['trechos']);

        $this->artisan('concursos:trechos-pacotes')->assertSuccessful()->expectsOutputToContain('Nenhuma questão sem marcação.');
    }

    public function test_refazer_e_so_do_proprio_aluno(): void
    {
        $this->importarQuestoes();
        $outro = User::factory()->create();
        $q = \App\Models\Concursos\MaterialQuestao::first();

        $this->actingAs($outro)->get(route('concursos.material.refazer', Material::first()))->assertNotFound();
        $this->actingAs($outro)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => 'A'])->assertNotFound();
    }

    public function test_falha_ao_baixar_mostra_aviso(): void
    {
        config(['concursos.leis.raw' => 'https://fora-do-ar.test/']);
        Http::fake(['fora-do-ar.test/*' => Http::response('', 500)]);
        $this->actingAs($this->user)->get(route('concursos.leis.show', 'li'))
            ->assertOk()->assertSee('Não consegui baixar');
    }

    public function test_caderno_de_confusoes_anota_lista_e_marca_releitura(): void
    {
        $this->importarQuestoes();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();

        $r = $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A'])->assertOk();
        $url = $r->json('confusao.url');
        $this->assertNotNull($url);
        $t = \App\Models\Concursos\MaterialTentativa::latest('id')->first();
        $this->actingAs($this->user)->postJson($r->json('motivo_url'), ['motivo' => 'confusao'])->assertOk();

        // Marcada sem anotar: aparece como pendente no caderno.
        $this->actingAs($this->user)->get(route('concursos.confusoes.index'))
            ->assertOk()->assertSee('1 sem anotar')->assertSee('Direito Inventado');

        $this->actingAs($this->user)->postJson($url, ['achava' => '  Prazo de dez dias ', 'verdade' => 'São cinco dias.'])
            ->assertOk()->assertExactJson(['achava' => 'Prazo de dez dias', 'verdade' => 'São cinco dias.']);
        $this->actingAs($this->user)->get(route('concursos.confusoes.index', ['q' => 'cinco']))
            ->assertSee('Prazo de dez dias')->assertDontSee('1 sem anotar');
        $this->actingAs($this->user)->get(route('concursos.confusoes.index', ['q' => 'nada-disso']))->assertSee('Nada com esses filtros');

        // Acerto não oferece anotar confusão.
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B'])->assertOk()->assertJson(['confusao' => null]);

        // Releitura da semana: aparece e marca como lida.
        $this->actingAs($this->user)->get(route('concursos.confusoes.semana'))
            ->assertOk()->assertSee('São cinco dias.')->assertSee('0 de 1 relidas');
        $this->actingAs($this->user)->postJson(route('concursos.confusoes.relida', $t), ['lida' => 1])->assertExactJson(['relida' => true]);
        $this->actingAs($this->user)->get(route('concursos.confusoes.semana'))->assertSee('1 de 1 relidas');
        $this->actingAs($this->user)->get(route('concursos.confusoes.semana', ['semana' => 1]))->assertSee('Nenhuma confusão anotada');

        // Só o dono e só em erros.
        $outro = User::factory()->create();
        $this->actingAs($outro)->postJson($url, ['achava' => 'x'])->assertNotFound();
        $this->actingAs($outro)->get(route('concursos.confusoes.index'))->assertDontSee('Prazo de dez dias');
        $certa = \App\Models\Concursos\MaterialTentativa::latest('id')->first();
        $this->actingAs($this->user)->postJson(route('concursos.confusoes.salvar', $certa), ['achava' => 'x'])->assertNotFound();
    }

    public function test_resultado_da_bateria_mostra_campos_da_confusao(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $rodada = \App\Models\Concursos\MaterialRodada::create(['material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '900', 'titulo' => 'x', 'questoes' => [$q1->id, $q2->id], 'tipo' => 'todas', 'modo' => 'estudo']);
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'A', 'rodada' => $rodada->id])->assertOk();
        $t = \App\Models\Concursos\MaterialTentativa::latest('id')->first();
        $t->update(['motivo_erro' => 'confusao', 'confusao_achava' => 'Achava dez.']);

        $this->actingAs($this->user)->get(route('concursos.material.rodada.resultado', [$material, $rodada]))
            ->assertOk()->assertSee('Achava dez.')->assertSee(route('concursos.confusoes.salvar', $t), false);
        $this->assertStringContainsString('/rodadas/' . $rodada->id . '?q=' . $q1->id, $t->fresh()->urlQuestao());
    }

    public function test_erros_da_quinzena_viram_rodada_que_pede_explicacao(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $q1->update(['resultado_tec' => 'certa', 'data_tec' => today()->subDays(3)]);
        $q2->update(['resultado_tec' => 'errada', 'data_tec' => today()->subDays(20)]); // fora da quinzena

        // Errei q1 no app há 5 dias: entra; q2 só errou no TEC há 20 dias: fica de fora.
        \App\Models\Concursos\MaterialTentativa::create(['questao_id' => $q1->id, 'user_id' => $this->user->id, 'resposta' => 'A', 'acertou' => false, 'created_at' => now()->subDays(5)]);

        $this->actingAs($this->user)->get(route('concursos.material.refazer', $material))
            ->assertSee('Erros da quinzena:')->assertSee('1 questão errada');

        $ir = $this->actingAs($this->user)->get(route('concursos.material.refazer', [$material, 'situacao' => 'quinzena', 'explicar' => 1, 'qtd' => 200, 'iniciar' => 1]));
        $rodada = \App\Models\Concursos\MaterialRodada::latest('id')->first();
        $ir->assertRedirect(route('concursos.material.rodada', [$material, $rodada]));
        $this->assertTrue($rodada->explicar);
        $this->assertSame([$q1->id], array_map('intval', $rodada->questoes));
        $this->actingAs($this->user)->get(route('concursos.material.rodada', [$material, $rodada]))->assertOk()->assertSee('"explicar":true', false);

        $r = $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B', 'rodada' => $rodada->id])
            ->assertOk()->assertJson(['acertou' => true, 'explicacao' => null]);
        $this->actingAs($this->user)->postJson($r->json('explicacao_url'), ['explicacao' => ' São cinco dias pelo art. 2. '])
            ->assertExactJson(['explicacao' => 'São cinco dias pelo art. 2.']);
        $this->assertSame('São cinco dias pelo art. 2.', \App\Models\Concursos\MaterialTentativa::latest('id')->first()->explicacao);

        // A rodada fechou (era uma questão só); outro usuário não grava.
        $this->assertNotNull($rodada->fresh()->terminada_em);
        $this->actingAs(User::factory()->create())->postJson($r->json('explicacao_url'), ['explicacao' => 'x'])->assertNotFound();
    }

    public function test_regra_primeiro_guarda_a_regra_com_a_resposta_e_mostra_no_resultado(): void
    {
        $this->importarQuestoes();
        $material = Material::first();
        $q1 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q111111')->first();
        $q2 = \App\Models\Concursos\MaterialQuestao::where('chave', 'q222222')->first();
        $rodada = \App\Models\Concursos\MaterialRodada::create(['material_id' => $material->id, 'user_id' => $this->user->id, 'caderno_tec' => '900', 'titulo' => 'x', 'questoes' => [$q1->id, $q2->id], 'tipo' => 'todas', 'modo' => 'estudo']);

        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q1), ['resposta' => 'B', 'rodada' => $rodada->id, 'regra' => '  Prazo do art. 2: cinco dias. '])
            ->assertOk()->assertJson(['acertou' => true, 'regra' => 'Prazo do art. 2: cinco dias.']);
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q2), ['resposta' => 'C', 'rodada' => $rodada->id])
            ->assertOk()->assertJson(['regra' => null]);

        $this->actingAs($this->user)->get(route('concursos.material.rodada.resultado', [$material, $rodada]))
            ->assertOk()->assertSee('Prazo do art. 2: cinco dias.');
        $this->actingAs($this->user)->get(route('concursos.material.rodada', [$material, $rodada]))
            ->assertOk()->assertSee('Regra primeiro')->assertSee('"regra":"Prazo do art. 2: cinco dias."', false);
    }
}
