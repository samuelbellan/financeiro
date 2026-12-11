<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modo "explicar primeiro" (ex.: refazer os erros da quinzena): depois de responder, o comentário só
 * aparece depois de o aluno escrever por que o gabarito é aquele.
 *  - material_rodadas.explicar: a rodada pede a explicação;
 *  - material_tentativas.explicacao: o que o aluno escreveu (null = não escreveu; "" não é gravado).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_rodadas', function (Blueprint $t) {
            $t->boolean('explicar')->default(false);
        });
        Schema::connection($this->connection)->table('material_tentativas', function (Blueprint $t) {
            $t->text('explicacao')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_rodadas', fn (Blueprint $t) => $t->dropColumn('explicar'));
        Schema::connection($this->connection)->table('material_tentativas', fn (Blueprint $t) => $t->dropColumn('explicacao'));
    }
};
