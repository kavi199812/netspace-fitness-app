<?php

use App\Support\WorkoutLibrary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Written steps and tips (built-ins come from ExerciseGuide; customers can write their own).
        Schema::table('exercises', function (Blueprint $table) {
            $table->json('steps')->nullable()->after('tracking');
            $table->json('tips')->nullable()->after('steps');
            $table->string('video_url', 255)->nullable()->after('tips');
        });

        // The coach's own demo video for an exercise, kept on the plan and copied into workouts.
        Schema::table('plan_day_exercises', function (Blueprint $table) {
            $table->string('video_url', 255)->nullable()->after('note');
        });

        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->string('video_url', 255)->nullable()->after('note');
        });

        // Fill in the how-to text for the built-in exercises.
        WorkoutLibrary::seed();
    }

    public function down(): void
    {
        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->dropColumn('video_url');
        });
        Schema::table('plan_day_exercises', function (Blueprint $table) {
            $table->dropColumn('video_url');
        });
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn(['steps', 'tips', 'video_url']);
        });
    }
};
