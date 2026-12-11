<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisão guiada: a orientação de revisão de uma bateria (reforço da meta da Guruja ou colada à mão),
 * quebrada em passos com a ferramenta certa em cada um e o "feito" de cada passo.
 *  - instrucao: o HTML original (contexto antes e depois da lista de passos);
 *  - passos: [{texto, tipo}] e feitos: [índice => true];
 *  - esquema: o "lado a lado" que eu escrevo no passo das confusões;
 *  - guruja_reforco_id: target_activity_id do reforço (não duplica ao sincronizar).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('revisoes_guiadas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->foreignId('material_id')->nullable()->constrained('materiais')->nullOnDelete();
            $t->string('caderno_tec', 20)->nullable();
            $t->string('titulo', 300);
            $t->string('disciplina', 200)->nullable();
            $t->text('instrucao');
            $t->json('passos');
            $t->json('feitos')->nullable();
            $t->text('esquema')->nullable();
            $t->unsignedBigInteger('guruja_reforco_id')->nullable();
            $t->unsignedInteger('guruja_questoes')->nullable();
            $t->unsignedInteger('guruja_acertos')->nullable();
            $t->boolean('guruja_concluido')->default(false);
            $t->timestamp('concluida_em')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'guruja_reforco_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('revisoes_guiadas');
    }
};
