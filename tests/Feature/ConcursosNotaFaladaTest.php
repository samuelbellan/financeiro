<?php

namespace Tests\Feature;

use App\Models\Concursos\LeiNota;
use App\Models\Concursos\NotaAudio;
use App\Models\User;
use App\Services\Concursos\Livro\Documento;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsaBancoConcursos;
use Tests\TestCase;

/** Nota falada: áudio gravado no modal da nota, guardado no disco e transcrito pelo Gemini (falso aqui). */
class ConcursosNotaFaladaTest extends TestCase
{
    use RefreshDatabase, UsaBancoConcursos;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['concursos.enabled' => true, 'services.gemini.key' => 'chave-teste', 'concursos.midias.remontar' => false, 'concursos.midias.ffmpeg' => 'ffmpeg-que-nao-existe']);
        $this->setUpBancoConcursos();
        Storage::fake('local');
        $this->user = User::factory()->create();
    }

    private function audio(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('nota.webm', str_repeat("\x1A\x45\xDF\xA3", 600))->mimeType('audio/webm');
    }

    public function test_grava_transcreve_e_so_o_dono_ouve(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "  Prazo de 30 dias, art. 150 da CF.  "]]]]]])]);

        $r = $this->actingAs($this->user)->post(route('concursos.notas-audio.store'), ['arquivo' => $this->audio(), 'duracao' => 12], ['Accept' => 'application/json'])
            ->assertCreated()->assertJson(['dur' => 12, 'txt' => 'Prazo de 30 dias, art. 150 da CF.', 'transcrito' => true]);
        $a = NotaAudio::findOrFail($r->json('id'));
        Storage::disk('local')->assertExists($a->caminho);
        Http::assertSent(fn ($req) => str_contains($req->url(), ':generateContent') && ($req['contents'][0]['parts'][0]['inline_data']['data'] ?? '') !== '');

        $this->actingAs($this->user)->get(route('concursos.notas-audio.arquivo', $a))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('concursos.notas-audio.arquivo', $a))->assertNotFound();
    }

    public function test_sem_gemini_salva_o_audio_e_transcreve_depois(): void
    {
        $noAr = false;
        Http::fake(['generativelanguage.googleapis.com/*' => function () use (&$noAr) {
            return $noAr ? Http::response(['candidates' => [['content' => ['parts' => [['text' => '[sem fala]']]]]]]) : Http::response([], 500);
        }]);
        $r = $this->actingAs($this->user)->post(route('concursos.notas-audio.store'), ['arquivo' => $this->audio()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJson(['txt' => null, 'transcrito' => false]);
        $a = NotaAudio::findOrFail($r->json('id'));

        $this->actingAs($this->user)->postJson(route('concursos.notas-audio.transcrever', $a))->assertStatus(503);
        $noAr = true;
        $this->actingAs($this->user)->postJson(route('concursos.notas-audio.transcrever', $a))->assertOk()->assertJson(['txt' => '']);
    }

    public function test_gravacao_muda_e_recusada_sem_chamar_o_gemini(): void
    {
        $tmp = sys_get_temp_dir() . '/mudo-' . uniqid() . '.webm';
        exec('ffmpeg -v error -y -f lavfi -i anullsrc=r=48000:cl=mono -t 2 -c:a libopus ' . escapeshellarg($tmp), $out, $codigo);
        if ($codigo !== 0) {
            $this->markTestSkipped('Sem ffmpeg.');
        }
        config(['concursos.midias.ffmpeg' => 'ffmpeg']);
        Http::fake();

        $this->actingAs($this->user)->post(route('concursos.notas-audio.store'), ['arquivo' => new UploadedFile($tmp, 'nota.webm', 'audio/webm', null, true)], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonFragment(['message' => 'A gravação chegou muda (o microfone não mandou som). Com fone Bluetooth isso é comum: escolha outro microfone ou desconecte o fone e grave de novo.']);
        $this->assertSame(0, NotaAudio::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
        Http::assertNothingSent();
        @unlink($tmp);
    }

    public function test_recusa_arquivo_que_nao_e_audio(): void
    {
        $this->actingAs($this->user)->post(route('concursos.notas-audio.store'), ['arquivo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }

    public function test_nota_so_com_audio_vale_e_lista_e_limpa(): void
    {
        $doc = app(Documento::class);
        $n = $doc->limparNotaPonto(['id' => 'n1', 'texto' => '', 'tracos' => [], 'audios' => [
            ['id' => 7, 'dur' => 99999, 'txt' => "Oi\r\n"], ['id' => 7, 'txt' => 'dup'], ['id' => 'x'], ['id' => 8],
        ]]);
        $this->assertSame([['id' => 7, 'dur' => 7200, 'txt' => "Oi\n"], ['id' => 8, 'dur' => null, 'txt' => null]], $n['audios']);
        $this->assertNull($doc->limparNotaPonto(['id' => 'n2', 'texto' => ' ', 'tracos' => [], 'audios' => [['id' => 0]]]));
    }

    public function test_nota_da_lei_guarda_os_audios(): void
    {
        $n = LeiNota::create(['user_id' => $this->user->id, 'lei' => 'li', 'ancora' => 'art-1', 'texto' => 'a']);
        $this->actingAs($this->user)->putJson(route('concursos.leis.notas.update', $n), ['texto' => '', 'audios' => [['id' => 3, 'dur' => 5, 'txt' => 'falei']]])
            ->assertOk()->assertJson(['texto' => '', 'audios' => [['id' => 3, 'dur' => 5, 'txt' => 'falei']]]);
        $this->assertSame('falei', $n->fresh()->audios[0]['txt']);
    }

    public function test_verificar_raciocinio_da_nota_usa_transcricao_e_questao_e_guarda(): void
    {
        $material = app(\App\Services\Concursos\MaterialImportador::class)->importar([
            'slug' => 'inv', 'titulo' => 'Matéria Inventada', 'disciplina' => 'Disciplina Inventada',
            'secoes' => [['chave' => 'c01', 'titulo' => 'C01 · Tema', 'pontos' => [['chave' => 'p1', 'titulo' => 'Ponto', 'regra' => 'Regra.']]]],
        ], $this->user->id)['material'];
        app(\App\Services\Concursos\MaterialQuestoesImportador::class)->importar([
            'material' => 'inv',
            'secoes' => [['secao' => 'c01', 'questoes' => [
                ['chave' => 'q1', 'id' => '910001', 'tipo' => 'CE', 'enunciado' => 'Item inventado sobre revisão.', 'alternativas' => [], 'gabarito' => 'E'],
            ]]],
        ], $this->user->id);
        $questao = \App\Models\Concursos\MaterialQuestao::where('material_id', $material->id)->firstOrFail();
        $a = NotaAudio::create(['user_id' => $this->user->id, 'caminho' => 'x.webm', 'mime' => 'audio/webm', 'transcricao' => 'Aqui em REI, a revisão é sempre obrigatória.']);

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => "**Veredito:** Correto.\n\n<b>x</b> Nada errado."],
        ]]]]])]);

        $url = route('concursos.notas-audio.verificar', $a);
        $r = $this->actingAs($this->user)->postJson($url, ['questao_id' => $questao->id, 'trecho' => 'Trecho marcado', 'onde' => '“trecho”'])->assertOk();
        $this->assertStringContainsString('<strong>Veredito:</strong>', $r->json('html'));
        $this->assertStringNotContainsString('<b>', $r->json('html'));
        Http::assertSent(fn ($req) => str_contains($req['contents'][0]['parts'][0]['text'], 'Aqui em REI')
            && str_contains($req['contents'][0]['parts'][0]['text'], 'GABARITO OFICIAL: ERRADO')
            && str_contains($req['contents'][0]['parts'][0]['text'], 'Trecho marcado')
            && str_contains($req['systemInstruction']['parts'][0]['text'], 'transcrição automática'));

        // Mesma transcrição e contexto: devolve a guardada sem chamar o Gemini de novo; refazer chama.
        $this->postJson($url, ['questao_id' => $questao->id, 'trecho' => 'Trecho marcado', 'onde' => '“trecho”'])->assertOk();
        Http::assertSentCount(1);
        $this->postJson($url, ['questao_id' => $questao->id, 'trecho' => 'Trecho marcado', 'onde' => '“trecho”', 'refazer' => 1])->assertOk();
        Http::assertSentCount(2);
    }

    public function test_correcao_guardada_volta_em_outro_aparelho(): void
    {
        $a = NotaAudio::create(['user_id' => $this->user->id, 'caminho' => 'x.webm', 'mime' => 'audio/webm', 'transcricao' => 'algo']);
        $url = route('concursos.notas-audio.verificacao', $a);
        $this->actingAs($this->user)->getJson($url)->assertOk()->assertJson(['html' => null]);

        $a->update(['verificacao' => '**Veredito:** Correto.', 'verificacao_chave' => 'x', 'verificada_em' => now()]);
        $this->getJson($url)->assertOk()->assertJsonPath('texto', '**Veredito:** Correto.');
        $this->assertStringContainsString('<strong>Veredito:</strong>', $this->getJson($url)->json('html'));

        $this->actingAs(User::factory()->create())->getJson($url)->assertNotFound();
    }

    public function test_verificar_nota_de_outro_aluno_ou_sem_transcricao_e_recusado(): void
    {
        $a = NotaAudio::create(['user_id' => $this->user->id, 'caminho' => 'x.webm', 'mime' => 'audio/webm', 'transcricao' => null]);
        $this->actingAs($this->user)->postJson(route('concursos.notas-audio.verificar', $a))->assertStatus(422);
        $a->update(['transcricao' => 'algo']);
        $this->actingAs(User::factory()->create())->postJson(route('concursos.notas-audio.verificar', $a))->assertNotFound();
    }
}
