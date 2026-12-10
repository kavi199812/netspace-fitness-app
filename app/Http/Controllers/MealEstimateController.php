<?php

namespace App\Http\Controllers;

use App\Contracts\MealEstimator;
use App\Models\FoodScan;
use App\Services\Scanning\ScanFailedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Type what you ate": the customer lists foods with weights, the AI works out the nutrition for each.
 * Free of credits (it is a tiny text-only call); the throttle on the route keeps the cost bounded.
 * The result is saved as a FoodScan (kind "text"), so the customer confirms it with the same
 * PATCH /scans/{id} as a photo scan.
 */
class MealEstimateController extends Controller
{
    public const MAX_FOODS = 10;

    public function store(Request $request, MealEstimator $estimator): JsonResponse
    {
        $data = $request->validate([
            'foods' => ['required', 'array', 'min:1', 'max:'.self::MAX_FOODS],
            'foods.*.name' => ['required', 'string', 'max:80'],
            'foods.*.grams' => ['required', 'numeric', 'gt:0', 'max:5000'],
        ]);

        // Rebuild from known keys, so nothing extra reaches the model.
        $foods = array_map(fn (array $f) => [
            'name' => trim(preg_replace('/\s+/', ' ', $f['name'])),
            'grams' => round((float) $f['grams'], 1),
        ], $data['foods']);

        set_time_limit(60);

        try {
            $report = $estimator->estimate($foods);

            if (! $report->result['is_food']) {
                throw new ScanFailedException("We couldn't recognise that as food. Check the names and try again.", 422, 'Entries contained no food.');
            }
        } catch (ScanFailedException $e) {
            Log::warning('Meal estimate failed', ['user_id' => $request->user()->id, 'detail' => $e->getMessage()]);

            return response()->json(['message' => $e->userMessage], $e->status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Something went wrong while calculating. Please try again.'], 500);
        }

        $scan = FoodScan::create([
            'user_id' => $request->user()->id,
            'kind' => 'text',
            'model' => $report->model,
            'input_tokens' => $report->inputTokens,
            'output_tokens' => $report->outputTokens,
            'result' => $report->result,
        ]);

        return response()->json(['scan' => ['id' => $scan->id, 'result' => $scan->result]], 201);
    }
}
