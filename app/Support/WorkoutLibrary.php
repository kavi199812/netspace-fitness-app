<?php

namespace App\Support;

use App\Models\Exercise;
use App\Models\Routine;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Built-in exercises and starter routines (shared by every customer, never editable by them).
 * seed() is idempotent: matches by name, so adding to these lists and re-running is safe.
 */
class WorkoutLibrary
{
    /** [name, muscle_group, equipment, tracking] */
    public const EXERCISES = [
        // chest
        ['Push-up', 'chest', 'bodyweight', 'reps'],
        ['Incline push-up', 'chest', 'bodyweight', 'reps'],
        ['Bench press', 'chest', 'barbell', 'weight_reps'],
        ['Incline dumbbell press', 'chest', 'dumbbell', 'weight_reps'],
        ['Dumbbell fly', 'chest', 'dumbbell', 'weight_reps'],
        ['Chest press machine', 'chest', 'machine', 'weight_reps'],
        ['Cable crossover', 'chest', 'cable', 'weight_reps'],
        // back
        ['Pull-up', 'back', 'bodyweight', 'reps'],
        ['Inverted row', 'back', 'bodyweight', 'reps'],
        ['Lat pulldown', 'back', 'cable', 'weight_reps'],
        ['Barbell row', 'back', 'barbell', 'weight_reps'],
        ['Dumbbell row', 'back', 'dumbbell', 'weight_reps'],
        ['Seated cable row', 'back', 'cable', 'weight_reps'],
        ['Deadlift', 'back', 'barbell', 'weight_reps'],
        // shoulders
        ['Overhead press', 'shoulders', 'barbell', 'weight_reps'],
        ['Dumbbell shoulder press', 'shoulders', 'dumbbell', 'weight_reps'],
        ['Lateral raise', 'shoulders', 'dumbbell', 'weight_reps'],
        ['Face pull', 'shoulders', 'cable', 'weight_reps'],
        ['Pike push-up', 'shoulders', 'bodyweight', 'reps'],
        // arms
        ['Biceps curl', 'arms', 'dumbbell', 'weight_reps'],
        ['Hammer curl', 'arms', 'dumbbell', 'weight_reps'],
        ['Triceps pushdown', 'arms', 'cable', 'weight_reps'],
        ['Triceps dip', 'arms', 'bodyweight', 'reps'],
        ['Skull crusher', 'arms', 'barbell', 'weight_reps'],
        ['Overhead triceps extension', 'arms', 'dumbbell', 'weight_reps'],
        // legs
        ['Squat', 'legs', 'barbell', 'weight_reps'],
        ['Bodyweight squat', 'legs', 'bodyweight', 'reps'],
        ['Goblet squat', 'legs', 'dumbbell', 'weight_reps'],
        ['Walking lunge', 'legs', 'dumbbell', 'weight_reps'],
        ['Romanian deadlift', 'legs', 'barbell', 'weight_reps'],
        ['Leg press', 'legs', 'machine', 'weight_reps'],
        ['Leg curl', 'legs', 'machine', 'weight_reps'],
        ['Leg extension', 'legs', 'machine', 'weight_reps'],
        ['Standing calf raise', 'legs', 'machine', 'weight_reps'],
        ['Glute bridge', 'legs', 'bodyweight', 'reps'],
        ['Hip thrust', 'legs', 'barbell', 'weight_reps'],
        ['Step-up', 'legs', 'dumbbell', 'weight_reps'],
        // core
        ['Plank', 'core', 'bodyweight', 'time'],
        ['Side plank', 'core', 'bodyweight', 'time'],
        ['Crunch', 'core', 'bodyweight', 'reps'],
        ['Leg raise', 'core', 'bodyweight', 'reps'],
        ['Russian twist', 'core', 'bodyweight', 'reps'],
        ['Dead bug', 'core', 'bodyweight', 'reps'],
        ['Hanging knee raise', 'core', 'bodyweight', 'reps'],
        // full body and cardio
        ['Burpee', 'full_body', 'bodyweight', 'reps'],
        ['Mountain climber', 'full_body', 'bodyweight', 'time'],
        ['Kettlebell swing', 'full_body', 'kettlebell', 'weight_reps'],
        ['Jumping jacks', 'cardio', 'bodyweight', 'time'],
        ['Jump rope', 'cardio', 'other', 'time'],
        ['Running', 'cardio', 'other', 'time'],
        ['Cycling', 'cardio', 'machine', 'time'],
        ['Rowing machine', 'cardio', 'machine', 'time'],
    ];

    /** [name, level, place, description, [[exercise, sets, reps], ...]] */
    public const ROUTINES = [
        ['Full body: beginner (home)', 'beginner', 'home', 'No equipment. Do it 3 days a week with a rest day in between.', [
            ['Bodyweight squat', 3, '12-15'],
            ['Push-up', 3, '6-10'],
            ['Glute bridge', 3, '12-15'],
            ['Dead bug', 3, '10'],
            ['Plank', 3, '20-30 s'],
        ]],
        ['Full body: beginner (gym)', 'beginner', 'gym', 'Machines and light weights. 3 days a week.', [
            ['Leg press', 3, '10-12'],
            ['Chest press machine', 3, '10-12'],
            ['Lat pulldown', 3, '10-12'],
            ['Dumbbell shoulder press', 3, '10'],
            ['Plank', 3, '30 s'],
        ]],
        ['Home dumbbells: intermediate', 'intermediate', 'home', 'A pair of dumbbells is enough.', [
            ['Goblet squat', 4, '10'],
            ['Dumbbell row', 4, '10'],
            ['Dumbbell shoulder press', 3, '10'],
            ['Walking lunge', 3, '10'],
            ['Hammer curl', 3, '12'],
            ['Overhead triceps extension', 3, '12'],
            ['Plank', 3, '45 s'],
        ]],
        ['Push day: intermediate (gym)', 'intermediate', 'gym', 'Chest, shoulders and triceps.', [
            ['Bench press', 4, '6-8'],
            ['Incline dumbbell press', 3, '8-10'],
            ['Dumbbell shoulder press', 3, '8-10'],
            ['Lateral raise', 3, '12-15'],
            ['Triceps pushdown', 3, '10-12'],
        ]],
        ['Pull day: intermediate (gym)', 'intermediate', 'gym', 'Back and biceps.', [
            ['Pull-up', 4, '6-8'],
            ['Barbell row', 4, '6-8'],
            ['Seated cable row', 3, '10'],
            ['Face pull', 3, '12-15'],
            ['Biceps curl', 3, '10-12'],
        ]],
        ['Leg day: intermediate (gym)', 'intermediate', 'gym', 'Quads, hamstrings, glutes and calves.', [
            ['Squat', 4, '6-8'],
            ['Romanian deadlift', 3, '8-10'],
            ['Leg press', 3, '10-12'],
            ['Leg curl', 3, '10-12'],
            ['Standing calf raise', 4, '12-15'],
        ]],
        ['Strength 5x5: advanced (gym)', 'advanced', 'gym', 'Heavy compound lifts. Add weight when all sets are done.', [
            ['Squat', 5, '5'],
            ['Bench press', 5, '5'],
            ['Barbell row', 5, '5'],
            ['Overhead press', 3, '5'],
            ['Deadlift', 1, '5'],
        ]],
        ['Core and cardio: any level (home)', 'beginner', 'home', 'A short circuit for a rest day or after a lift.', [
            ['Burpee', 3, '10'],
            ['Mountain climber', 3, '30 s'],
            ['Crunch', 3, '15'],
            ['Leg raise', 3, '12'],
            ['Russian twist', 3, '20'],
            ['Side plank', 2, '30 s'],
        ]],
    ];

    public static function seed(): void
    {
        $ids = [];

        // The how-to columns arrive in a later migration, which runs this seeder again to fill them in.
        $hasGuides = Schema::hasColumn('exercises', 'steps');

        foreach (self::EXERCISES as [$name, $muscle, $equipment, $tracking]) {
            $attributes = ['muscle_group' => $muscle, 'equipment' => $equipment, 'tracking' => $tracking];

            if ($hasGuides && ($guide = ExerciseGuide::for($name))) {
                $attributes += ['steps' => $guide['steps'], 'tips' => $guide['tips']];
            }

            $ids[$name] = Exercise::updateOrCreate(['user_id' => null, 'name' => $name], $attributes)->id;
        }

        foreach (self::ROUTINES as [$name, $level, $place, $description, $items]) {
            $routine = Routine::updateOrCreate(
                ['user_id' => null, 'name' => $name],
                ['level' => $level, 'place' => $place, 'description' => $description],
            );

            // Built-in routines are not editable by customers, so rebuilding the list is safe.
            $routine->exercises()->delete();

            foreach ($items as $position => [$exercise, $sets, $reps]) {
                $id = $ids[$exercise] ?? throw new InvalidArgumentException("Routine '{$name}' uses unknown exercise '{$exercise}'.");
                $routine->exercises()->create(['exercise_id' => $id, 'position' => $position + 1, 'target_sets' => $sets, 'target_reps' => $reps]);
            }
        }
    }
}
