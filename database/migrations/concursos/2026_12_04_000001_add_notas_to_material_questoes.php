<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notas num trecho da questão (tela de refazer): o trecho fica marcado no HTML com
 * <mark data-nota="id"> e a nota (texto, tinta e áudios da nota falada) fica aqui, por id.
 * Formato de cada uma: Documento::limparNotaPonto.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_questoes', 'notas')) {
            return;
        }
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('notas')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->dropColumn('notas');
        });
    }
};
