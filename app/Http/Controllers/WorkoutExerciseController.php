<?php

namespace App\Http\Controllers;

use App\Models\WorkoutExercise;
use App\Services\SetRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class WorkoutExerciseController extends Controller
{
    public function destroy(Request $request, WorkoutExercise $workoutExercise): JsonResponse
    {
        $this->authorizeOwner($request, $workoutExercise);

        $workoutExercise->delete();

        return response()->json(['ok' => true]);
    }

    public function storeSet(Request $request, WorkoutExercise $workoutExercise): JsonResponse
    {
        $this->authorizeOwner($request, $workoutExercise);

        $tracking = $workoutExercise->exercise->tracking;
        $data = SetRules::clean($tracking, $request->validate(SetRules::for($tracking, creating: true)));

        if ($workoutExercise->sets()->count() >= WorkoutExercise::MAX_SETS) {
            throw ValidationException::withMessages(['reps' => 'That is the most sets we can log for one exercise.']);
        }

        $set = $workoutExercise->sets()->create($data + [
            'set_number' => ((int) $workoutExercise->sets()->max('set_number')) + 1,
        ]);

        return response()->json(['set' => $set->toSpa()], 201);
    }

    private function authorizeOwner(Request $request, WorkoutExercise $workoutExercise): void
    {
        abort_unless($workoutExercise->workout->user_id === $request->user()->id, 404);
    }
}
