<?php

namespace App\Services\Scanning;

use App\Contracts\PlateScanner;

/** Canned sample plates so the whole scan flow can be built and tested without an API key. */
class MockPlateScanner implements PlateScanner
{
    public function scan(string $imageBytes, string $mediaType): ScanReport
    {
        if (! app()->runningUnitTests()) {
            usleep(800_000); // feel like a real network call in local development
        }

        $samples = [
            [
                'is_food' => true,
                'notes' => 'Sample data (mock scanner). Coconut milk and oil amounts are guessed.',
                'items' => [
                    ['name' => 'Red rice', 'portion_grams' => 200, 'calories' => 260, 'protein_g' => 5.5, 'carbs_g' => 56, 'fat_g' => 1.8, 'confidence' => 'high'],
                    ['name' => 'Dhal curry', 'portion_grams' => 100, 'calories' => 130, 'protein_g' => 7, 'carbs_g' => 16, 'fat_g' => 4.5, 'confidence' => 'medium'],
                    ['name' => 'Pol sambol', 'portion_grams' => 30, 'calories' => 90, 'protein_g' => 1, 'carbs_g' => 4, 'fat_g' => 8, 'confidence' => 'medium'],
                    ['name' => 'Fish ambul thiyal', 'portion_grams' => 80, 'calories' => 140, 'protein_g' => 18, 'carbs_g' => 2, 'fat_g' => 6, 'confidence' => 'low'],
                ],
            ],
            [
                'is_food' => true,
                'notes' => 'Sample data (mock scanner).',
                'items' => [
                    ['name' => 'Chicken kottu', 'portion_grams' => 350, 'calories' => 640, 'protein_g' => 32, 'carbs_g' => 70, 'fat_g' => 24, 'confidence' => 'medium'],
                    ['name' => 'Gravy', 'portion_grams' => 60, 'calories' => 70, 'protein_g' => 2, 'carbs_g' => 6, 'fat_g' => 4, 'confidence' => 'low'],
                ],
            ],
            [
                'is_food' => true,
                'notes' => 'Sample data (mock scanner).',
                'items' => [
                    ['name' => 'String hoppers', 'portion_grams' => 150, 'calories' => 210, 'protein_g' => 4, 'carbs_g' => 46, 'fat_g' => 1, 'confidence' => 'high'],
                    ['name' => 'Egg curry', 'portion_grams' => 120, 'calories' => 190, 'protein_g' => 12, 'carbs_g' => 4, 'fat_g' => 14, 'confidence' => 'medium'],
                    ['name' => 'Seeni sambol', 'portion_grams' => 25, 'calories' => 60, 'protein_g' => 1, 'carbs_g' => 9, 'fat_g' => 2.5, 'confidence' => 'medium'],
                ],
            ],
        ];

        return new ScanReport(
            result: ScanResult::normalize($samples[crc32($imageBytes) % count($samples)]),
            model: 'mock',
        );
    }
}
