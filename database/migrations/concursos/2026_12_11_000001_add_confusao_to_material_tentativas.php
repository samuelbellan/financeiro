<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caderno de confusões: num erro marcado como "Confusão conceitual", o que eu achava e como é de verdade.
 *  - confusao_achava / confusao_verdade: as duas linhas;
 *  - confusao_relida_em: marcada como lida na releitura da semana (domingo).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', function (Blueprint $t) {
            $t->text('confusao_achava')->nullable();
            $t->text('confusao_verdade')->nullable();
            $t->timestamp('confusao_relida_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', fn (Blueprint $t) => $t->dropColumn(['confusao_achava', 'confusao_verdade', 'confusao_relida_em']));
    }
};
