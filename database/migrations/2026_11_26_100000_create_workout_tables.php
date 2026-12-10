<?php

use App\Support\WorkoutLibrary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Exercises: user_id NULL = built-in library, otherwise the customer's own.
        Schema::create('exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('muscle_group', 16);
            $table->string('equipment', 16);
            $table->string('tracking', 16)->default('weight_reps'); // weight_reps | reps | time
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        // Routines: user_id NULL = built-in starter template.
        Schema::create('routines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('level', 16)->nullable();  // beginner | intermediate | advanced
            $table->string('place', 16)->nullable();  // home | gym
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::create('routine_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedTinyInteger('target_sets')->default(3);
            $table->string('target_reps', 16)->nullable(); // "8-12", "30-45 s"
        });

        // `performed_on` is the customer's own calendar date, like the food log.
        Schema::create('workouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('routine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80)->nullable();
            $table->date('performed_on');
            $table->text('notes')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'performed_on']);
        });

        Schema::create('workout_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_id')->constrained()->cascadeOnDelete();
            // The controller refuses to delete an exercise that is in use; cascade only fires when a user is deleted.
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedTinyInteger('target_sets')->nullable();
            $table->string('target_reps', 16)->nullable();
            $table->timestamps();

            $table->index('exercise_id');
        });

        Schema::create('workout_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workout_exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('set_number');
            $table->unsignedSmallInteger('reps')->nullable();
            $table->decimal('weight_kg', 6, 2)->nullable();
            $table->unsignedInteger('duration_sec')->nullable();
            $table->timestamps();

            $table->index(['workout_exercise_id', 'set_number']);
        });

        // Built-in exercises and starter routines. Idempotent, so a later migration can add more.
        WorkoutLibrary::seed();
    }

    public function down(): void
    {
        Schema::dropIfExists('workout_sets');
        Schema::dropIfExists('workout_exercises');
        Schema::dropIfExists('workouts');
        Schema::dropIfExists('routine_exercises');
        Schema::dropIfExists('routines');
        Schema::dropIfExists('exercises');
    }
};
