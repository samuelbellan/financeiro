<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Meus comentários" da questão: anotação do próprio aluno (HTML limpo, com imagens dos anexos),
 * mostrada ao lado da questão na tela de refazer. Separada do comentário do professor/Gemini.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->longText('meu_comentario')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('meu_comentario'));
    }
};
