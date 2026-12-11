<?php

namespace Tests\Feature;

use App\Models\Concursos\Disciplina;
use App\Models\Concursos\GlossarioTermo;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialSecao;
use App\Models\Concursos\MaterialTentativa;
use App\Models\Concursos\RevisaoGuiada;
use App\Models\User;
use App\Services\Concursos\GlossarioGemini;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

class ConcursosRevisaoGuiadaTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private const INSTRUCAO = '<p>Seus erros foram principalmente em <strong>Processamento de Linguagem Natural</strong>.</p><ol>'
        . '<li>Refaça as questões que você errou, começando pelas desse assunto.</li>'
        . '<li>Para cada erro, localize no material teórico o conceito cobrado e leia a explicação completa.</li>'
        . '<li>Monte um glossário com os termos técnicos e as siglas que você ainda não conhecia.</li>'
        . '<li>Confira se as suas anotações colocam lado a lado as tecnologias que você confundiu.</li></ol><p>Fim.</p>';

    private User $user;

    private Material $material;

    private MaterialSecao $secao;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create();
        $d = Disciplina::create(['nome' => 'TI']);
        $this->material = Material::create(['user_id' => $this->user->id, 'disciplina_id' => $d->id, 'slug' => 'tinfo-rg', 'titulo' => 'Tecnologia da Informação']);
        $this->secao = MaterialSecao::create(['material_id' => $this->material->id, 'chave' => 's01', 'titulo' => 'S', 'ordem' => 1]);
    }

    private function questao(string $caderno, bool $errou): MaterialQuestao
    {
        $n = $this->seq++;
        $q = MaterialQuestao::create([
            'material_id' => $this->material->id, 'secao_id' => $this->secao->id, 'chave' => "q{$n}", 'id_externo' => (string) (900 + $n),
            'tipo' => 'CE', 'enunciado' => "Enunciado PLN {$n}.", 'alternativas' => [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']],
            'gabarito' => 'C', 'assunto' => 'Processamento de Linguagem Natural (IA)', 'ordem' => $n,
            'cadernos_tec' => [['id' => $caderno, 'nome' => "Caderno {$caderno}", 'data' => '2026-12-04', 'errou' => false, 'feita' => false]],
        ]);
        MaterialTentativa::create(['questao_id' => $q->id, 'user_id' => $this->user->id, 'resposta' => $errou ? 'E' : 'C', 'acertou' => !$errou, 'certeza' => 'acho', 'motivo_erro' => $errou ? 'confusao' : null]);

        return $q;
    }

    private function metaComReforco(bool $concluido = false): void
    {
        DB::table('study_guruja_metas')->insert(['user_id' => $this->user->id, 'payload' => json_encode(['reforcos' => [[
            'target_activity_id' => 26706017, 'titulo' => '[TI I] Processamento de Linguagem Natural', 'disciplina' => 'Tecnologia da Informação',
            'instrucao' => self::INSTRUCAO, 'concluido' => $concluido, 'questoes_resolvidas' => 3, 'acertos' => 1,
        ]]]), 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_interpreta_os_passos_e_o_tipo_de_cada_um(): void
    {
        $p = RevisaoGuiada::interpretar(self::INSTRUCAO);
        $this->assertSame(['refazer', 'material', 'glossario', 'lado_a_lado'], array_column($p['passos'], 'tipo'));
        $this->assertStringContainsString('Processamento de Linguagem Natural', $p['antes']);
        $this->assertSame('Fim.', $p['depois']);

        $colado = RevisaoGuiada::interpretar("Orientação\n1. Ao refazer, releia e ache as pegadinhas que passaram batido.\n2. Veja se o tempo de prova influenciou.");
        $this->assertSame(['pegadinha', 'tempo'], array_column($colado['passos'], 'tipo'));
    }

    public function test_reforco_da_guruja_vira_revisao_com_materia_e_caderno(): void
    {
        $this->questao('777', true);
        $this->questao('777', true);
        $this->questao('777', false);
        $this->questao('555', true); // outro caderno, 1 questão
        $this->metaComReforco();

        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.index'))
            ->assertOk()->assertSee('[TI I] Processamento de Linguagem Natural');

        $rev = RevisaoGuiada::sole();
        $this->assertSame($this->material->id, $rev->material_id);
        $this->assertSame('777', $rev->caderno_tec);
        $this->assertNull($rev->concluida_em);

        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.show', $rev))
            ->assertOk()
            ->assertSee('Refazer os erros da bateria (2)')
            ->assertSee('com os do mesmo assunto (3)')
            ->assertSee('Enunciado PLN 1.')
            ->assertSee('Meu esquema lado a lado');

        // Sincronizar de novo não duplica.
        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.index'));
        $this->assertSame(1, RevisaoGuiada::count());
    }

    public function test_caderno_pelo_assunto_em_destaque_e_so_os_erros_da_bateria(): void
    {
        // Duas baterias de 3 questões com 1 erro (mesmo placar): vence a dos erros em "Pontuação" (o destaque).
        $mk = function (string $cad, string $assunto, bool $errou, string $data) {
            $n = $this->seq++;

            return MaterialQuestao::create([
                'material_id' => $this->material->id, 'secao_id' => $this->secao->id, 'chave' => "p{$n}", 'tipo' => 'CE', 'enunciado' => "E{$n}",
                'alternativas' => [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']], 'gabarito' => 'C', 'assunto' => $assunto, 'ordem' => $n,
                'resultado_tec' => $errou ? 'errada' : 'certa',
                'cadernos_tec' => [['id' => $cad, 'nome' => "Cad {$cad}", 'data' => $data, 'errou' => $errou, 'feita' => true]],
            ]);
        };
        $velha = [$mk('100', 'Pontuação', true, '2026-10-01'), $mk('100', 'Crase', false, '2026-10-01'), $mk('100', 'Crase', false, '2026-10-01')];
        $nova = [$mk('200', 'Concordância', true, '2026-11-01'), $mk('200', 'Pontuação', false, '2026-11-01'), $mk('200', 'Crase', false, '2026-11-01')];
        $outra = $mk('300', 'Pontuação', true, '2026-09-01'); // mesmo assunto, outro caderno
        $instr = '<p>Seus erros foram principalmente em <strong>Pontuação</strong>.</p><ol><li>Refaça as questões que você errou.</li></ol>';
        $servico = app(\App\Services\Concursos\RevisoesGuiadas::class);
        $this->assertSame('100', $servico->cadernoDo($this->material, 'Ortografia, sintaxe e pontuação', 3, 2, $instr));

        $this->actingAs($this->user)->get(route('concursos.material.revisar-erros', [$this->material, '100', 'so' => 'bateria']));
        $this->assertSame([$velha[0]->id], array_map('intval', \App\Models\Concursos\MaterialRodada::sole()->questoes));
        $this->actingAs($this->user)->get(route('concursos.material.revisar-erros', [$this->material, '100']));
        $this->assertSame([$velha[0]->id, $outra->id], array_map('intval', \App\Models\Concursos\MaterialRodada::latest('id')->first()->questoes));
    }

    public function test_anota_pegadinha_e_lado_a_lado_de_erro_so_do_tec(): void
    {
        $q = MaterialQuestao::create([
            'material_id' => $this->material->id, 'secao_id' => $this->secao->id, 'chave' => 'tec1', 'tipo' => 'CE', 'enunciado' => 'Vírgula antes do e.',
            'alternativas' => [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']], 'gabarito' => 'C', 'assunto' => 'Pontuação', 'ordem' => 99,
            'resultado_tec' => 'errada', 'cadernos_tec' => [['id' => '777', 'nome' => 'C29', 'data' => '2026-11-26', 'errou' => true, 'feita' => true]],
        ]);
        $rev = RevisaoGuiada::create(['user_id' => $this->user->id, 'material_id' => $this->material->id, 'caderno_tec' => '777', 'titulo' => 'C29',
            'instrucao' => '<ol><li>Refaça.</li><li>Ao refazer, identifique a pegadinha.</li><li>Confira se coloca lado a lado.</li></ol>',
            'passos' => RevisaoGuiada::interpretar('<ol><li>Refaça.</li><li>Ao refazer, identifique a pegadinha.</li><li>Confira se coloca lado a lado.</li></ol>')['passos']]);

        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.nota', [$rev, $q->id]), ['pegadinha' => 'sujeitos diferentes'])->assertOk();
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.nota', [$rev, $q->id]), ['achava' => 'nunca vírgula antes do e', 'verdade' => 'pode, com sujeitos diferentes'])->assertOk();
        $this->assertSame(['pegadinha' => 'sujeitos diferentes', 'achava' => 'nunca vírgula antes do e', 'verdade' => 'pode, com sujeitos diferentes'], $rev->fresh()->notas[$q->id]);

        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.show', $rev))->assertOk()
            ->assertSee('Refazer os erros da bateria (1)')
            ->assertSee('O que me pegou')
            ->assertSee('pode, com sujeitos diferentes');

        // Apagar os campos tira a anotação; questão de outra matéria não entra.
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.nota', [$rev, $q->id]), ['pegadinha' => '', 'achava' => '', 'verdade' => ''])->assertOk();
        $this->assertSame([], $rev->fresh()->notas);
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.nota', [$rev, 999999]), ['pegadinha' => 'x'])->assertNotFound();
    }

    public function test_reforco_ja_concluido_na_guruja_entra_como_concluida(): void
    {
        $this->metaComReforco(true);
        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.index'))->assertOk();
        $this->assertNotNull(RevisaoGuiada::sole()->concluida_em);
    }

    public function test_passos_feitos_concluem_a_revisao_e_outro_usuario_nao_ve(): void
    {
        $this->metaComReforco();
        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.index'));
        $rev = RevisaoGuiada::sole();

        foreach ([0, 1, 2] as $i) {
            $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.passo', [$rev, $i]), ['feito' => 1])->assertJsonPath('concluida', false);
        }
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.passo', [$rev, 3]), ['feito' => 1])
            ->assertJsonPath('feitos', 4)->assertJsonPath('concluida', true);
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.passo', [$rev, 3]), ['feito' => 0])->assertJsonPath('concluida', false);

        $outro = User::factory()->create();
        $this->actingAs($outro)->get(route('concursos.revisao-guiada.show', $rev))->assertNotFound();
    }

    public function test_orientacao_colada_vira_revisao(): void
    {
        $this->actingAs($this->user)->post(route('concursos.revisao-guiada.criar'), [
            'titulo' => 'C20', 'material_id' => $this->material->id,
            'instrucao' => "1. Refaça as questões que você errou.\n2. Monte um glossário com as siglas.",
        ])->assertRedirect();
        $this->assertSame(['refazer', 'glossario'], array_column(RevisaoGuiada::sole()->passos, 'tipo'));
    }

    public function test_sugerir_termos_usa_os_erros_e_tira_os_que_ja_tem(): void
    {
        $this->questao('777', true);
        $this->metaComReforco();
        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.index'));
        GlossarioTermo::create(['user_id' => $this->user->id, 'material_id' => $this->material->id, 'termo' => 'Stemming']);
        $this->app->instance(GlossarioGemini::class, new class extends GlossarioGemini
        {
            public function sugerir(Collection $questoes, array $jaTem = []): ?array
            {
                return self::validar(json_encode(['termos' => [
                    ['termo' => 'Stemming', 'definicao' => 'x'],
                    ['termo' => 'Term Frequency-Inverse Document Frequency', 'sigla' => 'TF-IDF', 'definicao' => 'Peso de termo', 'serve_para' => 'ranquear', 'confunde_com' => 'BoW'],
                ]]), $jaTem);
            }
        });

        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.sugerir-termos', RevisaoGuiada::sole()))
            ->assertOk()
            ->assertJsonCount(1, 'termos')
            ->assertJsonPath('termos.0.sigla', 'TF-IDF')
            ->assertJsonPath('termos.0.serve_para', "ranquear\nNão confundir: BoW");

        // Ficam guardadas: a página mostra sem pedir de novo; descartar tira da lista.
        $rev = RevisaoGuiada::sole();
        $this->assertSame('TF-IDF', $rev->sugestoes[0]['sigla']);
        $this->actingAs($this->user)->get(route('concursos.revisao-guiada.show', $rev))->assertOk()->assertSee('Sugerir de novo', false);
        $this->actingAs($this->user)->postJson(route('concursos.revisao-guiada.descartar-sugestao', $rev), ['termo' => 'Term Frequency-Inverse Document Frequency'])
            ->assertJsonPath('restam', 0);
    }

    public function test_numero_no_menu_e_atalhos_no_caderno_e_na_questao(): void
    {
        $q = $this->questao('777', true);
        $this->metaComReforco();

        // Primeira página do módulo: sincroniza pela meta guardada e mostra 1 no menu.
        $this->actingAs($this->user)->get(route('concursos.confusoes.index'))
            ->assertOk()->assertSee('<span class="n-menu" title="1 por fazer">1</span>', false);
        $rev = RevisaoGuiada::sole();

        $this->actingAs($this->user)->get(route('concursos.material.refazer', $this->material))
            ->assertOk()->assertSee(route('concursos.revisao-guiada.show', $rev), false)->assertSee('📋 Revisão guiada (0/4)');

        $this->actingAs($this->user)->getJson(route('concursos.glossario.questao', $q))
            ->assertJsonPath('revisao.url', route('concursos.revisao-guiada.show', $rev))
            ->assertJsonPath('revisao.progresso.total', 4);

        // Concluída no app: some do número.
        $rev->forceFill(['concluida_em' => now()])->save();
        $this->actingAs($this->user)->get(route('concursos.confusoes.index'))->assertOk()->assertDontSee('class="n-menu"', false);
    }

    public function test_termo_com_definicao_vira_flashcard_e_some_ao_apagar(): void
    {
        $r = $this->actingAs($this->user)->postJson(route('concursos.glossario.criar', $this->material), ['termo' => 'Lematização', 'definicao' => 'Volta a palavra ao lema']);
        $id = $r->json('termo.id');
        $card = DB::table('study_flashcards')->where('external_key', "glo:{$id}")->first();
        $this->assertSame('O que é Lematização?', $card->frente);
        $this->assertSame('glossario', DB::table('study_flashcard_decks')->where('id', $card->deck_id)->value('origem'));

        $this->actingAs($this->user)->deleteJson(route('concursos.glossario.apagar', [$this->material, $id]))->assertOk();
        $this->assertSame(0, DB::table('study_flashcards')->where('external_key', "glo:{$id}")->count());
    }
}
