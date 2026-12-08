<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * De onde veio o comentário gerado: "API do Gemini · gemini-3.5-flash · chave 2",
 * "OpenRouter · google/gemma-4-31b-it:free" ou "Antigravity · lote 12". Nulo nos antigos e nos do aluno.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->string('comentario_origem', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('comentario_origem'));
    }
};
