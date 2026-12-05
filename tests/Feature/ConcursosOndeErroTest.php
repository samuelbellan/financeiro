<?php

namespace Tests\Feature;

use App\Models\Concursos\Disciplina;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialSecao;
use App\Models\Concursos\MaterialTentativa;
use App\Models\User;
use App\Services\Concursos\OndeErroCartoes;
use App\Services\Concursos\OndeErroGemini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

class ConcursosOndeErroTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private User $user;

    private Material $material;

    private MaterialCapitulo $capitulo;

    private MaterialSecao $secao;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create();

        $disciplina = Disciplina::create(['nome' => 'Direito Tributário']);

        $this->material = Material::create([
            'user_id' => $this->user->id,
            'disciplina_id' => $disciplina->id,
            'slug' => 'dtrib-teste',
            'titulo' => 'Direito Tributário - Resumo',
        ]);

        $this->capitulo = MaterialCapitulo::create([
            'material_id' => $this->material->id,
            'chave' => 'c01',
            'titulo' => 'Princípios Tributários',
            'ordem' => 1,
        ]);

        $this->secao = MaterialSecao::create([
            'material_id' => $this->material->id,
            'chave' => 's01',
            'titulo' => 'Seção 1',
            'ordem' => 1,
        ]);
    }

    private function criarQuestao(array $attrs = []): MaterialQuestao
    {
        static $seq = 1;
        $n = $seq++;

        return MaterialQuestao::create(array_merge([
            'material_id' => $this->material->id,
            'secao_id' => $this->secao->id,
            'capitulo_id' => $this->capitulo->id,
            'chave' => "q{$n}",
            'id_externo' => (string) (100000 + $n),
            'tipo' => 'ME',
            'enunciado' => "Enunciado da questão {$n}.",
            'alternativas' => [
                ['letra' => 'A', 'texto' => 'Alternativa A'],
                ['letra' => 'B', 'texto' => 'Alternativa B'],
                ['letra' => 'C', 'texto' => 'Alternativa C'],
            ],
            'gabarito' => 'B',
            'ordem' => $n,
        ], $attrs));
    }

    private function registrarErro(MaterialQuestao $q, string $resposta = 'A'): MaterialTentativa
    {
        return MaterialTentativa::create([
            'questao_id' => $q->id,
            'user_id' => $this->user->id,
            'resposta' => $resposta,
            'acertou' => false,
            'certeza' => 'acho',
        ]);
    }

    private function fakeGemini(callable $callback): void
    {
        $fake = new class($callback) extends OndeErroGemini
        {
            /** @var callable */
            private $cb;

            public function __construct(callable $cb)
            {
                $this->cb = $cb;
            }

            public function gerar(MaterialQuestao $q, array $existentes = []): ?array
            {
                return ($this->cb)($q, $existentes);
            }
        };

        $this->app->instance(OndeErroGemini::class, $fake);
    }

    public function test_me_com_tentativa_errada_gera_tres_cards_no_deck_onde_erro(): void
    {
        $q = $this->criarQuestao();
        $this->registrarErro($q, 'A');

        $this->fakeGemini(fn () => [
            [
                'tipo' => 'basico',
                'papel' => 'nucleo',
                'letra' => null,
                'frente' => 'Qual é o princípio aplicável?',
                'resposta' => 'Anterioridade anual.',
                'verso' => 'A anterioridade anual exige cobrança apenas no exercício seguinte.',
                'dica' => 'Exercício seguinte.',
                'duplicado_de' => null,
            ],
            [
                'tipo' => 'certo_errado',
                'papel' => 'armadilha',
                'letra' => 'A',
                'frente' => 'O imposto pode ser cobrado no mesmo dia da publicação.',
                'resposta' => 'Errado',
                'verso' => 'Depende da anterioridade, salvo exceções constitucionais.',
                'dica' => null,
                'duplicado_de' => null,
            ],
            [
                'tipo' => 'certo_errado',
                'papel' => 'distratora',
                'letra' => 'C',
                'frente' => 'A noventena nunca se aplica a contribuições.',
                'resposta' => 'Errado',
                'verso' => 'As contribuições sociais se sujeitam à anterioridade nonagesimal.',
                'dica' => null,
                'duplicado_de' => null,
            ],
        ]);

        $criados = app(OndeErroCartoes::class)->gerarParaQuestao($q);

        $this->assertSame(3, $criados);
        $this->assertNotNull($q->fresh()->cards_gerados_em);

        $deck = DB::table('study_flashcard_decks')
            ->where('slug', "onde-erro-cap-{$this->capitulo->id}")
            ->first();

        $this->assertNotNull($deck);
        $this->assertSame('onde_erro', $deck->origem);
        $this->assertSame($this->capitulo->id, (int) $deck->material_capitulo_id);
        $this->assertSame('Direito Tributário', $deck->materia);
        $this->assertSame('Princípios Tributários', $deck->assunto);
        $this->assertSame(3, (int) $deck->cards_count);

        $cards = DB::table('study_flashcards')
            ->where('deck_id', $deck->id)
            ->orderBy('ordem')
            ->get();

        $this->assertCount(3, $cards);
        $this->assertSame(["mq:{$q->id}:1", "mq:{$q->id}:2", "mq:{$q->id}:3"], $cards->pluck('external_key')->all());
        $this->assertSame(['nucleo', 'armadilha', 'distratora'], $cards->pluck('papel')->all());
        $this->assertSame([null, 'A', 'C'], $cards->pluck('letra')->all());
        $this->assertSame([$q->id, $q->id, $q->id], $cards->pluck('material_questao_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_card_com_duplicado_de_nao_e_criado(): void
    {
        $q1 = $this->criarQuestao();
        $this->registrarErro($q1, 'A');
        $q2 = $this->criarQuestao();
        $this->registrarErro($q2, 'C');

        $chamada = 0;
        $existentesRecebidos = [];

        $this->fakeGemini(function (MaterialQuestao $q, array $existentes) use (&$chamada, &$existentesRecebidos) {
            $chamada++;
            if ($chamada === 1) {
                return [[
                    'tipo' => 'certo_errado',
                    'papel' => 'armadilha',
                    'letra' => 'A',
                    'frente' => 'Afirmativa original já existente.',
                    'resposta' => 'Errado',
                    'verso' => 'Explicação da original.',
                    'dica' => null,
                    'duplicado_de' => null,
                ]];
            }

            $existentesRecebidos = $existentes;
            $idExistente = $existentes[0]['id'];

            return [
                [
                    'tipo' => 'basico',
                    'papel' => 'nucleo',
                    'letra' => null,
                    'frente' => '',
                    'resposta' => '',
                    'verso' => '',
                    'dica' => null,
                    'duplicado_de' => $idExistente,
                ],
                [
                    'tipo' => 'certo_errado',
                    'papel' => 'armadilha',
                    'letra' => 'C',
                    'frente' => 'Afirmativa nova não duplicada.',
                    'resposta' => 'Errado',
                    'verso' => 'Explicação nova.',
                    'dica' => null,
                    'duplicado_de' => null,
                ],
            ];
        });

        $service = app(OndeErroCartoes::class);
        $this->assertSame(1, $service->gerarParaQuestao($q1));
        $this->assertSame(1, $service->gerarParaQuestao($q2));

        $this->assertCount(1, $existentesRecebidos);
        $this->assertSame('Afirmativa original já existente.', $existentesRecebidos[0]['frente']);
        $this->assertSame(2, DB::table('study_flashcards')->count());
        $this->assertSame(1, DB::table('study_flashcards')->where('material_questao_id', $q2->id)->count());
        $this->assertNotNull($q2->fresh()->cards_gerados_em);
    }

    public function test_falha_do_gemini_nao_cria_cards_nem_preenche_cards_gerados_em(): void
    {
        $q = $this->criarQuestao();
        $this->registrarErro($q, 'A');

        $this->fakeGemini(fn () => null);

        $res = app(OndeErroCartoes::class)->gerarPendentes($this->capitulo->id);

        $this->assertSame(['criados' => 0, 'questoes' => 0, 'falhas' => 1, 'ocupadas' => 0], $res);
        $this->assertSame(0, DB::table('study_flashcards')->count());
        $this->assertNull($q->fresh()->cards_gerados_em);
    }

    public function test_refazer_preserva_card_com_review_e_substitui_o_que_nao_tem(): void
    {
        $q = $this->criarQuestao();
        $this->registrarErro($q, 'A');

        $rodada = 0;
        $this->fakeGemini(function () use (&$rodada) {
            $rodada++;
            if ($rodada === 1) {
                return [
                    [
                        'tipo' => 'basico',
                        'papel' => 'nucleo',
                        'letra' => null,
                        'frente' => 'Card 1 que será revisado',
                        'resposta' => 'Resposta 1',
                        'verso' => 'Verso 1',
                        'dica' => null,
                        'duplicado_de' => null,
                    ],
                    [
                        'tipo' => 'certo_errado',
                        'papel' => 'armadilha',
                        'letra' => 'A',
                        'frente' => 'Card 2 sem review',
                        'resposta' => 'Errado',
                        'verso' => 'Verso 2',
                        'dica' => null,
                        'duplicado_de' => null,
                    ],
                ];
            }

            return [
                [
                    'tipo' => 'certo_errado',
                    'papel' => 'armadilha',
                    'letra' => 'A',
                    'frente' => 'Card novo após refazer',
                    'resposta' => 'Errado',
                    'verso' => 'Verso novo',
                    'dica' => null,
                    'duplicado_de' => null,
                ],
            ];
        });

        $this->artisan('concursos:onde-erro', [
            '--capitulo' => $this->capitulo->id,
            '--pausa' => 0,
        ])->assertSuccessful();

        $cardRevisado = DB::table('study_flashcards')
            ->where('external_key', "mq:{$q->id}:1")
            ->first();
        $this->assertNotNull($cardRevisado);

        DB::table('study_flashcard_reviews')->insert([
            'user_id' => $this->user->id,
            'card_id' => $cardRevisado->id,
            'rating' => 3,
            'state_before' => 'new',
            'interval_before' => 0,
            'interval_after' => 1,
            'duration_ms' => 2500,
            'reviewed_at' => now(),
        ]);

        $this->artisan('concursos:onde-erro', [
            '--capitulo' => $this->capitulo->id,
            '--refazer' => true,
            '--pausa' => 0,
        ])->assertSuccessful();

        $cards = DB::table('study_flashcards')
            ->where('material_questao_id', $q->id)
            ->orderBy('external_key')
            ->get();

        $this->assertCount(2, $cards);
        $this->assertSame('Card 1 que será revisado', $cards[0]->frente);
        $this->assertSame("mq:{$q->id}:1", $cards[0]->external_key);
        $this->assertSame('Card novo após refazer', $cards[1]->frente);
        $this->assertSame("mq:{$q->id}:2", $cards[1]->external_key);

        $deck = DB::table('study_flashcard_decks')
            ->where('slug', "onde-erro-cap-{$this->capitulo->id}")
            ->first();
        $this->assertSame(2, (int) $deck->cards_count);
    }

    public function test_questao_que_nunca_foi_errada_nao_entra_em_questoes_que_entram(): void
    {
        $qNova = $this->criarQuestao(['resultado_tec' => null]);
        $qCertaTec = $this->criarQuestao(['resultado_tec' => 'certa', 'caixa' => 0]);
        $qCertaApp = $this->criarQuestao(['resultado_tec' => 'certa', 'caixa' => 0]);
        MaterialTentativa::create([
            'questao_id' => $qCertaApp->id,
            'user_id' => $this->user->id,
            'resposta' => 'B',
            'acertou' => true,
            'certeza' => 'sei',
        ]);

        $qErradaTec = $this->criarQuestao(['resultado_tec' => 'errada']);
        $qErradaApp = $this->criarQuestao(['resultado_tec' => 'certa', 'caixa' => 4]);
        $this->registrarErro($qErradaApp, 'A');
        MaterialTentativa::create([
            'questao_id' => $qErradaApp->id,
            'user_id' => $this->user->id,
            'resposta' => 'B',
            'acertou' => true,
            'certeza' => 'sei',
        ]);

        $entram = app(OndeErroCartoes::class)->questoesQueEntram($this->capitulo->id);
        $ids = $entram->pluck('id')->all();

        $this->assertNotContains($qNova->id, $ids);
        $this->assertNotContains($qCertaTec->id, $ids);
        $this->assertNotContains($qCertaApp->id, $ids);
        $this->assertContains($qErradaTec->id, $ids);
        $this->assertContains($qErradaApp->id, $ids);
    }

    public function test_rodar_duas_vezes_sem_refazer_nao_duplica(): void
    {
        $q = $this->criarQuestao();
        $this->registrarErro($q, 'A');

        $chamadas = 0;
        $this->fakeGemini(function () use (&$chamadas) {
            $chamadas++;

            return [
                [
                    'tipo' => 'certo_errado',
                    'papel' => 'armadilha',
                    'letra' => 'A',
                    'frente' => 'Afirmativa única.',
                    'resposta' => 'Errado',
                    'verso' => 'Explicação.',
                    'dica' => null,
                    'duplicado_de' => null,
                ],
            ];
        });

        $this->artisan('concursos:onde-erro', [
            '--capitulo' => $this->capitulo->id,
            '--pausa' => 0,
        ])->assertSuccessful();

        $this->artisan('concursos:onde-erro', [
            '--capitulo' => $this->capitulo->id,
            '--pausa' => 0,
        ])->assertSuccessful();

        $this->assertSame(1, $chamadas);
        $this->assertSame(1, DB::table('study_flashcards')->count());
    }

    public function test_dry_run_lista_questoes_sem_chamar_gemini(): void
    {
        $q = $this->criarQuestao(['enunciado' => 'Enunciado para dry-run.']);
        $this->registrarErro($q, 'A');

        $chamadas = 0;
        $this->fakeGemini(function () use (&$chamadas) {
            $chamadas++;

            return [];
        });

        $this->artisan('concursos:onde-erro', [
            '--capitulo' => $this->capitulo->id,
            '--dry-run' => true,
        ])
            ->expectsOutputToContain('Enunciado para dry-run.')
            ->expectsOutputToContain('Dry-run: 1 questão(ões)')
            ->assertSuccessful();

        $this->assertSame(0, $chamadas);
        $this->assertNull($q->fresh()->cards_gerados_em);
    }

    // ------------------------------------------------------------------ aba "Onde erro" (rotas)

    private function cardFalso(string $frente = 'Afirmativa', string $papel = 'armadilha'): array
    {
        return ['tipo' => 'certo_errado', 'papel' => $papel, 'letra' => null, 'frente' => $frente, 'resposta' => 'Errado', 'verso' => 'Porque.', 'dica' => null, 'duplicado_de' => null];
    }

    public function test_aba_lista_cards_e_pendentes(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso('Um'), $this->cardFalso('Dois', 'nucleo')]);
        $q1 = $this->criarQuestao();
        $this->registrarErro($q1);
        $q2 = $this->criarQuestao();
        $this->registrarErro($q2);
        app(OndeErroCartoes::class)->gerarParaQuestao($q1->fresh());

        $r = $this->actingAs($this->user)->getJson(route('concursos.material.onde-erro', $this->capitulo))->assertOk();
        $r->assertJson(['questoes' => 2, 'pendentes' => 1, 'total' => 2, 'hoje' => 2]);
        $this->assertSame(['Um', 'Dois'], array_column($r->json('cards'), 'frente'));
        $this->assertSame($q1->id, $r->json('cards.0.questao_id'));
    }

    public function test_gerar_pela_aba_processa_pendentes(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso()]);
        foreach (range(1, 2) as $_) {
            $this->registrarErro($this->criarQuestao());
        }

        $this->actingAs($this->user)->postJson(route('concursos.material.onde-erro.gerar', $this->capitulo))
            ->assertOk()
            ->assertJson(['resultado' => ['criados' => 2, 'questoes' => 2, 'falhas' => 0], 'pendentes' => 0, 'total' => 2]);
    }

    public function test_editar_e_excluir_card(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso(), $this->cardFalso('Outro', 'nucleo')]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        app(OndeErroCartoes::class)->gerarParaQuestao($q->fresh());
        [$a, $b] = DB::table('study_flashcards')->orderBy('id')->pluck('id')->all();

        $this->actingAs($this->user)->patchJson(route('concursos.material.onde-erro.card', $a), [
            'frente' => ' Pergunta nova ', 'resposta' => 'lei ordinária', 'verso' => 'Explicação', 'dica' => '',
        ])->assertOk()->assertJson(['card' => ['frente' => 'Pergunta nova', 'tipo' => 'basico', 'dica' => null]]);

        $this->actingAs($this->user)->deleteJson(route('concursos.material.onde-erro.card.destroy', $b))->assertOk();
        $this->assertSame([$a], DB::table('study_flashcards')->pluck('id')->all());
        $this->assertSame(1, (int) DB::table('study_flashcard_decks')->value('cards_count'));
    }

    public function test_outro_aluno_nao_ve_nem_edita(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso()]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        app(OndeErroCartoes::class)->gerarParaQuestao($q->fresh());
        $card = DB::table('study_flashcards')->value('id');
        $outro = User::factory()->create();

        $this->actingAs($outro)->getJson(route('concursos.material.onde-erro', $this->capitulo))->assertNotFound();
        $this->actingAs($outro)->postJson(route('concursos.material.onde-erro.gerar', $this->capitulo))->assertNotFound();
        $this->actingAs($outro)->patchJson(route('concursos.material.onde-erro.card', $card), ['frente' => 'x', 'resposta' => 'x', 'verso' => 'x'])->assertNotFound();
        $this->actingAs($outro)->deleteJson(route('concursos.material.onde-erro.card.destroy', $card))->assertNotFound();
    }

    public function test_capitulo_mostra_a_aba_com_a_contagem(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso(), $this->cardFalso('Dois', 'nucleo')]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        app(OndeErroCartoes::class)->gerarParaQuestao($q->fresh());

        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()
            ->assertSee('data-aba="onde-erro"', false)
            ->assertSee('data-onde-erro-conta', false);
    }

    // ------------------------------------------------------------------ etapa 3: automação, filtro, impressão

    protected function tearDown(): void
    {
        OndeErroCartoes::$lancador = null;
        parent::tearDown();
    }

    public function test_errar_no_app_dispara_geracao_em_segundo_plano(): void
    {
        config(['services.gemini.key' => 'teste']);
        $lancados = [];
        OndeErroCartoes::$lancador = function (array $ids) use (&$lancados) { $lancados[] = $ids; };
        $q = $this->criarQuestao();
        $semCap = $this->criarQuestao(['capitulo_id' => null]);

        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => 'B'])->assertOk();
        $this->assertSame([], $lancados, 'acertou: nada a gerar');

        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => 'A'])->assertOk();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $semCap), ['resposta' => 'A'])->assertOk();
        $this->assertSame([[$q->id]], $lancados, 'só a questão com capítulo e sem cards');

        $q->forceFill(['cards_gerados_em' => now()])->save();
        $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => 'A'])->assertOk();
        $this->assertCount(1, $lancados, 'já tem cards: não gera de novo');
    }

    public function test_comando_com_ids_gera_so_as_pendentes_que_ja_erraram(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso()]);
        $a = $this->criarQuestao();
        $this->registrarErro($a);
        $nuncaErrou = $this->criarQuestao();
        $jaTem = $this->criarQuestao(['cards_gerados_em' => now()]);
        $this->registrarErro($jaTem);

        $this->artisan('concursos:onde-erro', ['--ids' => "{$a->id},{$nuncaErrou->id},{$jaTem->id}", '--pausa' => 0])->assertSuccessful();

        $this->assertSame([$a->id], DB::table('study_flashcards')->pluck('material_questao_id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_questao_travada_conta_como_ocupada(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso()]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        $trava = \Illuminate\Support\Facades\Cache::lock("onde-erro-questao-{$q->id}", 60);
        $trava->get();

        $r = app(OndeErroCartoes::class)->gerarPendentes($this->capitulo->id);
        $trava->release();

        $this->assertSame(['criados' => 0, 'questoes' => 0, 'falhas' => 0, 'ocupadas' => 1], $r);
        $this->assertNull($q->fresh()->cards_gerados_em);
    }

    public function test_fila_de_flashcards_filtra_onde_erro_e_traz_o_papel(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso('Um', 'armadilha')]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        app(OndeErroCartoes::class)->gerarParaQuestao($q->fresh());

        $r = $this->actingAs($this->user)->getJson(route('concursos.flashcards.queue', ['origem' => 'onde_erro']))->assertOk();
        $this->assertSame(1, $r->json('count'));
        $this->assertSame(['armadilha', $q->id, 'onde_erro'], [$r->json('cards.0.papel'), $r->json('cards.0.questao_id'), $r->json('cards.0.origem')]);
    }

    public function test_impressao_inclui_os_cards_so_quando_pedido(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso('Frente do **card** impresso')]);
        $q = $this->criarQuestao();
        $this->registrarErro($q);
        app(OndeErroCartoes::class)->gerarParaQuestao($q->fresh());

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $this->material))
            ->assertOk()->assertDontSee('Frente do card impresso')->assertSee('Incluir os cards do Onde erro');
        $this->actingAs($this->user)->get(route('concursos.material.imprimir', [$this->material, 'onde_erro' => 1]))
            ->assertOk()->assertSee('Frente do card impresso');
    }

    // ------------------------------------------------------------------ vínculo diário → teoria

    private function teoria(string $titulo, string $assunto, int $ordem = 10): MaterialCapitulo
    {
        $texto = str_repeat("{$assunto} é tratado aqui com regras e exceções. ", 40);

        return MaterialCapitulo::create([
            'material_id' => $this->material->id, 'chave' => 't' . $ordem, 'titulo' => $titulo, 'ordem' => $ordem,
            'texto' => $texto,
            'conteudo' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $texto]]]]],
        ]);
    }

    public function test_sugere_o_capitulo_do_diario_para_a_teoria_certa(): void
    {
        $simples = $this->teoria('Simples Nacional', 'O Simples Nacional da microempresa pela LC 123/2006', 10);
        $this->teoria('Imunidades', 'A imunidade recíproca e dos templos', 11);
        $diario = MaterialCapitulo::create(['material_id' => $this->material->id, 'chave' => 'd1', 'titulo' => 'Da Definição de Microempresa (arts. 3º da LC nº 123/2006)', 'ordem' => 50]);
        $this->criarQuestao(['capitulo_id' => $diario->id]);

        $c = $this->actingAs($this->user)->getJson(route('concursos.material.onde-erro.vinculos', $simples))->assertOk()->json('candidatos');
        $doDiario = collect($c)->firstWhere('id', $diario->id);
        $this->assertTrue($doDiario['sugerido']);
        $this->assertSame([$diario->id], collect($c)->where('sugerido', true)->pluck('id')->all());

        // Para a teoria de Imunidades, o mesmo capítulo não é sugerido (a melhor teoria dele é Simples).
        $imun = MaterialCapitulo::where('titulo', 'Imunidades')->first();
        $c2 = $this->actingAs($this->user)->getJson(route('concursos.material.onde-erro.vinculos', $imun))->assertOk()->json('candidatos');
        $this->assertFalse(collect($c2)->firstWhere('id', $diario->id)['sugerido']);
    }

    public function test_aba_da_teoria_junta_os_vinculados_e_treina_todos(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso('Do diário')]);
        $teoria = $this->teoria('Princípios', 'Os princípios tributários', 10);
        $q = $this->criarQuestao(); // no capítulo do diário (setUp)
        $this->registrarErro($q);

        $r = $this->actingAs($this->user)->putJson(route('concursos.material.onde-erro.vincular', $teoria), ['ids' => [$this->capitulo->id]])->assertOk();
        $r->assertJson(['questoes' => 1, 'pendentes' => 1, 'vinculados' => [['id' => $this->capitulo->id]]]);
        $this->assertSame($teoria->id, $this->capitulo->fresh()->teoria_id);

        $r = $this->actingAs($this->user)->postJson(route('concursos.material.onde-erro.gerar', $teoria))->assertOk();
        $r->assertJson(['resultado' => ['criados' => 1], 'total' => 1, 'pendentes' => 0]);
        $this->assertSame('Princípios Tributários', $r->json('cards.0.capitulo'));

        $fila = $this->actingAs($this->user)->getJson(route('concursos.flashcards.queue', ['deck_ids' => implode(',', $r->json('deck_ids'))]))->assertOk();
        $this->assertSame(['Do diário'], array_column($fila->json('cards'), 'frente'));

        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$this->material, $teoria]))
            ->assertOk()->assertSee('data-aba="onde-erro"', false);

        // desvincular
        $this->actingAs($this->user)->putJson(route('concursos.material.onde-erro.vincular', $teoria), ['ids' => []])->assertOk()->assertJson(['total' => 0]);
        $this->assertNull($this->capitulo->fresh()->teoria_id);
    }

    public function test_vinculo_ignora_capitulo_de_outro_livro_e_de_outro_aluno(): void
    {
        $teoria = $this->teoria('Princípios', 'Os princípios tributários', 10);
        $outroLivro = Material::create(['user_id' => $this->user->id, 'slug' => 'outro', 'titulo' => 'Outro']);
        $alheio = MaterialCapitulo::create(['material_id' => $outroLivro->id, 'chave' => 'x', 'titulo' => 'Alheio', 'ordem' => 1]);

        $this->actingAs($this->user)->putJson(route('concursos.material.onde-erro.vincular', $teoria), ['ids' => [$alheio->id, $teoria->id]])->assertOk();
        $this->assertNull($alheio->fresh()->teoria_id);
        $this->assertNull($teoria->fresh()->teoria_id);

        $this->actingAs(User::factory()->create())->putJson(route('concursos.material.onde-erro.vincular', $teoria), ['ids' => []])->assertNotFound();
        $this->actingAs(User::factory()->create())->getJson(route('concursos.material.onde-erro.vinculos', $teoria))->assertNotFound();
    }

    public function test_vinculo_de_outro_livro_aparece_na_aba_e_sobrevive_ao_seletor(): void
    {
        $this->fakeGemini(fn () => [$this->cardFalso('De outro livro')]);
        $teoria = $this->teoria('Princípios', 'Os princípios tributários', 10);
        $outroLivro = Material::create(['user_id' => $this->user->id, 'slug' => 'outro', 'titulo' => 'Outro']);
        $deFora = MaterialCapitulo::create(['material_id' => $outroLivro->id, 'chave' => 'x', 'titulo' => 'Caderno de fora', 'ordem' => 1, 'teoria_id' => $teoria->id]);
        $this->registrarErro($this->criarQuestao(['material_id' => $outroLivro->id, 'capitulo_id' => $deFora->id]));

        $r = $this->actingAs($this->user)->postJson(route('concursos.material.onde-erro.gerar', $teoria))->assertOk();
        $r->assertJson(['total' => 1, 'vinculados' => [['id' => $deFora->id]]]);
        $this->assertSame('Caderno de fora', $r->json('cards.0.capitulo'));

        // salvar o seletor (que só lista o mesmo livro) não desfaz o vínculo de fora
        $this->criarQuestao(); // o capítulo do diário (setUp) passa a ser candidato
        $this->actingAs($this->user)->putJson(route('concursos.material.onde-erro.vincular', $teoria), ['ids' => [$this->capitulo->id]])->assertOk();
        $this->assertSame($teoria->id, $deFora->fresh()->teoria_id);
        $this->assertSame($teoria->id, $this->capitulo->fresh()->teoria_id);
    }
}
