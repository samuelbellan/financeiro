<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cadernos do TEC em que a questão estava ([{id, nome, data, errou}]). A seção junta todos os cadernos com
 * o mesmo nº (ex.: três "C08"); com isto dá para filtrar as questões de um caderno só.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('cadernos_tec')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('cadernos_tec'));
    }
};
