<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Glossário por matéria: termos técnicos e siglas que eu ainda não conhecia (passo 3 da revisão da Guruja).
 *  - termo / sigla: "Stemming", "NLTK" (a sigla pode ficar só nela, sem termo por extenso);
 *  - definicao / serve_para: o que é e para que serve, nas minhas palavras;
 *  - assunto / questao_id: de onde veio (a questão em que tropecei), para filtrar por assunto.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('glossario_termos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->index();
            $t->foreignId('material_id')->constrained('materiais')->cascadeOnDelete();
            $t->string('termo', 200);
            $t->string('sigla', 60)->nullable();
            $t->text('definicao')->nullable();
            $t->text('serve_para')->nullable();
            $t->string('assunto', 500)->nullable();
            $t->foreignId('questao_id')->nullable()->constrained('material_questoes')->nullOnDelete();
            $t->timestamps();
            $t->index(['material_id', 'termo']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('glossario_termos');
    }
};
