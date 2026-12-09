<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nome', 120);
            $table->string('tipo', 30)->default('CDB'); // CDB, LCI, LCA, Tesouro, Poupança, Fundo, Outro
            $table->string('instituicao', 120)->nullable();
            $table->string('rentabilidade', 60)->nullable(); // ex.: 100% do CDI
            $table->string('liquidez', 60)->nullable();      // ex.: diária
            $table->date('vencimento')->nullable();
            // Valor atual (com rendimentos), atualizado à mão ou a cada aporte/resgate.
            $table->decimal('valor_atual', 15, 2)->default(0);
            $table->date('valor_atual_em')->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('investimento_movimentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investimento_id')->constrained('investimentos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tipo', 20); // aporte, resgate
            $table->decimal('valor', 15, 2);
            $table->date('data');
            // Lançamento correspondente na conta corrente (aporte = despesa, resgate = receita).
            $table->foreignId('transacao_id')->nullable()->unique()->constrained('transacoes')->cascadeOnDelete();
            // true quando o lançamento foi criado por aqui (apagar o movimento apaga o lançamento).
            $table->boolean('transacao_criada')->default(false);
            // true quando o movimento somou/subtraiu do valor_atual (vínculo de lançamento antigo não mexe).
            $table->boolean('ajustou_valor_atual')->default(false);
            $table->string('observacao', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'data']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investimento_movimentos');
        Schema::dropIfExists('investimentos');
    }
};
