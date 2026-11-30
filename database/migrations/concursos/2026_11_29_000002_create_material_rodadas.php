<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rodada de um caderno do TEC: refazer as erradas dele como uma atividade, que dá para continuar de
 * onde parou e, no fim, ver como foi e refazer o que errou. As respostas ficam ligadas à rodada.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('material_rodadas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('material_id')->constrained('materiais')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id')->index();
            $t->string('caderno_tec', 20);
            $t->string('titulo');
            $t->json('questoes'); // ids, na ordem do caderno
            $t->timestamp('terminada_em')->nullable();
            $t->timestamps();
            $t->index(['material_id', 'caderno_tec']);
        });
        Schema::connection($this->connection)->table('material_tentativas', function (Blueprint $t) {
            $t->unsignedBigInteger('rodada_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', fn (Blueprint $t) => $t->dropColumn('rodada_id'));
        Schema::connection($this->connection)->dropIfExists('material_rodadas');
    }
};
