<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Biblioteca de áudios e vídeos do aluno: gravações feitas no app, arquivos enviados e links
 * (YouTube etc.). Cada mídia pode ser ligada a uma matéria (livro), a um capítulo/assunto dele e a
 * uma questão do caderno de erros. posicao_seg guarda onde parou, para retomar no carro.
 * O arquivo fica no disco local (Drive), em concursos/midias/{user}. user_id é referência lógica.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('midias', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('tipo', 10);                // audio | video
            $t->string('origem', 10);              // gravacao | arquivo | link
            $t->string('titulo', 200);
            $t->text('descricao')->nullable();
            $t->string('caminho')->nullable();     // no disco local
            $t->string('mime', 100)->nullable();
            $t->unsignedBigInteger('tamanho')->nullable();
            $t->string('url', 500)->nullable();    // origem = link
            $t->unsignedInteger('duracao_seg')->nullable();
            $t->foreignId('material_id')->nullable()->constrained('materiais')->nullOnDelete();
            $t->foreignId('capitulo_id')->nullable()->constrained('material_capitulos')->nullOnDelete();
            $t->foreignId('questao_id')->nullable()->constrained('material_questoes')->nullOnDelete();
            $t->unsignedInteger('posicao_seg')->default(0);
            $t->boolean('concluida')->default(false);
            $t->unsignedSmallInteger('vezes')->default(0);
            $t->timestamp('ouvida_em')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'tipo', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('midias');
    }
};
