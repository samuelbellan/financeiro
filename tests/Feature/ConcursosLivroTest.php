<?php

namespace Tests\Feature;

use App\Models\Concursos\Assunto;
use App\Models\Concursos\Disciplina;
use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialAnotacao;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialPonto;
use App\Models\Concursos\MaterialQuestao;
use App\Models\User;
use App\Services\Concursos\MaterialImportador;
use App\Services\Concursos\MaterialQuestoesImportador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

/** Livro de resumo: capítulos por assunto, editor, notas, imagens. Conteúdo inventado (repositório público). */
class ConcursosLivroTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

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
            'concursos.leis.catalogo' => ['li' => ['sigla' => 'LI', 'nome' => 'Lei Inventada', 'path' => 'li.md']],
        ]);
        Http::fake(['leis.test/*' => Http::response("# Lei Inventada\n\n**Art. 1º** Texto inventado.\n\n**Art. 2º** Outro texto.")]);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($dir));
    }

    /** Material com duas seções; questões com assunto do TEC (uma na árvore, uma fora). */
    private function material(?int $userId = null): Material
    {
        $userId ??= $this->user->id;
        $disc = Disciplina::firstOrCreate(['nome' => 'Contabilidade Inventada']);
        $raiz = Assunto::firstOrCreate(['disciplina_id' => $disc->id, 'nome' => 'Ativo']);
        Assunto::firstOrCreate(['disciplina_id' => $disc->id, 'nome' => 'Estoques'], ['parent_id' => $raiz->id]);

        $material = app(MaterialImportador::class)->importar([
            'slug' => 'ctb', 'titulo' => 'Contabilidade Inventada', 'disciplina' => 'Contabilidade Inventada',
            'secoes' => [
                ['chave' => 'c01', 'titulo' => 'C01 · Estoques', 'intro' => 'Padrão: **custo médio**.', 'pontos' => [
                    ['chave' => 'p1', 'titulo' => 'PEPS vs média', 'armadilha' => 'A banca troca.', 'regra' => "Linhas:\n- PEPS sobe o lucro\n- média suaviza", 'base_legal' => '[[li 2]]', 'questoes' => ['900001']],
                ]],
                ['chave' => 'c02', 'titulo' => 'C02 · Diversos', 'pontos' => [
                    ['chave' => 'p2', 'titulo' => 'Ponto sem questão', 'regra' => "| A | B |\n|---|---|\n| 1 | 2 |"],
                ]],
            ],
        ], $userId)['material'];

        app(MaterialQuestoesImportador::class)->importar([
            'material' => 'ctb',
            'secoes' => [
                ['secao' => 'c01', 'questoes' => [
                    ['chave' => 'q900001', 'id' => '900001', 'tipo' => 'CE', 'assunto' => 'Estoques, Ativo', 'enunciado' => 'Item inventado sobre estoques.', 'alternativas' => [], 'gabarito' => 'C'],
                ]],
                ['secao' => 'c02', 'questoes' => [
                    ['chave' => 'q900002', 'id' => '900002', 'tipo' => 'ME', 'comentario' => "No TEC você marcou A.\n\nAssunto: Tema Fora da Árvore", 'enunciado' => 'Questão inventada dois.',
                        'alternativas' => [['letra' => 'A', 'texto' => 'um'], ['letra' => 'B', 'texto' => 'dois']], 'gabarito' => 'B'],
                ]],
            ],
        ], $userId);

        return $material;
    }

    private function abrir(Material $material)
    {
        return $this->actingAs($this->user)->get(route('concursos.material.show', $material))->assertOk();
    }

    public function test_abrir_o_livro_monta_capitulos_pela_arvore_de_assuntos(): void
    {
        $material = $this->material();
        $this->abrir($material)->assertSee('Ativo')->assertSee('Estoques')->assertSee('Tema Fora da Árvore');

        $ativo = MaterialCapitulo::where('chave', 'a' . Assunto::where('nome', 'Ativo')->value('id'))->firstOrFail();
        $estoques = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();
        $this->assertSame($ativo->id, $estoques->parent_id);

        // A questão e o ponto dela vão para o capítulo do assunto; o ponto sem questão fica no da seção.
        $this->assertSame($estoques->id, MaterialQuestao::where('chave', 'q900001')->value('capitulo_id'));
        $this->assertSame('Estoques, Ativo', MaterialQuestao::where('chave', 'q900001')->value('assunto'));
        $this->assertSame($estoques->id, MaterialPonto::where('chave', 'p1')->value('capitulo_id'));
        $secao2 = MaterialCapitulo::where('titulo', 'C02 · Diversos')->firstOrFail();
        $this->assertSame($secao2->id, MaterialPonto::where('chave', 'p2')->value('capitulo_id'));
        $this->assertSame('Tema Fora da Árvore', MaterialQuestao::where('chave', 'q900002')->first()->capitulo->titulo);

        // O ponto virou bloco com caixas (lista e tabela do Markdown viram nós do editor).
        $doc = $estoques->conteudo;
        $ponto = collect($doc['content'])->firstWhere('type', 'pontoErro');
        $this->assertSame('PEPS vs média', $ponto['attrs']['titulo']);
        $this->assertSame(['pegadinha', 'regra', 'base'], array_column(array_column(array_filter($ponto['content'], fn ($n) => $n['type'] === 'caixa'), 'attrs'), 'tipo'));
        $this->assertStringContainsString('"bulletList"', json_encode($doc));
        $this->assertStringContainsString('"table"', json_encode($secao2->conteudo));

        // Rodar de novo (ou abrir de novo) não duplica nada.
        $total = MaterialCapitulo::count();
        $this->artisan('concursos:material-livro', ['material' => 'ctb'])->assertSuccessful();
        $this->abrir($material);
        $this->assertSame($total, MaterialCapitulo::count());
        $this->assertSame(1, substr_count(json_encode($estoques->fresh()->conteudo), '"pontoErro"'));
    }

    public function test_estante_mostra_fila_de_hoje_e_situacao_calculada_pelas_questoes(): void
    {
        $material = $this->material();
        $this->abrir($material); // monta os capítulos

        // Erradas do caderno entram na caixa 1, vencidas hoje: o cartão da matéria (aba Revisões) oferece revisar.
        $this->actingAs($this->user)->get(route('concursos.revisoes'))->assertOk()
            ->assertSeeInOrder(['Últimos cadernos adicionados', 'Últimos cadernos feitos', 'Desempenho por matéria', 'Matérias', 'Contabilidade Inventada', 'Esta semana'])
            ->assertDontSee('Para revisar hoje')->assertDontSee('Pontos de atenção')
            ->assertSee('2 ainda erro')
            ->assertSee(route('concursos.material.refazer', [$material, 'situacao' => 'fila', 'iniciar' => 1]));
        $this->abrir($material)->assertSee('Revisar questões (2 hoje)');

        // Acertou as duas no app: saem de "ainda erro" (caixa 2, volta em 7 dias) e a fila de hoje esvazia.
        foreach (MaterialQuestao::all() as $q) {
            $this->actingAs($this->user)->postJson(route('concursos.material.questoes.responder', $q), ['resposta' => $q->gabarito, 'certeza' => 'sei'])
                ->assertOk()->assertJson(['acertou' => true]);
            $this->assertSame(2, $q->fresh()->caixa);
            $this->assertSame('revisando', $q->fresh()->load('ultimaTentativa')->estado());
        }
        $this->actingAs($this->user)->get(route('concursos.revisoes'))->assertDontSee('2 para hoje')->assertSee('2 revisando')->assertSee('Refeitas no app');
    }

    public function test_capitulo_mostra_texto_links_de_lei_e_questoes(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $estoques = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();

        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $estoques]))
            ->assertOk()
            ->assertSee('PEPS vs média')
            ->assertSee('>LI, art. 2</a>', false)
            ->assertSee('Refazer as que ainda erro')
            ->assertSee('livro-dados', false);

        $outro = Material::create(['user_id' => $this->user->id, 'slug' => 'x', 'titulo' => 'Outro']);
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$outro, $estoques]))->assertNotFound();
    }

    public function test_salvar_limpa_o_documento_e_cuida_dos_pontos_e_notas(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();
        $p1 = MaterialPonto::where('chave', 'p1')->firstOrFail();
        MaterialAnotacao::create(['capitulo_id' => $cap->id, 'marca' => 'velha', 'nota' => 'sai junto com o grifo']);

        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 9], 'content' => [['type' => 'text', 'text' => 'Resumo']]],
            ['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Grifado', 'marks' => [['type' => 'grifo', 'attrs' => ['cor' => 'verde', 'id' => 'n1']], ['type' => 'link', 'attrs' => ['href' => 'javascript:alert(1)']]]],
                ['type' => 'text', 'text' => ' meio '],
                ['type' => 'text', 'text' => '<script>alert(1)</script>'],
                ['type' => 'lei', 'attrs' => ['ref' => 'li 1']],
            ]],
            ['type' => 'iframe', 'attrs' => ['src' => 'https://mal.test']],
            ['type' => 'image', 'attrs' => ['src' => 'https://mal.test/x.png']],
            ['type' => 'pontoErro', 'attrs' => ['pontoId' => $p1->id, 'titulo' => 'PEPS (título novo)'], 'content' => [['type' => 'paragraph']]],
            ['type' => 'pontoErro', 'attrs' => ['pontoId' => 999999, 'titulo' => 'Colado de outro livro'], 'content' => []],
        ]];

        $r = $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();
        $novoId = $r->json('mapa.999999');
        $this->assertNotNull($novoId);

        $salvo = $cap->fresh()->conteudo;
        $json = json_encode($salvo);
        $this->assertSame(4, $salvo['content'][0]['attrs']['level']);
        $this->assertStringNotContainsString('javascript', $json);
        $this->assertStringNotContainsString('iframe', $json);
        $this->assertStringNotContainsString('mal.test', $json);
        $this->assertStringContainsString('"pontoId":' . $novoId, $json);
        $this->assertSame('PEPS (título novo)', $p1->fresh()->titulo);
        $this->assertSame($cap->id, MaterialPonto::find($novoId)->capitulo_id);
        $this->assertStringContainsString('Grifado', $cap->fresh()->texto);
        $this->assertSame(' meio ', $salvo['content'][1]['content'][1]['text']); // espaços entre trechos ficam
        $this->assertFalse(MaterialAnotacao::where('marca', 'velha')->exists());

        // A página escapa o texto do aluno.
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))
            ->assertOk()->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        // Ponto que saiu do texto é apagado.
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]]])->assertOk();
        $this->assertNull($p1->fresh());
        $this->assertNull(MaterialQuestao::where('chave', 'q900001')->value('ponto_id'));
    }

    public function test_aula_em_pdf_vira_aba_de_apoio_e_abre_nela_quando_nao_tem_resumo(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();
        $anexo = \App\Models\Concursos\MaterialAnexo::create(['material_id' => $material->id, 'nome' => 'aula.pdf', 'caminho' => 'concursos/pdfs/x.pdf', 'mime' => 'application/pdf', 'tamanho' => 1]);
        $url = route('concursos.material.capitulo', [$material, $cap]);

        // Sem PDF: nada de abas.
        $this->actingAs($this->user)->get($url)->assertOk()->assertDontSee('data-aba="pdf"', false);

        // Com PDF e resumo de verdade: abas, aberto no resumo.
        $texto = str_repeat('palavra ', 60);
        $cap->update(['pdf_anexo_id' => $anexo->id, 'texto' => $texto, 'conteudo' => ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $texto]]]]]]);
        $this->actingAs($this->user)->get($url)->assertOk()
            ->assertSee('data-aba="pdf"', false)
            ->assertSee('id="aba-resumo" data-aba="resumo" aria-controls="painel-resumo" aria-selected="true"', false)
            ->assertDontSee('livro-pagina  aba-pdf', false)
            ->assertSee('data-pdf="' . route('concursos.material.anexos.show', $anexo->id) . '"', false);

        // Só o PDF (resumo vazio): abre direto na aba do PDF.
        $cap->update(['texto' => '', 'conteudo' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]]]);
        $this->actingAs($this->user)->get($url)->assertOk()
            ->assertSee('id="aba-pdf" data-aba="pdf" aria-controls="painel-pdf" aria-selected="true"', false);

        // Dois PDFs no mesmo capítulo: uma aba só, com os dois em ordem.
        $outro = \App\Models\Concursos\MaterialAnexo::create(['material_id' => $material->id, 'nome' => 'Guia Price.pdf', 'caminho' => 'concursos/pdfs/y.pdf', 'mime' => 'application/pdf', 'tamanho' => 1]);
        $cap->update(['pdf_extras' => [$outro->id]]);
        $this->actingAs($this->user)->get($url)->assertOk()
            ->assertSee('PDFs (2)')
            ->assertSeeInOrder([
                'data-pdf="' . route('concursos.material.anexos.show', $anexo->id) . '"',
                '<h2>aula</h2>',
                'data-pdf="' . route('concursos.material.anexos.show', $outro->id) . '"',
                '<h2>Guia Price</h2>',
            ], false);
    }

    public function test_imagem_guarda_a_largura_escolhida(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();

        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'image', 'attrs' => ['src' => '/concursos/material/anexos/5', 'alt' => 'a', 'width' => 312.6, 'height' => 200]],
            ['type' => 'image', 'attrs' => ['src' => '/concursos/material/anexos/6', 'width' => 99999]],
            ['type' => 'image', 'attrs' => ['src' => '/concursos/material/anexos/7', 'width' => 'x']],
        ]];
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();

        $salvo = $cap->fresh()->conteudo['content'];
        $this->assertSame(313, $salvo[0]['attrs']['width']);
        $this->assertArrayNotHasKey('height', $salvo[0]['attrs']); // altura segue a proporção
        $this->assertSame(2000, $salvo[1]['attrs']['width']);
        $this->assertArrayNotHasKey('width', $salvo[2]['attrs']);

        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))
            ->assertOk()->assertSee('width="313"', false);
    }

    public function test_formatacao_cor_tamanho_alinhamento_colunas_e_imagem_ao_lado(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();
        $col = fn (string $t) => ['type' => 'coluna', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $t]]]]];

        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'attrs' => ['alinhar' => 'centro'], 'content' => [
                ['type' => 'text', 'text' => 'Vermelho', 'marks' => [['type' => 'corTexto', 'attrs' => ['cor' => 'vermelho']], ['type' => 'tamanhoTexto', 'attrs' => ['tam' => 'grande']]]],
                ['type' => 'text', 'text' => ' ruim', 'marks' => [['type' => 'corTexto', 'attrs' => ['cor' => 'red;x:y']], ['type' => 'tamanhoTexto', 'attrs' => ['tam' => '99px']]]],
            ]],
            ['type' => 'heading', 'attrs' => ['level' => 2, 'alinhar' => 'meio'], 'content' => [['type' => 'text', 'text' => 'T']]],
            ['type' => 'colunas', 'content' => [$col('A'), ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'solto']]], $col('B'), $col('C'), $col('D'), $col('E')]],
            ['type' => 'colunas', 'content' => [$col('sozinha')]],
            $col('fora'),
            ['type' => 'caixa', 'attrs' => ['tipo' => 'dica'], 'content' => [['type' => 'paragraph']]],
            ['type' => 'image', 'attrs' => ['src' => '/concursos/material/anexos/5', 'alinhar' => 'esquerda']],
            ['type' => 'image', 'attrs' => ['src' => '/concursos/material/anexos/6', 'alinhar' => 'cima']],
        ]];
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();

        $c = $cap->fresh()->conteudo['content'];
        $this->assertSame(['alinhar' => 'centro'], $c[0]['attrs']);
        $this->assertCount(2, $c[0]['content'][0]['marks']);
        $this->assertArrayNotHasKey('marks', $c[0]['content'][1]); // cor e tamanho inválidos saem
        $this->assertArrayNotHasKey('alinhar', $c[1]['attrs']);
        // Colunas: bloco solto entra na anterior; a 5ª vai para a 4ª.
        $this->assertSame('colunas', $c[2]['type']);
        $this->assertCount(4, $c[2]['content']);
        $this->assertCount(2, $c[2]['content'][0]['content']);
        $this->assertCount(2, $c[2]['content'][3]['content']);
        // Uma coluna só e coluna fora de "colunas" viram parágrafos soltos.
        $this->assertSame(['paragraph', 'paragraph', 'caixa'], [$c[3]['type'], $c[4]['type'], $c[5]['type']]);
        $this->assertSame('dica', $c[5]['attrs']['tipo']);
        $this->assertSame('esquerda', $c[6]['attrs']['alinhar']);
        $this->assertArrayNotHasKey('alinhar', $c[7]['attrs']);

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $material))->assertOk()
            ->assertSee('<p class="al-centro"><span class="tam-grande"><span class="cor-texto vermelho">Vermelho</span></span>', false)
            ->assertSee('<div class="colunas" data-colunas="4"><div class="coluna">', false)
            ->assertSee('<figure class="img-esquerda">', false)
            ->assertSee('Dica');
    }

    public function test_rascunho_a_mao_e_limpo_salvo_e_desenhado(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();

        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'rascunho', 'attrs' => ['altura' => 99999, 'tracos' => [
                ['c' => 'azul', 'p' => [10.04, 20, 0.5, 30, 40.55, 0.8]],
                ['c' => '"><script>', 'p' => [1, 2, 0.5, 'x', 3, 0.5]], // ponto inválido: traço descartado
                ['c' => 'marca', 's' => 1, 'p' => [5000, -900, 3]],    // coordenadas presas aos limites
                ['c' => 'preto', 'p' => [1, 2]],                      // sem ponto completo
            ]], 'content' => [['type' => 'paragraph']]],
        ]];
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();

        $r = $cap->fresh()->conteudo['content'][0];
        $this->assertSame('rascunho', $r['type']);
        $this->assertArrayNotHasKey('content', $r);
        $this->assertSame(6000, $r['attrs']['altura']);
        $this->assertCount(2, $r['attrs']['tracos']);
        $this->assertEquals(['c' => 'azul', 'p' => [10.0, 20.0, 0.5, 30.0, 40.6, 0.8]], $r['attrs']['tracos'][0]);
        $this->assertEquals(['c' => 'marca', 'p' => [1050.0, -50.0, 1.0], 's' => 1], $r['attrs']['tracos'][1]);

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $material))
            ->assertOk()->assertSee('viewBox="0 0 1000 6000"', false)->assertSee('M10 20 L30 40.6', false)->assertDontSee('"><script>', false);
    }

    public function test_tinta_a_mao_por_cima_do_bloco_e_limpa_salva_e_desenhada(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();

        $doc = ['type' => 'doc', 'content' => [
            ['type' => 'paragraph', 'attrs' => ['tinta' => [
                ['c' => 'vermelho', 'p' => [-300, 12.04, 0.5, 1200, 30, 0.7]], // margens valem
                ['c' => 'azul', 'p' => [9000, -9000, 0.5]],                   // preso aos limites
                'lixo',
            ]], 'content' => [['type' => 'text', 'text' => 'Simples Nacional']]],
            ['type' => 'paragraph', 'attrs' => ['tinta' => []], 'content' => [['type' => 'text', 'text' => 'Sem tinta']]],
            ['type' => 'horizontalRule', 'attrs' => ['tinta' => [['c' => 'preto', 'p' => [1, 2, 0.5]]]]],
            ['type' => 'rascunho', 'attrs' => ['tinta' => [['c' => 'preto', 'p' => [1, 2, 0.5]]]]], // rascunho não leva
        ]];
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();

        $c = $cap->fresh()->conteudo['content'];
        $this->assertEquals([
            ['c' => 'vermelho', 'p' => [-300.0, 12.0, 0.5, 1200.0, 30.0, 0.7]],
            ['c' => 'azul', 'p' => [1600.0, -600.0, 0.5]],
        ], $c[0]['attrs']['tinta']);
        $this->assertArrayNotHasKey('attrs', $c[1]);
        $this->assertArrayHasKey('tinta', $c[2]['attrs']);
        $this->assertArrayNotHasKey('tinta', $c[3]['attrs']);

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $material))->assertOk()
            ->assertSee('<p data-tinta><svg class="tinta-bloco" viewBox="0 0 1000 1000"', false)
            ->assertSee('M-300 12 L1200 30', false)
            ->assertSee('<div data-tinta><hr><svg', false);
    }

    public function test_nota_num_ponto_do_texto_e_limpa_e_some_quando_vazia(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();

        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Função de governo'],
            ['type' => 'notaPonto', 'attrs' => ['id' => 'nabc12', 'texto' => "Cai muito!\r\nVer <b>STF</b>", 'tracos' => [['c' => 'azul', 'p' => [1, 2, 0.5]]], 'altura' => 9]],
            ['type' => 'notaPonto', 'attrs' => ['id' => '"><x', 'texto' => 'só tinta não', 'tracos' => []]],
            ['type' => 'notaPonto', 'attrs' => ['id' => 'nvazia', 'texto' => '  ', 'tracos' => []]],
            ['type' => 'text', 'text' => ': decisões políticas.'],
        ]]]];
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk();

        $p = $cap->fresh()->conteudo['content'][0]['content'];
        $this->assertCount(4, $p); // a vazia saiu
        $this->assertEquals(['id' => 'nabc12', 'texto' => "Cai muito!\nVer <b>STF</b>", 'tracos' => [['c' => 'azul', 'p' => [1.0, 2.0, 0.5]]], 'altura' => 160], $p[1]['attrs']);
        $this->assertMatchesRegularExpression('/^n[0-9a-f]{10}$/', $p[2]['attrs']['id']); // id inválido trocado
        $this->assertStringContainsString('(nota: Cai muito!', $cap->fresh()->texto);

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $material))
            ->assertOk()->assertSee('class="nota-ponto-imp"', false)->assertDontSee('<b>STF</b>', false);
    }

    public function test_outro_aparelho_ve_a_tinta_nova_sem_recarregar(): void
    {
        $material = $this->material();
        $this->abrir($material);
        $cap = MaterialCapitulo::where('titulo', 'Estoques')->firstOrFail();
        $url = route('concursos.material.capitulos.atual', $cap);

        $v1 = $this->actingAs($this->user)->getJson($url)->assertOk()->assertJsonStructure(['versao', 'doc', 'anotacoes'])->json('versao');
        $this->actingAs($this->user)->getJson($url . '?versao=' . $v1)->assertOk()->assertExactJson(['versao' => $v1]);

        // O tablet grava um traço: a versão muda e quem consulta recebe o documento com a tinta.
        $doc = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'attrs' => ['tinta' => [['c' => 'azul', 'p' => [10, 20, 0.5]]]],
            'content' => [['type' => 'text', 'text' => 'Simples Nacional']]]]];
        $v2 = $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $cap), ['conteudo' => $doc])->assertOk()->json('versao');
        $this->assertNotSame($v1, $v2);
        $r = $this->actingAs($this->user)->getJson($url . '?versao=' . $v1)->assertOk();
        $this->assertSame($v2, $r->json('versao'));
        $this->assertSame('azul', $r->json('doc.content.0.attrs.tinta.0.c'));

        // Capítulo de outro aluno não é exposto.
        $alheio = MaterialCapitulo::create(['material_id' => $this->material(User::factory()->create()->id)->id, 'titulo' => 'Alheio']);
        $this->actingAs($this->user)->getJson(route('concursos.material.capitulos.atual', $alheio))->assertNotFound();
    }

    public function test_capitulos_criar_renomear_ordenar_e_apagar(): void
    {
        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'livre', 'titulo' => 'Livro Livre']);
        $this->abrir($material)->assertSee('ainda não tem capítulos');

        $a = $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.store', $material), ['titulo' => 'Capítulo A'])->assertOk()->json('id');
        $b = $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.store', $material), ['titulo' => 'Capítulo B', 'parent_id' => $a])->assertOk()->json('id');
        $this->actingAs($this->user)->patchJson(route('concursos.material.capitulos.update', $b), ['titulo' => 'B renomeado'])->assertOk();
        $this->assertSame(['B renomeado', $a], [MaterialCapitulo::find($b)->titulo, MaterialCapitulo::find($b)->parent_id]);

        // B sobe para a raiz e vai antes de A.
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.ordem', $material), ['itens' => [
            ['id' => $b, 'parent_id' => null, 'ordem' => 1], ['id' => $a, 'parent_id' => null, 'ordem' => 2],
        ]])->assertOk();
        $this->assertNull(MaterialCapitulo::find($b)->parent_id);

        // Ciclo (A dentro de B e B dentro de A) é recusado.
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.ordem', $material), ['itens' => [
            ['id' => $a, 'parent_id' => $b, 'ordem' => 1], ['id' => $b, 'parent_id' => $a, 'ordem' => 1],
        ]])->assertStatus(422);

        // Capítulo de outro aluno não entra na ordem nem é apagado.
        $alheio = MaterialCapitulo::create(['material_id' => $this->material(User::factory()->create()->id)->id, 'titulo' => 'Alheio']);
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.ordem', $material), ['itens' => [['id' => $alheio->id, 'parent_id' => null, 'ordem' => 1]]])->assertStatus(422);
        $this->actingAs($this->user)->deleteJson(route('concursos.material.capitulos.destroy', $alheio))->assertNotFound();
        $this->actingAs($this->user)->putJson(route('concursos.material.capitulos.conteudo', $alheio), ['conteudo' => ['type' => 'doc']])->assertNotFound();

        $this->actingAs($this->user)->deleteJson(route('concursos.material.capitulos.destroy', $a))->assertOk();
        $this->assertNull(MaterialCapitulo::find($a));
    }

    public function test_notas_na_margem(): void
    {
        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'n', 'titulo' => 'Notas']);
        $cap = MaterialCapitulo::create(['material_id' => $material->id, 'titulo' => 'Cap']);

        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.anotacoes', $cap), ['marca' => 'n1', 'cor' => 'azul', 'trecho' => 'trecho', 'nota' => 'Minha nota'])
            ->assertOk()->assertJson(['marca' => 'n1', 'cor' => 'azul', 'nota' => 'Minha nota']);
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.anotacoes', $cap), ['marca' => 'n1', 'nota' => 'Editada'])->assertOk();
        $this->assertSame(['Editada'], MaterialAnotacao::pluck('nota')->all());
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.anotacoes', $cap), ['marca' => 'N 1!', 'nota' => 'x'])->assertUnprocessable();
        $this->actingAs($this->user)->postJson(route('concursos.material.capitulos.anotacoes', $cap), ['marca' => 'n1', 'nota' => ''])->assertOk()->assertJson(['apagada' => true]);
        $this->assertSame(0, MaterialAnotacao::count());
    }

    public function test_imagem_enviada_so_o_dono_ve(): void
    {
        Storage::fake('local');
        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'i', 'titulo' => 'Imagens']);

        $src = $this->actingAs($this->user)->post(route('concursos.material.anexos.store', $material), ['arquivo' => UploadedFile::fake()->image('esquema.png', 40, 40)], ['Accept' => 'application/json'])
            ->assertOk()->json('src');
        $this->assertMatchesRegularExpression('#^/concursos/material/anexos/\d+$#', $src);
        $this->actingAs($this->user)->get($src)->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->actingAs($this->user)->post(route('concursos.material.anexos.store', $material), ['arquivo' => UploadedFile::fake()->create('x.html', 1, 'text/html')], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->actingAs(User::factory()->create())->get($src)->assertNotFound();
    }

    public function test_minhas_anotacoes_do_capitulo_sao_limpas_salvas_e_so_do_dono(): void
    {
        Storage::fake('local');
        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'mn', 'titulo' => 'Matemática Inventada']);
        $cap = $material->capitulos()->create(['titulo' => 'Sistemas de Amortização', 'ordem' => 1]);
        $url = route('concursos.material.capitulos.minhas-notas', $cap);

        // A aba aparece em todo capítulo, mesmo sem PDF.
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))->assertOk()
            ->assertSee('data-aba="notas"', false)->assertSee('id="painel-notas"', false);

        $img = $this->actingAs($this->user)->post(route('concursos.material.anexos.store', $material), ['arquivo' => UploadedFile::fake()->image('sac.png', 40, 30)], ['Accept' => 'application/json'])
            ->assertOk()->json('id');
        $outro = Material::create(['user_id' => $this->user->id, 'slug' => 'ou', 'titulo' => 'Outro']);
        $alheia = \App\Models\Concursos\MaterialAnexo::create(['material_id' => $outro->id, 'nome' => 'x.png', 'caminho' => 'x.png', 'mime' => 'image/png', 'tamanho' => 1]);

        $this->actingAs($this->user)->putJson($url, ['notas' => [
            'papel' => 'quadriculado', 'altura' => 50,
            'tracos' => [['c' => 'azul', 'p' => [10, 20, 0.5, 30, 40, 0.5], 'w' => 3], ['c' => 'roxo', 'p' => [1, 2, 3, 4, 5, 6]]],
            'textos' => [['id' => 'n1', 'x' => 40, 'y' => 72, 'w' => 500, 't' => "SAC: amortização constante\r\n", 'c' => 'vermelho', 'g' => 3], ['id' => 'n2', 'x' => 0, 'y' => 0, 'w' => 100, 't' => '   ']],
            'imagens' => [['id' => 'i1', 'a' => $img, 'x' => 40, 'y' => 200, 'w' => 400, 'r' => 0.75], ['id' => 'i2', 'a' => $alheia->id, 'x' => 0, 'y' => 0, 'w' => 100, 'r' => 1]],
            'audios' => [],
        ]])->assertOk()->assertJsonStructure(['salvo']);

        $notas = $cap->fresh()->minhas_notas['folhas'][0]; // formato antigo: vai para a primeira folha
        $this->assertSame('Anotações', $notas['titulo']);
        $this->assertSame('quadriculado', $notas['papel']);
        $this->assertSame(900, $notas['altura']);
        $this->assertSame(['azul', 'preto'], array_column($notas['tracos'], 'c'));
        $this->assertSame(3, $notas['tracos'][0]['w']);
        $this->assertEquals([['id' => 'n1', 'x' => 40, 'y' => 72, 'w' => 500, 't' => 'SAC: amortização constante', 'c' => 'vermelho', 'g' => 3]], $notas['textos']);
        $this->assertSame([$img], array_column($notas['imagens'], 'a')); // a imagem de outro livro sai

        // A página leva as anotações para a aba (e marca a aba).
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))->assertOk()
            ->assertSee('SAC: amortiza', false)->assertDontSee('data-notas-marca hidden', false);

        // Texto colado com formatação: fica o negrito, a lista e a tabela; estilo e script saem.
        $this->actingAs($this->user)->putJson($url, ['notas' => ['textos' => [['id' => 'n3', 'x' => 40, 'y' => 0, 'w' => 900, 't' => 'IVA',
            'h' => '<p style="color:red"><strong class="x">IVA</strong> indireto<script>alert(1)</script></p><ul><li onclick="x()">Item</li></ul><table><tr><td>a</td></tr></table>']]]])->assertOk();
        $this->assertSame('<p><strong>IVA</strong> indireto</p><ul><li>Item</li></ul><table><tr><td>a</td></tr></table>', $cap->fresh()->minhas_notas['folhas'][0]['textos'][0]['h']);

        // Folha vazia: continua existindo (com o título), sem marcar a aba.
        $this->actingAs($this->user)->putJson($url, ['notas' => null])->assertOk()->assertJson(['tem' => false]);
        $this->assertSame([], $cap->fresh()->minhas_notas['folhas'][0]['textos']);

        // Outro usuário não mexe.
        $this->actingAs(User::factory()->create())->putJson($url, ['notas' => ['textos' => [['t' => 'invasão']]]])->assertNotFound();
    }

    public function test_minhas_anotacoes_tem_folhas_com_titulo_e_sincronizam_entre_aparelhos(): void
    {
        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'fo', 'titulo' => 'Matemática Financeira']);
        $cap = $material->capitulos()->create(['titulo' => 'Sistemas de Amortização', 'ordem' => 1]);
        $url = route('concursos.material.capitulos.minhas-notas', $cap);
        $novas = route('concursos.material.capitulos.minhas-notas.novas', $cap);
        $pc = ['X-Aparelho' => 'pc'];
        $tablet = ['X-Aparelho' => 'tablet'];

        // PC cria "SAC" com texto e "PRICE" vazia (a folha vazia fica, pelo título).
        $sac = $this->actingAs($this->user)->putJson($url, ['folha' => ['id' => 'sac', 'titulo' => '  SAC  ', 'textos' => [['id' => 't1', 'x' => 40, 'y' => 0, 'w' => 500, 't' => 'Amortização constante']]], 'base_em' => 0], $pc)
            ->assertOk()->assertJson(['tem' => true])->json('em');
        $price = $this->actingAs($this->user)->putJson($url, ['folha' => ['id' => 'price', 'titulo' => 'PRICE'], 'base_em' => 0], $pc)
            ->assertOk()->assertJsonPath('lista.1.titulo', 'PRICE')->json('em');
        $this->assertGreaterThan($sac, $price);

        // O tablet busca: vê as duas folhas; depois disso, nada novo.
        $r = $this->actingAs($this->user)->getJson($novas . '?desde=0', $tablet)->assertOk();
        $this->assertSame(['SAC', 'PRICE'], array_column($r->json('lista'), 'titulo'));
        $this->assertSame('pc', $r->json('folhas.0.ap'));
        $this->actingAs($this->user)->getJson($novas . '?desde=' . $price, $tablet)->assertOk()->assertJson(['nada' => true]);

        // O tablet escreve em PRICE; o PC recebe só ela.
        $this->actingAs($this->user)->putJson($url, ['folha' => ['id' => 'price', 'titulo' => 'PRICE', 'tracos' => [['c' => 'azul', 'p' => [10, 20, 0.5, 30, 40, 0.5]]]], 'base_em' => $price], $tablet)->assertOk();
        $r = $this->actingAs($this->user)->getJson($novas . '?desde=' . $price, $pc)->assertOk();
        $this->assertSame(['price'], array_column($r->json('folhas'), 'id'));
        $this->assertSame('tablet', $r->json('folhas.0.ap'));

        // O PC, ainda na versão antiga de PRICE, tenta gravar: recusa com a versão atual para juntar.
        $this->actingAs($this->user)->putJson($url, ['folha' => ['id' => 'price', 'titulo' => 'PRICE', 'textos' => [['id' => 'x', 'x' => 0, 'y' => 0, 'w' => 100, 't' => 'PMT']]], 'base_em' => $price], $pc)
            ->assertStatus(409)->assertJsonPath('folha.tracos.0.c', 'azul');

        // A página leva as folhas; apagar uma folha tira só ela.
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))->assertOk()->assertSee('Amortiza', false)->assertSee('PRICE', false);
        $this->actingAs($this->user)->putJson($url, ['apagar' => 'sac'], $pc)->assertOk();
        $this->assertSame(['price'], array_column($cap->fresh()->minhas_notas['folhas'], 'id'));

        // Outro usuário não lê.
        $this->actingAs(User::factory()->create())->getJson($novas . '?desde=0')->assertNotFound();
    }

    public function test_citacao_busca_impressao_e_lei_aponta_o_capitulo(): void
    {
        $material = $this->material();
        $this->abrir($material);

        $this->actingAs($this->user)->getJson(route('concursos.material.citacao', ['ref' => 'li 2, I']))
            ->assertOk()->assertJson(['rotulo' => 'LI, art. 2, I', 'juris' => false]);
        $this->actingAs($this->user)->getJson(route('concursos.material.citacao', ['ref' => 'zz 1']))->assertNotFound();
        // Forma curta, sem digitar o §: o número logo depois do artigo é o parágrafo.
        foreach (['li 2 1 a' => 'LI, art. 2, §1º, a', 'li 2 pu' => 'LI, art. 2, parágrafo único', 'li 2 10 III b' => 'LI, art. 2, §10, III, b', 'li 2 II a' => 'LI, art. 2, II, a', 'li 2, II, "a"' => 'LI, art. 2, II, "a"'] as $ref => $rotulo) {
            $this->actingAs($this->user)->getJson(route('concursos.material.citacao', ['ref' => $ref]))->assertOk()->assertJson(['rotulo' => $rotulo]);
        }

        $this->actingAs($this->user)->getJson(route('concursos.material.buscar', [$material, 'q' => 'peps lucro']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.titulo', 'Estoques');
        $this->actingAs($this->user)->getJson(route('concursos.material.questoes', [$material, 'q' => '900002']))
            ->assertOk()->assertJsonPath('0.tec', '900002');

        $this->actingAs($this->user)->get(route('concursos.material.imprimir', $material))
            ->assertOk()->assertSee('PEPS vs média')->assertSee('Tema Fora da Árvore');

        $cap = MaterialCapitulo::where('titulo', 'Estoques')->first();
        $p1 = MaterialPonto::where('chave', 'p1')->first();
        $this->actingAs($this->user)->get(route('concursos.leis.show', 'li'))
            ->assertOk()->assertSee(route('concursos.material.capitulo', [$material, $cap]) . '#ponto-' . $p1->id, false);

        $this->actingAs(User::factory()->create())->get(route('concursos.material.imprimir', $material))->assertNotFound();
    }

    public function test_tempo_medio_de_leitura_no_capitulo_e_na_capa(): void
    {
        $doc = app(\App\Services\Concursos\Livro\Documento::class);
        $this->assertSame(0, $doc->tempoLeitura($doc::vazio()));
        $this->assertSame('1 min', $doc::formatarDuracao(1));
        $this->assertSame('1h', $doc::formatarDuracao(60));
        $this->assertSame('1h 25min', $doc::formatarDuracao(85));

        $material = Material::create(['user_id' => $this->user->id, 'slug' => 'tempo', 'titulo' => 'Direito Constitucional']);
        $texto600 = trim(str_repeat('palavra ', 600)); // 600 palavras → 3 min (200 ppm)
        $cap = MaterialCapitulo::create([
            'material_id' => $material->id,
            'titulo' => 'Poder Executivo',
            'conteudo' => ['type' => 'doc', 'content' => [
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $texto600]]],
                ['type' => 'pontoErro', 'attrs' => ['pontoId' => 1, 'titulo' => 'Ignorado'], 'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => trim(str_repeat('extra ', 400))]]],
                ]],
            ]],
            'texto' => $texto600,
        ]);

        // Capítulo de teoria ignora pontoErro no cálculo (600 palavras = 3 min).
        $this->actingAs($this->user)->get(route('concursos.material.capitulo', [$material, $cap]))
            ->assertOk()
            ->assertSee('3 min de leitura');

        // Capa mostra o tempo do capítulo no sumário e o total do livro.
        $this->abrir($material)
            ->assertSee('Tempo médio de leitura: 3 min')
            ->assertSee('>3 min</span>', false);
    }
}
