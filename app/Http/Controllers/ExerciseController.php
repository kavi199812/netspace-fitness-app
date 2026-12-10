<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\RoutineExercise;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSet;
use App\Services\WorkoutStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ExerciseController extends Controller
{
    private const MAX_CUSTOM = 200;

    /** A video link must be https, so it can be opened (or embedded from YouTube) safely. */
    private const VIDEO = ['nullable', 'string', 'max:255', 'url:https'];

    /** Built-in exercises plus the customer's own, with steps, tips and video link. */
    public function show(Request $request, Exercise $exercise): JsonResponse
    {
        abort_unless($exercise->user_id === null || $exercise->user_id === $request->user()->id, 404);

        return response()->json(['exercise' => $exercise->detail()]);
    }

    /** Customers can add steps and a video to their OWN exercises (built-in ones are curated by us). */
    public function update(Request $request, Exercise $exercise): JsonResponse
    {
        abort_unless($exercise->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'video_url' => ['sometimes', ...self::VIDEO],
            'how_to' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('video_url', $data)) {
            $exercise->video_url = $data['video_url'];
        }
        if (array_key_exists('how_to', $data)) {
            $exercise->steps = Exercise::stepsFromText($data['how_to']) ?: null;
        }

        $exercise->save();

        return response()->json(['exercise' => $exercise->detail()]);
    }

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'muscle' => ['nullable', Rule::in(Exercise::MUSCLES)],
        ]);

        $query = Exercise::visibleTo($request->user())->orderBy('name');

        if (! empty($data['q'])) {
            $query->where('name', 'like', '%'.addcslashes($data['q'], '%_\\').'%');
        }
        if (! empty($data['muscle'])) {
            $query->where('muscle_group', $data['muscle']);
        }

        return response()->json(['exercises' => $query->limit(300)->get()->map->toSpa()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'muscle_group' => ['required', Rule::in(Exercise::MUSCLES)],
            'equipment' => ['required', Rule::in(Exercise::EQUIPMENT)],
            'tracking' => ['required', Rule::in(Exercise::TRACKING)],
            'video_url' => self::VIDEO,
            'how_to' => ['nullable', 'string', 'max:2000'],
        ]);

        $name = trim($data['name']);

        // Same name as a built-in exercise or one of their own? Use that one instead.
        $exists = Exercise::visibleTo($user)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        if ($exists) {
            throw ValidationException::withMessages(['name' => 'An exercise with this name already exists. Search for it in the list.']);
        }

        if (Exercise::where('user_id', $user->id)->count() >= self::MAX_CUSTOM) {
            throw ValidationException::withMessages(['name' => 'You have reached the limit of custom exercises.']);
        }

        $exercise = Exercise::create([
            'user_id' => $user->id,
            'name' => $name,
            'muscle_group' => $data['muscle_group'],
            'equipment' => $data['equipment'],
            'tracking' => $data['tracking'],
            'video_url' => $data['video_url'] ?? null,
            'steps' => Exercise::stepsFromText($data['how_to'] ?? null) ?: null,
        ]);

        return response()->json(['exercise' => $exercise->toSpa()], 201);
    }

    public function destroy(Request $request, Exercise $exercise): JsonResponse
    {
        // Built-in and other customers' exercises look like "not found".
        abort_unless($exercise->user_id === $request->user()->id, 404);

        $inUse = WorkoutExercise::where('exercise_id', $exercise->id)->exists()
            || RoutineExercise::where('exercise_id', $exercise->id)->exists();

        if ($inUse) {
            return response()->json(['message' => 'This exercise is used in your workouts or routines, so it cannot be deleted.'], 409);
        }

        $exercise->delete();

        return response()->json(['ok' => true]);
    }

    /** Session-by-session history and personal bests for one exercise. */
    public function progress(Request $request, Exercise $exercise): JsonResponse
    {
        $user = $request->user();
        abort_unless($exercise->user_id === null || $exercise->user_id === $user->id, 404);

        $rows = WorkoutExercise::query()
            ->select('workout_exercises.id', 'workouts.id as workout_id', 'workouts.performed_on')
            ->join('workouts', 'workouts.id', '=', 'workout_exercises.workout_id')
            ->where('workouts.user_id', $user->id)
            ->where('workout_exercises.exercise_id', $exercise->id)
            ->orderByDesc('workouts.performed_on')
            ->orderByDesc('workouts.id')
            ->limit(40)
            ->get();

        $setsByEntry = WorkoutSet::whereIn('workout_exercise_id', $rows->pluck('id'))
            ->orderBy('set_number')->get()->groupBy('workout_exercise_id');

        $sessions = [];
        foreach ($rows->reverse() as $row) { // oldest first, for charts
            $sets = $setsByEntry[$row->id] ?? collect();
            if ($sets->isEmpty()) {
                continue;
            }

            $sessions[] = [
                'date' => substr((string) $row->performed_on, 0, 10),
                'workout_id' => $row->workout_id,
                'sets' => $sets->map->toSpa()->values(),
                'est_1rm' => $sets->map(fn ($s) => WorkoutStats::oneRepMax($s->weight_kg ?? 0, $s->reps ?? 0))->max(),
                'volume_kg' => WorkoutStats::volume($sets),
                'max_weight_kg' => $sets->max(fn ($s) => $s->weight_kg ?? 0),
                'max_reps' => $sets->max(fn ($s) => $s->reps ?? 0),
                'max_duration_sec' => $sets->max(fn ($s) => $s->duration_sec ?? 0),
            ];
        }

        $col = collect($sessions);

        return response()->json([
            'exercise' => $exercise->toSpa(),
            'sessions' => $sessions,
            'records' => [
                'max_weight_kg' => $col->max('max_weight_kg'),
                'best_1rm' => $col->max('est_1rm'),
                'best_volume_kg' => $col->max('volume_kg'),
                'max_reps' => $col->max('max_reps'),
                'max_duration_sec' => $col->max('max_duration_sec'),
            ],
        ]);
    }
}
