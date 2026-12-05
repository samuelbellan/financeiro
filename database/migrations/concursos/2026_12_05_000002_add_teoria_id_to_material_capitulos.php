<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * material_capitulos.teoria_id: capítulo do diário de erros (questões de um assunto do TEC) vinculado
 * ao capítulo de teoria do mesmo assunto. A aba "Onde erro" do capítulo de teoria junta os cards dos
 * capítulos vinculados. Null = sem vínculo.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_capitulos', 'teoria_id')) {
            return;
        }
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->foreignId('teoria_id')->nullable()->constrained('material_capitulos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (!Schema::connection($this->connection)->hasColumn('material_capitulos', 'teoria_id')) {
            return;
        }
        Schema::connection($this->connection)->table('material_capitulos', function (Blueprint $t) {
            $t->dropConstrainedForeignId('teoria_id');
        });
    }
};
