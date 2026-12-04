<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gravação editável e corrigida pelo Gemini. trecho_* guarda o último trecho gravado depois
 * (no fim ou inserido no meio), para dar para verificar só ele. verificacao é o Markdown da
 * correção do raciocínio; escopo diz se foi da gravação inteira ou só do trecho.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('midias', function (Blueprint $t) {
            $t->unsignedInteger('trecho_ini_seg')->nullable();
            $t->unsignedInteger('trecho_seg')->nullable();
            $t->timestamp('trecho_em')->nullable();
            $t->text('verificacao')->nullable();
            $t->string('verificacao_escopo', 10)->nullable();   // tudo | trecho
            $t->timestamp('verificada_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('midias', function (Blueprint $t) {
            $t->dropColumn(['trecho_ini_seg', 'trecho_seg', 'trecho_em', 'verificacao', 'verificacao_escopo', 'verificada_em']);
        });
    }
};
