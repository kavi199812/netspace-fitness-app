<?php

namespace App\Http\Controllers;

use App\Models\Routine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoutineController extends Controller
{
    /** Built-in starter routines first, then the customer's own. */
    public function index(Request $request): JsonResponse
    {
        $routines = Routine::visibleTo($request->user())
            ->with('exercises.exercise')
            ->orderByRaw('user_id IS NULL DESC')
            ->orderBy('id')
            ->get();

        return response()->json(['routines' => $routines->map->toSpa()->values()]);
    }

    public function destroy(Request $request, Routine $routine): JsonResponse
    {
        abort_unless($routine->user_id === $request->user()->id, 404);

        $routine->delete();

        return response()->json(['ok' => true]);
    }
}
