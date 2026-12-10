<?php

namespace App\Http\Controllers;

use App\Models\NutritionProfile;
use App\Services\NutritionCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GoalsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json($this->payload($request->user()->nutritionProfile));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'calories' => ['required', 'integer', 'min:800', 'max:6000'],
            'protein_g' => ['required', 'integer', 'min:0', 'max:500'],
            'carbs_g' => ['required', 'integer', 'min:0', 'max:1000'],
            'fat_g' => ['required', 'integer', 'min:0', 'max:400'],
            'profile' => ['nullable', 'array'],
            'profile.sex' => ['nullable', Rule::in(['male', 'female'])],
            'profile.age' => ['nullable', 'integer', 'min:'.NutritionCalculator::MIN_AGE, 'max:100'],
            'profile.height_cm' => ['nullable', 'numeric', 'min:120', 'max:230'],
            'profile.weight_kg' => ['nullable', 'numeric', 'min:35', 'max:300'],
            'profile.activity' => ['nullable', Rule::in(array_keys(NutritionCalculator::ACTIVITY))],
            'profile.goal' => ['nullable', Rule::in(array_keys(NutritionCalculator::GOALS))],
        ]);

        $profile = $data['profile'] ?? [];

        $saved = NutritionProfile::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'calories' => $data['calories'],
                'protein_g' => $data['protein_g'],
                'carbs_g' => $data['carbs_g'],
                'fat_g' => $data['fat_g'],
                'sex' => $profile['sex'] ?? null,
                'age' => $profile['age'] ?? null,
                'height_cm' => $profile['height_cm'] ?? null,
                'weight_kg' => $profile['weight_kg'] ?? null,
                'activity' => $profile['activity'] ?? null,
                'goal' => $profile['goal'] ?? null,
            ],
        );

        return response()->json($this->payload($saved));
    }

    /** Suggests targets from body details. Nothing is saved until the customer presses Save. */
    public function calculate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sex' => ['required', Rule::in(['male', 'female'])],
            'age' => ['required', 'integer', 'min:'.NutritionCalculator::MIN_AGE, 'max:100'],
            'height_cm' => ['required', 'numeric', 'min:120', 'max:230'],
            'weight_kg' => ['required', 'numeric', 'min:35', 'max:300'],
            'activity' => ['required', Rule::in(array_keys(NutritionCalculator::ACTIVITY))],
            'goal' => ['required', Rule::in(array_keys(NutritionCalculator::GOALS))],
        ], [
            'age.min' => 'The calculator is for adults (18+). Please ask a doctor or dietitian for targets.',
        ]);

        return response()->json([
            'suggestion' => NutritionCalculator::suggest(
                $data['sex'],
                (int) $data['age'],
                (float) $data['height_cm'],
                (float) $data['weight_kg'],
                $data['activity'],
                $data['goal'],
            ),
        ]);
    }

    private function payload(?NutritionProfile $profile): array
    {
        return [
            'goals' => $profile?->goals(),
            'profile' => $profile?->details(),
        ];
    }
}
