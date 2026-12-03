<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mais de um PDF no mesmo capítulo (ex.: guias de SAC e de Price em "Sistemas de Amortização"):
 * pdf_anexo_id continua sendo o primeiro; os demais ids de material_anexos ficam aqui, em ordem.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->json('pdf_extras')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->dropColumn('pdf_extras');
        });
    }
};
