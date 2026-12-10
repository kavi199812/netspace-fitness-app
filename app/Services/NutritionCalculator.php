<?php

namespace App\Services;

/**
 * Suggests daily targets from body details (Mifflin-St Jeor, the usual estimate).
 * It is a starting point, not medical advice: the customer can change every number.
 */
final class NutritionCalculator
{
    public const ACTIVITY = ['sedentary' => 1.2, 'light' => 1.375, 'moderate' => 1.55, 'very' => 1.725];

    /** kcal per day added to maintenance. */
    public const GOALS = ['lose' => -500, 'maintain' => 0, 'gain' => 300];

    /** Calorie targets for people under 18 need a professional, so the calculator is adults-only. */
    public const MIN_AGE = 18;

    /** Never suggest less than this, even when the maths says so. */
    private const FLOOR = ['male' => 1500, 'female' => 1200];

    /**
     * @return array{calories: int, protein_g: int, carbs_g: int, fat_g: int, bmr: int, tdee: int, floored: bool}
     */
    public static function suggest(string $sex, int $age, float $heightCm, float $weightKg, string $activity, string $goal): array
    {
        $bmr = 10 * $weightKg + 6.25 * $heightCm - 5 * $age + ($sex === 'male' ? 5 : -161);
        $tdee = $bmr * self::ACTIVITY[$activity];
        $target = $tdee + self::GOALS[$goal];

        $floor = self::FLOOR[$sex];
        $calories = (int) (round(max($target, $floor) / 10) * 10);

        $protein = (int) round(1.8 * $weightKg);           // 1.8 g per kg body weight
        $fat = (int) round(0.25 * $calories / 9);          // 25% of calories
        $carbs = max(0, (int) round(($calories - $protein * 4 - $fat * 9) / 4)); // the rest

        return [
            'calories' => $calories,
            'protein_g' => $protein,
            'carbs_g' => $carbs,
            'fat_g' => $fat,
            'bmr' => (int) round($bmr),
            'tdee' => (int) round($tdee),
            'floored' => $target < $floor,
        ];
    }
}
