<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Faltou no resumo": o aluno marca, na tela da questão, que o assunto dela não está no resumo.
 * Os pedidos se juntam por capítulo de teoria e viram seções em lote (concursos:lacunas);
 * resolvida_em marca os já escritos.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('material_lacunas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_id')->constrained('materiais')->cascadeOnDelete();
            $t->foreignId('questao_id')->constrained('material_questoes')->cascadeOnDelete();
            $t->foreignId('capitulo_id')->nullable()->constrained('material_capitulos')->nullOnDelete(); // teoria onde deve entrar
            $t->text('nota')->nullable();
            $t->timestamp('resolvida_em')->nullable();
            $t->string('resolucao', 250)->nullable(); // onde entrou: "cap. 68 · Consórcio (art. 15)"
            $t->timestamps();
            $t->unique('questao_id');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('material_lacunas');
    }
};
