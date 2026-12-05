<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_questoes', 'cards_gerados_em')) {
            return;
        }
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->timestamp('cards_gerados_em')->nullable();
        });
    }

    public function down(): void
    {
        if (!Schema::connection($this->connection)->hasColumn('material_questoes', 'cards_gerados_em')) {
            return;
        }
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->dropColumn('cards_gerados_em');
        });
    }
};
