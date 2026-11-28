<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('progress_photos');
        Schema::dropIfExists('measurements');
        Schema::dropIfExists('daily_logs');

        Schema::dropIfExists('workout_goals');
        Schema::dropIfExists('exercise_personal_records');
        Schema::dropIfExists('user_body_metrics');
        Schema::dropIfExists('stretching_logs');
        Schema::dropIfExists('running_splits');
        Schema::dropIfExists('running_logs');
        Schema::dropIfExists('workout_sets');
        Schema::dropIfExists('workout_session_exercises');
        Schema::dropIfExists('workout_sessions');
        Schema::dropIfExists('gear_items');
        Schema::dropIfExists('workout_plan_items');
        Schema::dropIfExists('workout_plans');
        Schema::dropIfExists('exercises');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Módulo de Treinos & Exercícios removido permanentemente.
    }
};
