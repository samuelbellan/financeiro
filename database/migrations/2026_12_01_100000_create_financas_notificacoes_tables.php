<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Celulares autorizados a mandar notificações de banco (token próprio, só para isso).
        Schema::create('financas_dispositivos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('nome', 80);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('ultimo_uso_em')->nullable();
            $table->timestamps();
        });

        // Notificações de banco capturadas no celular, à espera de confirmação no app.
        Schema::create('financas_notificacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dispositivo_id')->nullable()->constrained('financas_dispositivos')->nullOnDelete();
            $table->string('app_pacote', 150);
            $table->string('app_nome', 100)->nullable();
            $table->string('titulo', 255)->nullable();
            $table->text('texto');
            $table->timestamp('recebida_em');
            $table->string('hash', 64);
            $table->string('status', 12)->default('pendente'); // pendente | lancada | ignorada | invalida
            $table->json('rascunho')->nullable();
            $table->string('lancamento_tipo', 10)->nullable(); // conta | cartao
            $table->unsignedBigInteger('lancamento_id')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'hash']);
            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financas_notificacoes');
        Schema::dropIfExists('financas_dispositivos');
    }
};
