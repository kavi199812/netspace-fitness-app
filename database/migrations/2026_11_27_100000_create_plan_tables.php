<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A coach's schedule typed in by the customer: a week with up to 7 days, each day a list of exercises.
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('coach_name', 80)->nullable();
            $table->text('notes')->nullable();
            $table->date('start_date')->nullable();
            $table->unsignedTinyInteger('weeks')->nullable(); // plan length, e.g. 8
            $table->boolean('is_active')->default(false);      // one active plan per customer
            $table->timestamps();

            $table->index(['user_id', 'is_active']);
        });

        // 7 rows per plan (ISO weekday 1 = Monday ... 7 = Sunday). A day with no exercises is a rest day.
        Schema::create('plan_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->string('title', 80)->nullable();
            $table->text('notes')->nullable();

            $table->unique(['plan_id', 'weekday']);
        });

        Schema::create('plan_day_exercises', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_day_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exercise_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->unsignedTinyInteger('target_sets')->default(3);
            $table->string('target_reps', 16)->nullable(); // "8-12", "45 s"
            $table->string('note', 255)->nullable();        // coach's remark: "rest 90 s", "slow tempo"
        });

        // A workout started from a plan day remembers it, which is what lets us tell done from missed.
        Schema::table('workouts', function (Blueprint $table) {
            $table->foreignId('plan_day_id')->nullable()->after('routine_id')->constrained()->nullOnDelete();
        });

        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->string('note', 255)->nullable()->after('target_reps');
        });
    }

    public function down(): void
    {
        Schema::table('workout_exercises', function (Blueprint $table) {
            $table->dropColumn('note');
        });

        Schema::table('workouts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_day_id');
        });

        Schema::dropIfExists('plan_day_exercises');
        Schema::dropIfExists('plan_days');
        Schema::dropIfExists('plans');
    }
};
