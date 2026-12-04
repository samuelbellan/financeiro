<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Última "Verificação do Gemini" da página Meus comentários: { html, em } (HTML limpo e quando foi).
 * Fica na tela até verificar de novo ou o aluno fechar no ✕.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_questoes', 'meu_verificacao')) {
            return;
        }
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('meu_verificacao')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->dropColumn('meu_verificacao');
        });
    }
};
