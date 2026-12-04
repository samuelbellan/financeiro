<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nota falada corrigida pelo Gemini: a última correção do raciocínio fica no próprio áudio.
 * verificacao_chave identifica a transcrição + contexto usados; se mudarem, a correção é refeita.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('nota_audios', function (Blueprint $t) {
            $t->text('verificacao')->nullable();
            $t->string('verificacao_chave', 40)->nullable();
            $t->timestamp('verificada_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('nota_audios', function (Blueprint $t) {
            $t->dropColumn(['verificacao', 'verificacao_chave', 'verificada_em']);
        });
    }
};
