<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\PlanDay;
use App\Services\PlanPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanDayController extends Controller
{
    public function __construct(private readonly PlanPresenter $presenter) {}

    public function update(Request $request, PlanDay $planDay): JsonResponse
    {
        $this->authorizeOwner($request, $planDay);

        $data = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:80'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        foreach ($data as $field => $value) {
            $value = $value === null ? null : trim($value);
            $planDay->{$field} = $value === '' ? null : $value;
        }
        $planDay->save();

        return response()->json(['day' => ['id' => $planDay->id, 'title' => $planDay->title, 'notes' => $planDay->notes]]);
    }

    public function addExercise(Request $request, PlanDay $planDay): JsonResponse
    {
        $this->authorizeOwner($request, $planDay);

        $data = $request->validate([
            'exercise_id' => ['required', 'integer'],
            'target_sets' => ['nullable', 'integer', 'min:1', 'max:20'],
            'target_reps' => ['nullable', 'string', 'max:16'],
            'note' => ['nullable', 'string', 'max:255'],
            'video_url' => ['nullable', 'string', 'max:255', 'url:https'],
        ]);

        $exercise = Exercise::visibleTo($request->user())->find($data['exercise_id']);
        if (! $exercise) {
            throw ValidationException::withMessages(['exercise_id' => 'That exercise was not found.']);
        }

        if ($planDay->exercises()->count() >= PlanDay::MAX_EXERCISES) {
            throw ValidationException::withMessages(['exercise_id' => 'A day can have at most '.PlanDay::MAX_EXERCISES.' exercises.']);
        }

        $entry = $planDay->exercises()->create([
            'exercise_id' => $exercise->id,
            'position' => ((int) $planDay->exercises()->max('position')) + 1,
            'target_sets' => $data['target_sets'] ?? 3,
            'target_reps' => $this->clean($data['target_reps'] ?? null),
            'note' => $this->clean($data['note'] ?? null),
            'video_url' => $data['video_url'] ?? null,
        ]);

        return response()->json(['exercise' => $entry->load('exercise')->toSpa()], 201);
    }

    /** Copy this day (title, notes, exercises) onto other weekdays, replacing what they had. */
    public function copy(Request $request, PlanDay $planDay): JsonResponse
    {
        $this->authorizeOwner($request, $planDay);

        $data = $request->validate([
            'weekdays' => ['required', 'array', 'min:1', 'max:6'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct', 'not_in:'.$planDay->weekday],
        ]);

        $planDay->load('exercises');

        DB::transaction(function () use ($planDay, $data) {
            $targets = $planDay->plan->days()->whereIn('weekday', $data['weekdays'])->get();

            foreach ($targets as $target) {
                $target->exercises()->delete();
                $target->update(['title' => $planDay->title, 'notes' => $planDay->notes]);

                foreach ($planDay->exercises as $e) {
                    $target->exercises()->create($e->only(['exercise_id', 'position', 'target_sets', 'target_reps', 'note', 'video_url']));
                }
            }
        });

        return response()->json(['plan' => $this->presenter->full($planDay->plan)]);
    }

    private function authorizeOwner(Request $request, PlanDay $planDay): void
    {
        abort_unless($planDay->plan->user_id === $request->user()->id, 404);
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
