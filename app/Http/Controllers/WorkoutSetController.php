<?php

namespace App\Http\Controllers;

use App\Models\WorkoutSet;
use App\Services\SetRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkoutSetController extends Controller
{
    public function update(Request $request, WorkoutSet $workoutSet): JsonResponse
    {
        $this->authorizeOwner($request, $workoutSet);

        $tracking = $workoutSet->workoutExercise->exercise->tracking;
        $data = SetRules::clean($tracking, $request->validate(SetRules::for($tracking, creating: false)));

        $workoutSet->update($data);

        return response()->json(['set' => $workoutSet->toSpa()]);
    }

    public function destroy(Request $request, WorkoutSet $workoutSet): JsonResponse
    {
        $this->authorizeOwner($request, $workoutSet);

        $workoutSet->delete();

        return response()->json(['ok' => true]);
    }

    private function authorizeOwner(Request $request, WorkoutSet $workoutSet): void
    {
        abort_unless($workoutSet->workoutExercise->workout->user_id === $request->user()->id, 404);
    }
}
