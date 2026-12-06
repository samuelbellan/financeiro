<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aba "O que realmente cai" do capítulo: análise das questões de prova do assunto (temas por
 * incidência, pegadinhas, estilo das bancas). JSON gravado por `concursos:importar-o-que-cai`.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_capitulos', 'o_que_cai')) {
            return;
        }
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->json('o_que_cai')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->dropColumn('o_que_cai');
        });
    }
};
