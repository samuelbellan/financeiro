<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modo teste das rodadas: as respostas ficam guardadas na rodada (sem corrigir) até a entrega, com o
 * cronômetro (tempo total e por questão) e um limite opcional. "tipo" diz de onde vieram as questões
 * (erradas/certas/todas do caderno, refazer, revisão montada); rodada montada não tem caderno.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_rodadas', function (Blueprint $t) {
            $t->string('modo', 10)->default('estudo');
            $t->string('tipo', 20)->nullable();
            $t->unsignedSmallInteger('limite_min')->nullable();
            $t->unsignedInteger('tempo_seg')->default(0);
            $t->json('respostas')->nullable(); // modo teste: id da questão → {r, certeza, seg}
            $t->string('caderno_tec', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_rodadas', function (Blueprint $t) {
            $t->dropColumn(['modo', 'tipo', 'limite_min', 'tempo_seg', 'respostas']);
        });
    }
};
