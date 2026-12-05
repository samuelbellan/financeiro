<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('study_flashcard_decks', 'material_capitulo_id')) {
            Schema::table('study_flashcard_decks', function (Blueprint $table) {
                $table->unsignedBigInteger('material_capitulo_id')->nullable()->index();
            });
        }

        Schema::table('study_flashcards', function (Blueprint $table) {
            if (!Schema::hasColumn('study_flashcards', 'material_questao_id')) {
                $table->unsignedBigInteger('material_questao_id')->nullable()->index();
            }
            if (!Schema::hasColumn('study_flashcards', 'papel')) {
                $table->string('papel', 16)->nullable();
            }
            if (!Schema::hasColumn('study_flashcards', 'letra')) {
                $table->char('letra', 1)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('study_flashcards', function (Blueprint $table) {
            $cols = array_values(array_filter(
                ['material_questao_id', 'papel', 'letra'],
                fn (string $col) => Schema::hasColumn('study_flashcards', $col)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        if (Schema::hasColumn('study_flashcard_decks', 'material_capitulo_id')) {
            Schema::table('study_flashcard_decks', function (Blueprint $table) {
                $table->dropColumn('material_capitulo_id');
            });
        }
    }
};
