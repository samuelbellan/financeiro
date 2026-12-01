<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leis favoritas do aluno na página de Leis (sigla do acervo: "ctn", "lei6404"...). Antes ficavam
 * no localStorage do navegador; no banco valem no celular e no PC. user_id é referência lógica.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        Schema::connection($this->connection)->create('lei_favoritas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('lei', 30);
            $t->timestamps();
            $t->unique(['user_id', 'lei']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('lei_favoritas');
    }
};
