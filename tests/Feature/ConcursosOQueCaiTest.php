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

    public function test_tema_com_questoes_e_exemplo_resolvido(): void
    {
        $secao = $this->material->secoes()->create(['chave' => 's1', 'titulo' => 'S1', 'ordem' => 1]);
        $ids = collect(['q1', 'q2', 'q3'])->map(fn ($c, $i) => MaterialQuestao::create([
            'material_id' => $this->material->id, 'secao_id' => $secao->id, 'capitulo_id' => $this->capitulo->id, 'chave' => $c,
            'tipo' => 'CE', 'enunciado' => 'Julgue.', 'gabarito' => 'C', 'ordem' => $i + 1,
        ])->id);
        $this->capitulo->update(['o_que_cai' => ['partes' => [[
            'titulo' => 'Estimativas', 'total' => 3, 'questoes' => ['q1', 'q2', 'q3', 'sumiu'],
            'temas' => [[
                'titulo' => 'Conta da tabela', 'qtd' => 2, 'questoes' => ['q1', 'q2'],
                'resolvido' => ['chave' => 'q2', 'rotulo' => 'FCC 2025', 'enunciado' => 'Aplicou **100**.', 'passos' => ['Juros: 100 × 1% = 1'], 'resposta' => 'Letra **B**'],
            ]],
        ]]]]);

        $html = $this->actingAs($this->user)
            ->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()->getContent();

        $this->assertStringContainsString('Fazer todas as 3 questões do caderno', $html);
        $this->assertMatchesRegularExpression('/data-oqc-questoes="[^"]*ids='.$ids[0].'%2C'.$ids[1].'&[^"]*"[^>]*>▶ Fazer as 2 questões deste tema/', $html);
        $this->assertStringContainsString('Exemplo resolvido passo a passo', $html);
        $this->assertStringContainsString('Aplicou <strong>100</strong>.', $html);
        $this->assertStringContainsString('<li>Juros: 100 × 1% = 1</li>', $html);
        $this->assertMatchesRegularExpression('/data-oqc-questoes="[^"]*ids='.$ids[1].'&[^"]*"[^>]*>Tentar a questão/', $html);
    }

    public function test_importa_questoes_do_pdf_com_tabela_em_imagem(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $pasta = sys_get_temp_dir().'/oqc-pdf-'.uniqid();
        mkdir("{$pasta}/img", 0777, true);
        file_put_contents("{$pasta}/img/p1_Im9.jpg", 'jpg');
        file_put_contents("{$pasta}/img/p2_Im3.png", 'png');
        file_put_contents("{$pasta}/questoes.json", json_encode(['caderno' => 'CPC 48', 'questoes' => [
            ['num' => 2, 'origem' => '2014 · FCC', 'assunto' => 'CPC 48', 'tipo' => 'ME', 'gabarito' => 'E',
                'enunciado' => "Os valores justos eram:\n[[IMG img/p1_Im9.jpg]]\nQual o saldo?",
                'alternativas' => [['letra' => 'A', 'texto' => '10'], ['letra' => 'B', 'texto' => "DÉBITO CRÉDITO\n[[IMG img/p2_Im3.png]]"],
                    ['letra' => 'C', 'texto' => '30'], ['letra' => 'D', 'texto' => '40'], ['letra' => 'E', 'texto' => '50']]],
            ['num' => 3, 'origem' => '2020 · CESPE', 'tipo' => 'CE', 'gabarito' => 'C', 'enunciado' => 'Julgue.', 'alternativas' => null],
            ['num' => 4, 'origem' => '2020 · CESPE', 'tipo' => 'CE', 'gabarito' => null, 'enunciado' => 'Anulada.', 'alternativas' => null],
        ]]));
        $args = ['arquivo' => "{$pasta}/questoes.json", '--material' => 'aud-teste', '--capitulo' => 'Estimativas Contábeis', '--secao' => 'tcpc', '--prefixo' => 'cpc'];

        $this->artisan('concursos:importar-questoes-pdf', $args)->expectsOutputToContain('2 novas')->assertSuccessful();
        $this->artisan('concursos:importar-questoes-pdf', $args)->expectsOutputToContain('2 já existiam')->assertSuccessful();

        $q = MaterialQuestao::where('chave', 'cpc002')->firstOrFail();
        $this->assertSame($this->capitulo->id, $q->capitulo_id);
        $this->assertSame("Os valores justos eram:\n[tabela]\nQual o saldo?", $q->enunciado);
        $this->assertMatchesRegularExpression('#<img src="/concursos/material/anexos/\d+"#', $q->enunciado_html);
        $this->assertStringContainsString('<img src="/concursos/material/anexos/', $q->alternativas_html['B']);
        $this->assertArrayNotHasKey('A', $q->alternativas_html);
        $this->assertNull(MaterialQuestao::where('chave', 'cpc003')->value('enunciado_html'));
        $this->assertFalse(MaterialQuestao::where('chave', 'cpc004')->exists());
        $this->assertSame(2, \App\Models\Concursos\MaterialAnexo::where('material_id', $this->material->id)->count());
    }

    public function test_capitulo_sem_analise_nao_tem_a_aba(): void
    {
        $this->actingAs($this->user)
            ->get(route('concursos.material.capitulo', [$this->material, $this->capitulo]))
            ->assertOk()
            ->assertDontSee('id="aba-cai"', false);
    }
}
