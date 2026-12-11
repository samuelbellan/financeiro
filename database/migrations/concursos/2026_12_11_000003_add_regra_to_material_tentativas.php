<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modo "Regra primeiro": antes de marcar, o aluno escreve qual regra/conceito resolve a questão.
 *  - material_tentativas.regra: o que escreveu (null = respondeu sem o modo).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', function (Blueprint $t) {
            $t->text('regra')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', fn (Blueprint $t) => $t->dropColumn('regra'));
    }
};
