<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Traços da caneta na página de "Meus comentários" da questão (tela de refazer). Mesmo formato
 * da coluna tinta: {tracos: [{c, p: [x, y, pressão, ...], s?}], extra: espaço acrescentado embaixo}.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('meu_tinta')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('meu_tinta'));
    }
};
