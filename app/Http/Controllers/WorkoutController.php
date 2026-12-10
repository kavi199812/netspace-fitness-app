<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\PlanDay;
use App\Models\Routine;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use App\Models\WorkoutSet;
use App\Services\WorkoutPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WorkoutController extends Controller
{
    private const MAX_ROUTINES = 50;

    /** The customer's own calendar date, like the food log. */
    private const DATE = ['date_format:Y-m-d', 'after_or_equal:-1 year', 'before_or_equal:+2 days'];

    public function __construct(private readonly WorkoutPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $perWorkout = fn (string $expr) => WorkoutSet::query()
            ->selectRaw($expr)
            ->join('workout_exercises', 'workout_exercises.id', '=', 'workout_sets.workout_exercise_id')
            ->whereColumn('workout_exercises.workout_id', 'workouts.id');

        $page = Workout::query()
            ->select('workouts.*')
            ->where('user_id', $request->user()->id)
            ->withCount('workoutExercises as exercise_count')
            ->addSelect([
                'set_count' => $perWorkout('COUNT(*)'),
                'volume_kg' => $perWorkout('COALESCE(SUM(workout_sets.weight_kg * workout_sets.reps), 0)'),
            ])
            ->orderByDesc('performed_on')
            ->orderByDesc('id')
            ->simplePaginate(15);

        return response()->json([
            'workouts' => collect($page->items())->map(fn (Workout $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'performed_on' => $w->performed_on->toDateString(),
                'finished' => $w->finished_at !== null,
                'exercise_count' => (int) $w->exercise_count,
                'set_count' => (int) $w->set_count,
                'volume_kg' => round((float) $w->volume_kg, 1),
            ])->values(),
            'has_more' => $page->hasMorePages(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'performed_on' => ['required', ...self::DATE],
            'name' => ['nullable', 'string', 'max:80'],
            'routine_id' => ['nullable', 'integer'],
            'plan_day_id' => ['nullable', 'integer'],
        ]);

        if (! empty($data['routine_id']) && ! empty($data['plan_day_id'])) {
            throw ValidationException::withMessages(['plan_day_id' => 'Choose a routine or a plan day, not both.']);
        }

        $routine = null;
        if (! empty($data['routine_id'])) {
            $routine = Routine::visibleTo($user)->with('exercises')->find($data['routine_id']);
            if (! $routine) {
                throw ValidationException::withMessages(['routine_id' => 'That routine was not found.']);
            }
        }

        // A day from the customer's own coach plan: remembered on the workout, so it can be counted as done.
        $planDay = null;
        if (! empty($data['plan_day_id'])) {
            $planDay = PlanDay::with('exercises')
                ->whereHas('plan', fn ($q) => $q->where('user_id', $user->id))
                ->find($data['plan_day_id']);

            if (! $planDay) {
                throw ValidationException::withMessages(['plan_day_id' => 'That plan day was not found.']);
            }
            if ($planDay->exercises->isEmpty()) {
                throw ValidationException::withMessages(['plan_day_id' => 'That is a rest day: there is nothing to start.']);
            }
        }

        $workout = DB::transaction(function () use ($user, $data, $routine, $planDay) {
            $workout = Workout::create([
                'user_id' => $user->id,
                'routine_id' => $routine?->id,
                'plan_day_id' => $planDay?->id,
                'name' => $data['name'] ?? $routine?->name ?? ($planDay ? ($planDay->title ?: $planDay->weekdayName().' workout') : null),
                'performed_on' => $data['performed_on'],
            ]);

            foreach ($routine?->exercises ?? $planDay?->exercises ?? [] as $item) {
                $workout->workoutExercises()->create([
                    'exercise_id' => $item->exercise_id,
                    'position' => $item->position,
                    'target_sets' => $item->target_sets,
                    'target_reps' => $item->target_reps,
                    'note' => $item->note, // coach's remark (routines have none)
                    'video_url' => $item->video_url, // coach's demo video
                ]);
            }

            return $workout;
        });

        return response()->json(['workout' => $this->presenter->detail($workout)], 201);
    }

    public function show(Request $request, Workout $workout): JsonResponse
    {
        $this->authorizeOwner($request, $workout);

        return response()->json(['workout' => $this->presenter->detail($workout)]);
    }

    public function update(Request $request, Workout $workout): JsonResponse
    {
        $this->authorizeOwner($request, $workout);

        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'performed_on' => ['sometimes', ...self::DATE],
            'finished' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('name', $data)) {
            $workout->name = $data['name'] === null ? null : trim($data['name']);
        }
        if (array_key_exists('notes', $data)) {
            $workout->notes = $data['notes'];
        }
        if (isset($data['performed_on'])) {
            $workout->performed_on = $data['performed_on'];
        }
        if (array_key_exists('finished', $data)) {
            $workout->finished_at = $data['finished'] ? ($workout->finished_at ?? now()) : null;
        }

        $workout->save();

        return response()->json(['workout' => $this->presenter->detail($workout)]);
    }

    public function destroy(Request $request, Workout $workout): JsonResponse
    {
        $this->authorizeOwner($request, $workout);

        $workout->delete();

        return response()->json(['ok' => true]);
    }

    public function addExercise(Request $request, Workout $workout): JsonResponse
    {
        $this->authorizeOwner($request, $workout);

        $data = $request->validate(['exercise_id' => ['required', 'integer']]);

        $exercise = Exercise::visibleTo($request->user())->find($data['exercise_id']);
        if (! $exercise) {
            throw ValidationException::withMessages(['exercise_id' => 'That exercise was not found.']);
        }

        if ($workout->workoutExercises()->count() >= Workout::MAX_EXERCISES) {
            throw ValidationException::withMessages(['exercise_id' => 'A workout can have at most '.Workout::MAX_EXERCISES.' exercises.']);
        }

        $entry = $workout->workoutExercises()->create([
            'exercise_id' => $exercise->id,
            'position' => ((int) $workout->workoutExercises()->max('position')) + 1,
        ]);

        return response()->json(['exercise' => $this->presenter->exercise($workout, $entry)], 201);
    }

    /** Turn what was actually done into a reusable routine. */
    public function saveAsRoutine(Request $request, Workout $workout): JsonResponse
    {
        $this->authorizeOwner($request, $workout);
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'level' => ['nullable', 'in:'.implode(',', Routine::LEVELS)],
            'place' => ['nullable', 'in:'.implode(',', Routine::PLACES)],
        ]);

        $workout->load(['workoutExercises.exercise', 'workoutExercises.sets']);

        if ($workout->workoutExercises->isEmpty()) {
            throw ValidationException::withMessages(['name' => 'Add at least one exercise before saving a routine.']);
        }
        if (Routine::where('user_id', $user->id)->count() >= self::MAX_ROUTINES) {
            throw ValidationException::withMessages(['name' => 'You have reached the limit of saved routines.']);
        }

        $routine = DB::transaction(function () use ($user, $data, $workout) {
            $routine = Routine::create([
                'user_id' => $user->id,
                'name' => trim($data['name']),
                'level' => $data['level'] ?? null,
                'place' => $data['place'] ?? null,
            ]);

            foreach ($workout->workoutExercises as $i => $we) {
                $first = $we->sets->first();

                $routine->exercises()->create([
                    'exercise_id' => $we->exercise_id,
                    'position' => $i + 1,
                    'target_sets' => max(1, min(10, $we->sets->count() ?: ($we->target_sets ?? 3))),
                    'target_reps' => match ($we->exercise->tracking) {
                        'time' => $first?->duration_sec ? $first->duration_sec.' s' : $we->target_reps,
                        default => $first?->reps ? (string) $first->reps : $we->target_reps,
                    },
                ]);
            }

            return $routine->load('exercises.exercise');
        });

        return response()->json(['routine' => $routine->toSpa()], 201);
    }

    private function authorizeOwner(Request $request, Workout $workout): void
    {
        abort_unless($workout->user_id === $request->user()->id, 404);
    }
}
