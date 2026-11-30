<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rabiscos com a caneta por cima da questão na tela de refazer (contas, setas, observações):
 * {tracos: [{c, p: [x, y, pressão, ...], s?}], extra: espaço em branco acrescentado embaixo}.
 * Mesmo formato de traço do rascunho do livro (Documento::limparTinta).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('tinta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('tinta'));
    }
};
