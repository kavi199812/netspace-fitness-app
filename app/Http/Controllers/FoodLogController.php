<?php

namespace App\Http\Controllers;

use App\Models\FoodLogEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class FoodLogController extends Controller
{
    /** One day of the log, with totals and the customer's goals for the progress bars. */
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? now()->toDateString();
        $user = $request->user();

        $entries = FoodLogEntry::query()
            ->where('user_id', $user->id)
            ->whereDate('eaten_on', $date)
            ->orderBy('id')
            ->get();

        return response()->json([
            'date' => $date,
            'entries' => $entries->map->toSpa()->values(),
            'totals' => FoodLogEntry::totals($entries),
            'goals' => $user->nutritionProfile?->goals(),
        ]);
    }

    /** Calories per day for the last N days (days with no entries count as 0). */
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', 'integer', 'min:1', 'max:31'],
        ]);

        $user = $request->user();
        $days = (int) ($data['days'] ?? 7);
        $to = Carbon::parse($data['to'] ?? now()->toDateString())->startOfDay();
        $from = $to->copy()->subDays($days - 1);

        $sums = FoodLogEntry::query()
            ->where('user_id', $user->id)
            ->whereBetween('eaten_on', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('eaten_on, SUM(calories) AS calories')
            ->groupBy('eaten_on')
            ->pluck('calories', 'eaten_on');

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i)->toDateString();
            $series[] = ['date' => $day, 'calories' => (int) ($sums[$day] ?? 0)];
        }

        return response()->json([
            'days' => $series,
            'goal_calories' => $user->nutritionProfile?->calories,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'eaten_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-1 year', 'before_or_equal:+2 days'],
            'meal_type' => ['required', Rule::in(FoodLogEntry::MEAL_TYPES)],
            'name' => ['required', 'string', 'max:80'],
            'portion_grams' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'calories' => ['required', 'numeric', 'min:0', 'max:5000'],
            'protein_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'carbs_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'fat_g' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $entry = FoodLogEntry::create([
            'user_id' => $request->user()->id,
            'eaten_on' => $data['eaten_on'],
            'meal_type' => $data['meal_type'],
            'name' => trim($data['name']),
            'portion_grams' => isset($data['portion_grams']) ? round((float) $data['portion_grams'], 1) : null,
            'calories' => (int) round((float) $data['calories']),
            'protein_g' => round((float) ($data['protein_g'] ?? 0), 1),
            'carbs_g' => round((float) ($data['carbs_g'] ?? 0), 1),
            'fat_g' => round((float) ($data['fat_g'] ?? 0), 1),
            'source' => 'manual',
        ]);

        return response()->json(['entry' => $entry->toSpa()], 201);
    }

    public function destroy(Request $request, FoodLogEntry $foodLogEntry): JsonResponse
    {
        abort_unless($foodLogEntry->user_id === $request->user()->id, 404);

        $foodLogEntry->delete();

        return response()->json(['ok' => true]);
    }
}
