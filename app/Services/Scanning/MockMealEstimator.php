<?php

namespace App\Services\Scanning;

use App\Contracts\MealEstimator;

/** Plausible numbers for common foods, so the "type your meal" flow works locally without an API key. */
class MockMealEstimator implements MealEstimator
{
    /** kcal, protein, carbs, fat per 100 g. */
    private const PER_100G = [
        'rice' => [130, 2.7, 28, 0.3],
        'chicken' => [165, 31, 0, 3.6],
        'egg' => [155, 13, 1.1, 11],
        'dhal' => [116, 9, 20, 0.4],
        'fish' => [140, 22, 0, 5],
        'bread' => [265, 9, 49, 3.2],
        'banana' => [89, 1.1, 23, 0.3],
        'milk' => [61, 3.2, 4.8, 3.3],
    ];

    public function estimate(array $foods): ScanReport
    {
        if (! app()->runningUnitTests()) {
            usleep(600_000); // feel like a real network call in local development
        }

        $items = [];

        foreach ($foods as $food) {
            $per100 = [150, 5, 20, 5]; // unknown food: a middle-of-the-road guess
            $confidence = 'low';

            foreach (self::PER_100G as $word => $values) {
                if (str_contains(mb_strtolower($food['name']), $word)) {
                    $per100 = $values;
                    $confidence = 'high';
                    break;
                }
            }

            $f = $food['grams'] / 100;
            $items[] = [
                'name' => $food['name'],
                'portion_grams' => $food['grams'],
                'calories' => $per100[0] * $f,
                'protein_g' => $per100[1] * $f,
                'carbs_g' => $per100[2] * $f,
                'fat_g' => $per100[3] * $f,
                'confidence' => $confidence,
            ];
        }

        return new ScanReport(
            result: ScanResult::normalize(['is_food' => true, 'notes' => 'Sample data (mock estimator).', 'items' => $items]),
            model: 'mock',
        );
    }
}
