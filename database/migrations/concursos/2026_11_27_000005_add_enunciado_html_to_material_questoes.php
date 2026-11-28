<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Questão editada pelo aluno (tela de refazer): enunciado e alternativas em HTML limpo, com imagens
 * dos anexos do material. enunciado/alternativas continuam com o texto puro (Gemini, busca, grifos).
 * original_questao guarda o texto do caderno da primeira edição, para "Restaurar original".
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->longText('enunciado_html')->nullable();
            $t->json('alternativas_html')->nullable();
            $t->json('original_questao')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn(['enunciado_html', 'alternativas_html', 'original_questao']));
    }
};
