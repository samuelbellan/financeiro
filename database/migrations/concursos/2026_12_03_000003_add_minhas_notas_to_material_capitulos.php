<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aba "Minhas anotações" do capítulo: uma folha livre (caneta, caixas de texto, imagens e notas
 * faladas), guardada inteira num JSON (formato em Documento::limparMinhasNotas).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_capitulos', 'minhas_notas')) {
            return;
        }
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->json('minhas_notas')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->dropColumn('minhas_notas');
        });
    }
};
