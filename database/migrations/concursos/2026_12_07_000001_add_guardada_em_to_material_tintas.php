<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Guardar rabiscos": a tinta da vez sai da questão (a folha volta limpa) e fica só no histórico,
 * para consultar depois. guardada_em != null = não é mais a tinta de agora, mesmo sendo do mesmo dia.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->table('material_tintas', fn (Blueprint $t) => $t->timestamp('guardada_em')->nullable());
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_tintas', fn (Blueprint $t) => $t->dropColumn('guardada_em'));
    }
};
