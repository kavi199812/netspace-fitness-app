<?php

namespace App\Http\Controllers;

use App\Models\PlanDayExercise;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PlanDayExerciseController extends Controller
{
    public function update(Request $request, PlanDayExercise $planDayExercise): JsonResponse
    {
        $this->authorizeOwner($request, $planDayExercise);

        $data = $request->validate([
            'target_sets' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'target_reps' => ['sometimes', 'nullable', 'string', 'max:16'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'video_url' => ['sometimes', 'nullable', 'string', 'max:255', 'url:https'],
        ]);

        foreach (['target_reps', 'note'] as $field) {
            if (array_key_exists($field, $data)) {
                $value = $data[$field] === null ? null : trim($data[$field]);
                $data[$field] = $value === '' ? null : $value;
            }
        }

        $planDayExercise->update($data);

        return response()->json(['exercise' => $planDayExercise->load('exercise')->toSpa()]);
    }

    /** Swap places with the neighbour above or below. */
    public function move(Request $request, PlanDayExercise $planDayExercise): JsonResponse
    {
        $this->authorizeOwner($request, $planDayExercise);

        $data = $request->validate(['direction' => ['required', 'in:up,down']]);
        $up = $data['direction'] === 'up';

        DB::transaction(function () use ($planDayExercise, $up) {
            $siblings = PlanDayExercise::where('plan_day_id', $planDayExercise->plan_day_id);
            $neighbour = $up
                ? (clone $siblings)->where('position', '<', $planDayExercise->position)->orderByDesc('position')->first()
                : (clone $siblings)->where('position', '>', $planDayExercise->position)->orderBy('position')->first();

            if ($neighbour) {
                [$a, $b] = [$planDayExercise->position, $neighbour->position];
                $planDayExercise->update(['position' => $b]);
                $neighbour->update(['position' => $a]);
            }
        });

        $ids = PlanDayExercise::where('plan_day_id', $planDayExercise->plan_day_id)->orderBy('position')->pluck('id');

        return response()->json(['order' => $ids]);
    }

    public function destroy(Request $request, PlanDayExercise $planDayExercise): JsonResponse
    {
        $this->authorizeOwner($request, $planDayExercise);

        $planDayExercise->delete();

        return response()->json(['ok' => true]);
    }

    private function authorizeOwner(Request $request, PlanDayExercise $planDayExercise): void
    {
        abort_unless($planDayExercise->planDay->plan->user_id === $request->user()->id, 404);
    }
}
