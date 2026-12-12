<?php

namespace Tests\Feature;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialLacuna;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\MaterialSecao;
use App\Models\User;
use App\Services\Concursos\Livro\ConversorLivro;
use App\Services\Concursos\Livro\Documento;
use App\Services\Concursos\Livro\TeoriaPorNome;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

/** Capítulo solto de questões (assunto fora da árvore do TEC) liga à teoria de mesmo nome. Conteúdo inventado. */
class ConcursosTeoriaPorNomeTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true]);
        $this->setUpBancoConcursos();
    }

    private function teoria(Material $m, string $titulo): MaterialCapitulo
    {
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Texto inventado.']]]]];

        return MaterialCapitulo::create(['material_id' => $m->id, 'chave' => 'b-' . uniqid(), 'titulo' => $titulo, 'ordem' => 1, 'conteudo' => $doc, 'texto' => 'Texto inventado.']);
    }

    private function questao(Material $m, array $dados): MaterialQuestao
    {
        $secao = MaterialSecao::firstOrCreate(['material_id' => $m->id, 'chave' => 's01'], ['titulo' => 'Seção', 'ordem' => 1]);

        return MaterialQuestao::create($dados + ['material_id' => $m->id, 'secao_id' => $secao->id, 'ordem' => 0, 'tipo' => 'ME']);
    }

    private function material(): Material
    {
        return Material::create(['user_id' => User::factory()->create()->id, 'slug' => 'ctb', 'titulo' => 'Contabilidade Inventada']);
    }

    public function test_normaliza_tirando_o_codigo_da_norma(): void
    {
        $n = TeoriaPorNome::normalizar('Instrumentos Financeiros');
        $this->assertSame($n, TeoriaPorNome::normalizar('CPC 48 - Instrumentos Financeiros'));
        $this->assertSame($n, TeoriaPorNome::normalizar('7. CPC 48 – instrumentos financeiros'));
        $this->assertSame(TeoriaPorNome::normalizar('Estoques'), TeoriaPorNome::normalizar('NBC TG 16 (R2) - Estoques'));
        $this->assertNotSame($n, TeoriaPorNome::normalizar('Instrumentos Patrimoniais'));
        $this->assertSame('investimentos-2-fase', TeoriaPorNome::normalizar('Investimentos 2 - Fase'));
    }

    public function test_capitulo_solto_do_tec_nasce_ligado_a_teoria_e_a_lacuna_vai_para_ela(): void
    {
        $m = $this->material();
        $teoria = $this->teoria($m, 'CPC 48 - Instrumentos Financeiros');

        $cap = app(ConversorLivro::class)->capituloDoAssunto($m, 'Instrumentos Financeiros');
        $this->assertNotSame($teoria->id, $cap->id);
        $this->assertSame($teoria->id, (int) $cap->teoria_id);

        $q = $this->questao($m, ['capitulo_id' => $cap->id, 'chave' => 'x1', 'enunciado' => 'Q inventada', 'gabarito' => 'A']);
        $this->assertSame($teoria->id, MaterialLacuna::teoriaDa($q));
    }

    public function test_capitulo_so_de_questoes_sem_teoria_de_mesmo_nome_nao_recebe_a_teoria(): void
    {
        $m = $this->material();
        $this->teoria($m, 'Outro assunto');
        $cap = MaterialCapitulo::create(['material_id' => $m->id, 'chave' => 't-solto', 'titulo' => 'Assunto solto', 'ordem' => 2, 'conteudo' => Documento::vazio(), 'texto' => '']);
        $q = $this->questao($m, ['capitulo_id' => $cap->id, 'chave' => 'x2', 'enunciado' => 'Q inventada', 'gabarito' => 'A']);

        $this->assertNull(MaterialLacuna::teoriaDa($q)); // "sem resumo vinculado": o agente não escreve aí

        $semTeoria = Material::create(['user_id' => $m->user_id, 'slug' => 'aud', 'titulo' => 'Auditoria Inventada']);
        $cap2 = MaterialCapitulo::create(['material_id' => $semTeoria->id, 'chave' => 't-a', 'titulo' => 'A', 'ordem' => 1, 'conteudo' => Documento::vazio(), 'texto' => '']);
        $q2 = $this->questao($semTeoria, ['capitulo_id' => $cap2->id, 'chave' => 'x3', 'enunciado' => 'Q', 'gabarito' => 'A']);
        $this->assertSame($cap2->id, MaterialLacuna::teoriaDa($q2)); // livro só de questões continua como antes
    }
}
