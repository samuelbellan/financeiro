<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Termos sugeridos pelo Gemini na revisão guiada, guardados para não pedir de novo (e gastar cota) ao recarregar. */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('revisoes_guiadas', function (Blueprint $t) {
            $t->json('sugestoes')->nullable();
            $t->timestamp('sugestoes_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('revisoes_guiadas', fn (Blueprint $t) => $t->dropColumn(['sugestoes', 'sugestoes_em']));
    }
};
