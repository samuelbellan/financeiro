<?php

namespace Tests\Feature;

use App\Models\Concursos\Disciplina;
use App\Models\Concursos\GlossarioTermo;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialRodada;
use App\Models\Concursos\MaterialSecao;
use App\Models\Concursos\MaterialTentativa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

class ConcursosGlossarioTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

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
        $disciplina = Disciplina::create(['nome' => 'TI']);
        $this->material = Material::create(['user_id' => $this->user->id, 'disciplina_id' => $disciplina->id, 'slug' => 'tinfo-teste', 'titulo' => 'Tecnologia da Informação']);
        $this->secao = MaterialSecao::create(['material_id' => $this->material->id, 'chave' => 's01', 'titulo' => 'Seção 1', 'ordem' => 1]);
    }

    private function questao(string $assunto, array $cadernos = [], array $attrs = []): MaterialQuestao
    {
        $n = $this->seq++;

        return MaterialQuestao::create(array_merge([
            'material_id' => $this->material->id,
            'secao_id' => $this->secao->id,
            'chave' => "q{$n}",
            'id_externo' => (string) (500 + $n),
            'tipo' => 'CE',
            'enunciado' => "Enunciado {$n}.",
            'alternativas' => [['letra' => 'C', 'texto' => 'Certo'], ['letra' => 'E', 'texto' => 'Errado']],
            'gabarito' => 'C',
            'assunto' => $assunto,
            'cadernos_tec' => $cadernos,
            'ordem' => $n,
        ], $attrs));
    }

    private function responder(MaterialQuestao $q, bool $acertou): void
    {
        MaterialTentativa::create(['questao_id' => $q->id, 'user_id' => $this->user->id, 'resposta' => $acertou ? 'C' : 'E', 'acertou' => $acertou, 'certeza' => 'acho']);
    }

    public function test_cria_termo_ligado_a_questao_e_herda_o_assunto(): void
    {
        $q = $this->questao('PLN');

        $this->actingAs($this->user)
            ->postJson(route('concursos.glossario.criar', $this->material), ['sigla' => 'NLTK', 'definicao' => 'Biblioteca Python de PLN', 'questao_id' => $q->id])
            ->assertCreated()
            ->assertJsonPath('termo.termo', 'NLTK')
            ->assertJsonPath('termo.assunto', 'PLN');

        $this->actingAs($this->user)->getJson(route('concursos.glossario.questao', $q))
            ->assertOk()
            ->assertJsonPath('assunto', 'PLN')
            ->assertJsonPath('termos.0.desta', true);

        $this->actingAs($this->user)->get(route('concursos.glossario.index', $this->material))
            ->assertOk()->assertSee('NLTK')->assertSee('Biblioteca Python de PLN');
    }

    public function test_exige_termo_ou_sigla_e_protege_de_outro_usuario(): void
    {
        $this->actingAs($this->user)->postJson(route('concursos.glossario.criar', $this->material), ['definicao' => 'x'])->assertUnprocessable();

        $termo = GlossarioTermo::create(['user_id' => $this->user->id, 'material_id' => $this->material->id, 'termo' => 'Stemming']);
        $outro = User::factory()->create();
        $this->actingAs($outro)->putJson(route('concursos.glossario.salvar', [$this->material, $termo]), ['termo' => 'X'])->assertNotFound();
        $this->actingAs($outro)->get(route('concursos.glossario.index', $this->material))->assertNotFound();

        $this->actingAs($this->user)->putJson(route('concursos.glossario.salvar', [$this->material, $termo]), ['termo' => 'Stemming', 'serve_para' => 'reduzir ao radical'])
            ->assertOk()->assertJsonPath('termo.serve_para', 'reduzir ao radical');
        $this->actingAs($this->user)->deleteJson(route('concursos.glossario.apagar', [$this->material, $termo]))->assertOk();
        $this->assertDatabaseCount('glossario_termos', 0, 'concursos_pgsql');
    }

    public function test_revisar_erros_poe_os_do_caderno_primeiro_e_depois_o_mesmo_assunto(): void
    {
        $cad = fn (bool $errou) => [['id' => '777', 'nome' => 'C19. TINFO', 'data' => '2026-12-04', 'errou' => $errou, 'feita' => true]];
        $outroAssuntoAindaErro = $this->questao('PLN');           // fora do caderno, mesmo assunto, ainda erro
        $this->responder($outroAssuntoAindaErro, false);
        $jaAcertei = $this->questao('PLN');                        // mesmo assunto, mas já acertei → fica de fora
        $this->responder($jaAcertei, false);
        $this->responder($jaAcertei, true);
        $outroTema = $this->questao('SQL', [], ['resultado_tec' => 'errada']); // assunto diferente → fora
        $errTec = $this->questao('PLN', $cad(true));               // errou no TEC
        $certa = $this->questao('PLN', $cad(false));               // acertou → fora
        $errApp = $this->questao('PLN', $cad(false));              // errou no app
        $this->responder($errApp, false);

        $resp = $this->actingAs($this->user)->get(route('concursos.material.revisar-erros', [$this->material, '777']));

        $rodada = MaterialRodada::sole();
        $resp->assertRedirect(route('concursos.material.rodada', [$this->material, $rodada]));
        $this->assertSame([$errTec->id, $errApp->id, $outroAssuntoAindaErro->id], array_map('intval', $rodada->questoes));
        $this->assertSame('montada', $rodada->tipo);

        // Clicar de novo volta para a mesma rodada.
        $this->actingAs($this->user)->get(route('concursos.material.revisar-erros', [$this->material, '777']));
        $this->assertSame(1, MaterialRodada::count());
    }
}
