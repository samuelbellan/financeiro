<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_flashcard_decks', function (Blueprint $table) {
            $table->id();
            $table->string('materia', 120)->index();
            $table->string('assunto', 200)->index();
            $table->string('origem', 40)->default('manual')->index(); // esquematizaai, x_resumos, manual
            $table->string('slug', 255)->unique();
            $table->unsignedInteger('cards_count')->default(0);
            $table->timestamps();
        });

        Schema::create('study_flashcards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deck_id')->constrained('study_flashcard_decks')->cascadeOnDelete();
            $table->string('external_key', 120)->unique();
            $table->string('tipo', 24)->default('basico'); // basico, certo_errado, cloze
            $table->string('topico', 255)->nullable();
            $table->text('frente');
            $table->text('resposta')->nullable();
            $table->text('verso');
            $table->text('dica')->nullable();
            $table->text('saiba_mais')->nullable();
            $table->string('tags', 255)->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();

            $table->index(['deck_id', 'ordem']);
        });

        Schema::create('study_flashcard_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('card_id')->constrained('study_flashcards')->cascadeOnDelete();
            $table->string('state', 16)->default('new'); // new, learning, review, relearning
            $table->timestamp('due_at')->nullable();
            $table->float('interval_days')->default(0);
            $table->float('ease_factor')->default(2.5);
            $table->float('stability')->default(0);
            $table->float('difficulty')->default(5.0);
            $table->unsignedInteger('reps')->default(0);
            $table->unsignedInteger('lapses')->default(0);
            $table->unsignedTinyInteger('step_index')->default(0);
            $table->boolean('suspended')->default(false);
            $table->timestamp('last_reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'card_id']);
            $table->index(['user_id', 'state', 'due_at']);
            $table->index(['user_id', 'suspended', 'due_at']);
        });

        Schema::create('study_flashcard_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('card_id')->constrained('study_flashcards')->cascadeOnDelete();
            $table->unsignedTinyInteger('rating'); // 1=Again, 2=Hard, 3=Good, 4=Easy
            $table->string('state_before', 16);
            $table->float('interval_before')->default(0);
            $table->float('interval_after')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('reviewed_at')->index();

            $table->index(['user_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_flashcard_reviews');
        Schema::dropIfExists('study_flashcard_states');
        Schema::dropIfExists('study_flashcards');
        Schema::dropIfExists('study_flashcard_decks');
    }
};
