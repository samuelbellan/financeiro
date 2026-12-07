<?php

namespace Tests\Feature;

use App\Models\Concursos\Disciplina;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

class ConcursosOQueCaiTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private User $user;

    private Material $material;

    private MaterialCapitulo $capitulo;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create();
        $disciplina = Disciplina::create(['nome' => 'Auditoria']);
        $this->material = Material::create([
            'user_id' => $this->user->id, 'disciplina_id' => $disciplina->id,
            'slug' => 'aud-teste', 'titulo' => 'Auditoria',
        ]);
        $this->capitulo = MaterialCapitulo::create([
            'material_id' => $this->material->id, 'chave' => 'c01', 'titulo' => 'Estimativas Contábeis', 'ordem' => 1,
        ]);
    }

    private function arquivoJson(string $fonte, string $titulo, int $total): string
    {
        $arquivo = tempnam(sys_get_temp_dir(), 'oqc').'.json';
        file_put_contents($arquivo, json_encode([
            'material' => 'aud-teste', 'fonte' => $fonte, 'fonte_titulo' => "Fonte {$fonte}",
            'partes' => [[
                'capitulo' => 'Estimativas Contábeis', 'titulo' => $titulo, 'total' => $total,
                'temas' => [['titulo' => 'Responsabilidade é da administração', 'qtd' => 7, 'regra' => 'É da **administração**.']],
                'pegadinhas' => [['errado' => 'Cabe ao auditor estimar.', 'certo' => 'Cabe à administração.', 'fonte' => 'CESPE 2018']],
            ]],
        ]));

        return $arquivo;
    }

    public function test_importa_e_mostra_a_aba(): void
    {
        $this->artisan('concursos:importar-o-que-cai', ['arquivo' => $this->arquivoJson('a', 'Estimativas', 12)])->assertSuccessful();

        $this->actingAs($this->user)
            ->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()
            ->assertSee('O que realmente cai')
            ->assertSee('Responsabilidade é da administração')
            ->assertSee('7/12')
            ->assertSee('Cai muito')
            ->assertSee('<strong>administração</strong>', false)
            ->assertSee('Cabe ao auditor estimar.');
    }

    public function test_reimportar_troca_so_a_mesma_fonte(): void
    {
        $this->artisan('concursos:importar-o-que-cai', ['arquivo' => $this->arquivoJson('a', 'Primeira', 12)])->assertSuccessful();
        $this->artisan('concursos:importar-o-que-cai', ['arquivo' => $this->arquivoJson('b', 'Segunda', 5)])->assertSuccessful();
        $this->artisan('concursos:importar-o-que-cai', ['arquivo' => $this->arquivoJson('a', 'Primeira revista', 14)])->assertSuccessful();

        $partes = $this->capitulo->fresh()->o_que_cai['partes'];
        $this->assertSame(['Segunda', 'Primeira revista'], array_column($partes, 'titulo'));
    }

    public function test_exemplo_com_chave_vira_botao_que_abre_a_questao(): void
    {
        $secao = $this->material->secoes()->create(['chave' => 's1', 'titulo' => 'S1', 'ordem' => 1]);
        $q = MaterialQuestao::create([
            'material_id' => $this->material->id, 'secao_id' => $secao->id, 'capitulo_id' => $this->capitulo->id, 'chave' => 'estr-01',
            'tipo' => 'CE', 'enunciado' => 'Julgue.', 'gabarito' => 'C', 'ordem' => 1,
        ]);
        $this->capitulo->update(['o_que_cai' => ['partes' => [[
            'titulo' => 'Estimativas', 'total' => 3,
            'temas' => [['titulo' => 'Tema', 'qtd' => 2, 'exemplos' => [
                ['rotulo' => 'FGV/IMBEL 2021', 'chaves' => ['estr-01']],
                ['rotulo' => 'Sem questão', 'chaves' => ['nao-existe']],
                'Texto puro 2010',
            ]]],
        ]]]]);

        $html = $this->actingAs($this->user)
            ->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<button[^>]*data-oqc-questoes="[^"]*ids='.$q->id.'[^"]*"[^>]*>FGV\/IMBEL 2021<\/button>/', $html);
        $this->assertStringContainsString('<span class="etq neutra">Sem questão</span>', $html);
        $this->assertStringContainsString('<span class="etq neutra">Texto puro 2010</span>', $html);
    }

    public function test_capitulo_sem_analise_nao_tem_a_aba(): void
    {
        $this->actingAs($this->user)
            ->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()
            ->assertDontSee('id="aba-cai"', false);
    }
}
