<?php

namespace App\Services;

use App\Models\Workout;
use App\Models\WorkoutExercise;

/** Builds the JSON the logger screen needs, including "what you did last time". */
class WorkoutPresenter
{
    public function detail(Workout $workout): array
    {
        $workout->load(['workoutExercises.exercise', 'workoutExercises.sets', 'planDay.plan']);

        $allSets = $workout->workoutExercises->flatMap(fn (WorkoutExercise $we) => $we->sets);

        return [
            'id' => $workout->id,
            'name' => $workout->name,
            'performed_on' => $workout->performed_on->toDateString(),
            'notes' => $workout->notes,
            'finished' => $workout->finished_at !== null,
            'routine_id' => $workout->routine_id,
            // Set when the workout was started from the coach plan: shows the coach's notes while training.
            'plan' => $workout->planDay ? [
                'plan_name' => $workout->planDay->plan->name,
                'coach_name' => $workout->planDay->plan->coach_name,
                'weekday_name' => $workout->planDay->weekdayName(),
                'day_title' => $workout->planDay->title,
                'notes' => $workout->planDay->notes,
            ] : null,
            'exercises' => $workout->workoutExercises->map(fn (WorkoutExercise $we) => $this->exercise($workout, $we))->values(),
            'totals' => ['sets' => $allSets->count(), 'volume_kg' => WorkoutStats::volume($allSets)],
        ];
    }

    public function exercise(Workout $workout, WorkoutExercise $we): array
    {
        $we->loadMissing(['exercise', 'sets']);

        return [
            'id' => $we->id,
            'exercise' => $we->exercise->toSpa(),
            'target_sets' => $we->target_sets,
            'target_reps' => $we->target_reps,
            'note' => $we->note,
            'video_url' => $we->video_url,
            'sets' => $we->sets->map->toSpa()->values(),
            'previous' => $this->previous($workout, $we)?->sets->map->toSpa()->values() ?? [],
        ];
    }

    /** The same exercise in the customer's most recent earlier workout that has sets for it. */
    private function previous(Workout $workout, WorkoutExercise $we): ?WorkoutExercise
    {
        $date = $workout->performed_on->toDateString();

        return WorkoutExercise::query()
            ->select('workout_exercises.*')
            ->join('workouts', 'workouts.id', '=', 'workout_exercises.workout_id')
            ->where('workouts.user_id', $workout->user_id)
            ->where('workout_exercises.exercise_id', $we->exercise_id)
            ->where('workout_exercises.id', '!=', $we->id)
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('workout_sets')->whereColumn('workout_sets.workout_exercise_id', 'workout_exercises.id'))
            ->where(fn ($q) => $q
                ->where('workouts.performed_on', '<', $date)
                ->orWhere(fn ($q) => $q->where('workouts.performed_on', $date)->where('workouts.id', '<', $workout->id)))
            ->orderByDesc('workouts.performed_on')
            ->orderByDesc('workouts.id')
            ->with('sets')
            ->first();
    }
}
