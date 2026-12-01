<?php

namespace Tests\Feature;

use App\Models\Concursos\Material;
use App\Models\Concursos\MaterialCapitulo;
use App\Models\Concursos\MaterialQuestao;
use App\Models\Concursos\Midia;
use App\Models\User;
use App\Services\Concursos\MaterialImportador;
use App\Services\Concursos\MaterialQuestoesImportador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

/** Biblioteca de áudios e vídeos: envio em partes, vínculos, progresso e dono. Conteúdo inventado. */
class ConcursosMidiasTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true, 'concursos.midias.remontar' => false]);
        $this->setUpBancoConcursos();
        $this->user = User::factory()->create();
        Storage::fake('local');
    }

    private function material(?int $userId = null): Material
    {
        $userId ??= $this->user->id;
        $material = app(MaterialImportador::class)->importar([
            'slug' => 'inv', 'titulo' => 'Matéria Inventada', 'disciplina' => 'Disciplina Inventada',
            'secoes' => [['chave' => 'c01', 'titulo' => 'C01 · Tema', 'pontos' => [['chave' => 'p1', 'titulo' => 'Ponto', 'regra' => 'Regra.']]]],
        ], $userId)['material'];
        app(MaterialQuestoesImportador::class)->importar([
            'material' => 'inv',
            'secoes' => [['secao' => 'c01', 'questoes' => [
                ['chave' => 'q1', 'id' => '910001', 'tipo' => 'CE', 'enunciado' => 'Item inventado.', 'alternativas' => [], 'gabarito' => 'C'],
            ]]],
        ], $userId);
        $this->actingAs(User::find($userId))->get(route('concursos.material.show', $material))->assertOk(); // monta os capítulos

        return $material;
    }

    /** Manda o conteúdo em partes, como o navegador faz. */
    private function enviar(string $conteudo, int $tamanhoParte = 4): array
    {
        $id = (string) Str::uuid();
        foreach (str_split($conteudo, $tamanhoParte) as $i => $pedaco) {
            $this->actingAs($this->user)->post(route('concursos.midias.partes'), [
                'upload_id' => $id, 'indice' => $i, 'arquivo' => UploadedFile::fake()->createWithContent('parte', $pedaco),
            ], ['Accept' => 'application/json'])->assertOk();
        }

        return ['upload_id' => $id, 'partes' => count(str_split($conteudo, $tamanhoParte))];
    }

    private function wavFalso(): string
    {
        $dados = str_repeat("\0", 64);

        return 'RIFF' . pack('V', 36 + strlen($dados)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8) . 'data' . pack('V', strlen($dados)) . $dados;
    }

    public function test_gravacao_enviada_em_partes_vira_audio_ligado_ao_capitulo_e_questao(): void
    {
        $material = $this->material();
        $capitulo = MaterialCapitulo::where('material_id', $material->id)->firstOrFail();
        $questao = MaterialQuestao::where('material_id', $material->id)->firstOrFail();
        $wav = $this->wavFalso();

        $r = $this->actingAs($this->user)->postJson(route('concursos.midias.store'), $this->enviar($wav, 20) + [
            'tipo' => 'audio', 'origem' => 'gravacao', 'titulo' => 'Explicando o tema', 'nome' => 'gravacao.wav', 'duracao_seg' => 42,
            'material_id' => $material->id, 'capitulo_id' => $capitulo->id, 'questao_id' => $questao->id,
        ])->assertCreated();

        $midia = Midia::firstOrFail();
        $this->assertSame([$material->id, $capitulo->id, $questao->id], [$midia->material_id, $midia->capitulo_id, $midia->questao_id]);
        $this->assertSame(42, $midia->duracao_seg);
        $this->assertSame($wav, Storage::disk('local')->get($midia->caminho));
        $this->assertSame([], Storage::disk('local')->allFiles('concursos/midias/tmp')); // partes apagadas
        $r->assertJsonPath('midia.questao.rotulo', 'Questão TEC 910001');

        // A biblioteca lista, o filtro por capítulo acha, e o capítulo do resumo mostra o atalho.
        $this->get(route('concursos.midias.audios', ['capitulo' => $capitulo->id]))->assertOk()->assertSee('Explicando o tema');
        $this->get(route('concursos.midias.videos'))->assertOk()->assertDontSee('Explicando o tema');
        $this->get(route('concursos.material.capitulo', [$material, $capitulo]))->assertOk()->assertSee('1 áudio')->assertSee('Gravar áudio deste assunto');

        // O arquivo sai com Range (para pular no tempo).
        $this->get(route('concursos.midias.arquivo', $midia), ['Range' => 'bytes=0-3'])->assertStatus(206);
    }

    public function test_arquivo_que_nao_e_audio_nem_video_e_recusado(): void
    {
        $this->actingAs($this->user)->postJson(route('concursos.midias.store'), $this->enviar('texto qualquer, não é mídia') + [
            'tipo' => 'audio', 'origem' => 'arquivo', 'titulo' => 'Falso', 'nome' => 'x.mp3',
        ])->assertStatus(422);
        $this->assertSame(0, Midia::count());
        $this->assertSame([], Storage::disk('local')->allFiles('concursos/midias/' . $this->user->id));
    }

    public function test_envio_incompleto_e_recusado(): void
    {
        $p = $this->enviar($this->wavFalso(), 20);
        $this->actingAs($this->user)->postJson(route('concursos.midias.store'), ['partes' => $p['partes'] + 1, 'upload_id' => $p['upload_id'],
            'tipo' => 'audio', 'origem' => 'arquivo', 'titulo' => 'X', 'nome' => 'x.wav'])->assertStatus(422);
        $this->assertSame(0, Midia::count());
    }

    public function test_link_do_youtube_vira_video_embutido(): void
    {
        $r = $this->actingAs($this->user)->postJson(route('concursos.midias.store'), [
            'tipo' => 'video', 'origem' => 'link', 'titulo' => 'Aula inventada', 'url' => 'https://youtu.be/abcdefghijk?t=10',
        ])->assertCreated();
        $r->assertJsonPath('midia.youtube', 'abcdefghijk')->assertJsonPath('midia.src', null);
        $this->get(route('concursos.midias.videos'))->assertOk()->assertSee('Aula inventada');
    }

    public function test_progresso_retoma_e_conclui(): void
    {
        $midia = Midia::create(['user_id' => $this->user->id, 'tipo' => 'audio', 'origem' => 'link', 'titulo' => 'A', 'url' => 'https://exemplo.test/a.mp3']);

        $this->actingAs($this->user)->postJson(route('concursos.midias.progresso', $midia), ['posicao' => 95, 'duracao' => 300, 'iniciou' => true])->assertOk();
        $midia->refresh();
        $this->assertSame([95, 300, 1, false], [$midia->posicao_seg, $midia->duracao_seg, $midia->vezes, $midia->concluida]);

        $this->postJson(route('concursos.midias.progresso', $midia), ['posicao' => 300, 'concluida' => true])->assertOk();
        $midia->refresh();
        $this->assertTrue($midia->concluida);
        $this->assertSame(0, $midia->posicao_seg);
    }

    public function test_midia_e_vinculo_de_outro_aluno_ficam_fora(): void
    {
        $outro = User::factory()->create();
        $alheio = $this->material($outro->id);
        $midia = Midia::create(['user_id' => $outro->id, 'tipo' => 'audio', 'origem' => 'link', 'titulo' => 'Do outro', 'url' => 'https://exemplo.test/a.mp3']);

        $this->actingAs($this->user)->get(route('concursos.midias.audios'))->assertOk()->assertDontSee('Do outro');
        $this->patchJson(route('concursos.midias.update', $midia), ['titulo' => 'x'])->assertNotFound();
        $this->deleteJson(route('concursos.midias.destroy', $midia))->assertNotFound();
        $this->get(route('concursos.midias.vinculos', ['material' => $alheio->id]))->assertNotFound();
        $this->postJson(route('concursos.midias.store'), ['tipo' => 'audio', 'origem' => 'link', 'titulo' => 'Meu', 'url' => 'https://exemplo.test/b.mp3', 'material_id' => $alheio->id])
            ->assertStatus(422);
    }

    public function test_editar_vinculo_e_excluir_apaga_o_arquivo(): void
    {
        $material = $this->material();
        $capitulo = MaterialCapitulo::where('material_id', $material->id)->firstOrFail();
        $this->actingAs($this->user)->postJson(route('concursos.midias.store'), $this->enviar($this->wavFalso(), 30) + [
            'tipo' => 'audio', 'origem' => 'arquivo', 'titulo' => 'Aula', 'nome' => 'aula.wav',
        ])->assertCreated();
        $midia = Midia::firstOrFail();

        $this->getJson(route('concursos.midias.vinculos', ['material' => $material->id]))->assertOk()
            ->assertJsonFragment(['titulo' => $capitulo->titulo]);
        $this->patchJson(route('concursos.midias.update', $midia), ['titulo' => 'Aula 1', 'material_id' => $material->id, 'capitulo_id' => $capitulo->id])
            ->assertOk()->assertJsonPath('midia.capitulo.titulo', $capitulo->titulo);
        // Capítulo sem a matéria dele não vale.
        $this->patchJson(route('concursos.midias.update', $midia), ['titulo' => 'Aula 1', 'capitulo_id' => 999999])->assertOk();
        $this->assertNull($midia->refresh()->capitulo_id);

        $this->deleteJson(route('concursos.midias.destroy', $midia))->assertOk();
        $this->assertFalse(Storage::disk('local')->exists($midia->caminho));
        $this->assertSame(0, Midia::count());
    }
}
