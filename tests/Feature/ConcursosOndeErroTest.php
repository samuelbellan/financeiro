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

        $this->assertSame(['criados' => 0, 'questoes' => 0, 'falhas' => 1], $res);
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
}
