<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedidos de revisão do resumo vindos do fim da bateria:
 *   tipo = faltou    → o aluno marcou "📌 Faltou no resumo" (o assunto não está lá);
 *   tipo = verificar → a questão foi errada: conferir se o resumo cobre, e só ligar/completar/escrever conforme o caso.
 * desfecho diz o que o agente fez: coberto (só ligou o grifo), completado (acrescentou à seção) ou escrito (seção nova).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_lacunas', function (Blueprint $t) {
            $t->string('tipo', 10)->default('faltou')->after('capitulo_id');
            $t->string('desfecho', 12)->nullable()->after('resolucao');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_lacunas', function (Blueprint $t) {
            $t->dropColumn(['tipo', 'desfecho']);
        });
    }
};
