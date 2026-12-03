<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Para as estatísticas da resolução:
 *  - material_tentativas.motivo_erro: causa marcada depois de errar (MaterialTentativa::MOTIVOS);
 *  - material_tentativas.selos: certeza por alternativa, opcional ({"A": "certeza", "B": "acho", "C": "errada"});
 *  - material_tentativas.tempo_seg: tempo na questão até responder (só com a página visível);
 *  - material_questoes.favorita_em: questão marcada como favorita (estrela).
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', function (Blueprint $t) {
            $t->string('motivo_erro', 30)->nullable();
            $t->json('selos')->nullable();
            $t->unsignedInteger('tempo_seg')->nullable();
        });
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->timestamp('favorita_em')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_tentativas', fn (Blueprint $t) => $t->dropColumn(['motivo_erro', 'selos', 'tempo_seg']));
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('favorita_em'));
    }
};
