<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notas faladas na página "Meus comentários" da questão: [{ id, dur, txt }] (Documento::limparAudios).
 * O áudio em si fica em nota_audios (NotaAudioController), com a transcrição do Gemini.
 */
return new class extends Migration
{
    protected $connection = 'concursos_pgsql';

    public function up(): void
    {
        if (Schema::connection($this->connection)->hasColumn('material_questoes', 'meu_audios')) {
            return;
        }
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->json('meu_audios')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('material_questoes', function (Blueprint $t) {
            $t->dropColumn('meu_audios');
        });
    }
};
