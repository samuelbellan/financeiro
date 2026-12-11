<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Anotações por questão errada dentro da revisão guiada: {questao_id: {pegadinha, achava, verdade}}.
 * Vale também para erros só do TEC (sem tentativa no app, onde o caderno de confusões não alcança).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('revisoes_guiadas', fn (Blueprint $t) => $t->json('notas')->nullable());
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('revisoes_guiadas', fn (Blueprint $t) => $t->dropColumn('notas'));
    }
};
