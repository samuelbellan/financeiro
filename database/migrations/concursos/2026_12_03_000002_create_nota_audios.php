<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota falada: áudio gravado dentro da nota (livro e lei seca) com a transcrição do Gemini. A nota
 * guarda só a lista { id, dur, txt }; o arquivo fica no disco local e é servido por NotaAudioController.
 * lei_notas ganha a coluna audios (no livro a lista vai nos attrs do nó notaPonto).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('nota_audios', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('caminho', 255);
            $t->string('mime', 80);
            $t->unsignedInteger('tamanho')->default(0);
            $t->unsignedInteger('duracao_seg')->nullable();
            $t->text('transcricao')->nullable();
            $t->timestamps();
        });
        Schema::connection($this->connection)->table('lei_notas', function (Blueprint $t) {
            $t->json('audios')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('lei_notas', fn (Blueprint $t) => $t->dropColumn('audios'));
        Schema::connection($this->connection)->dropIfExists('nota_audios');
    }
};
