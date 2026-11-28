<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * material_questoes.data_tec: dia em que a questão foi resolvida no TEC, tirado da data do caderno
 * na lista da pasta (vigiar_tec.js → cadernos-tec.json → concursos:tec-datas). Se a questão está em
 * mais de um caderno, fica a primeira data. Null = ainda sem a lista.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->date('data_tec')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', fn (Blueprint $t) => $t->dropColumn('data_tec'));
    }
};
