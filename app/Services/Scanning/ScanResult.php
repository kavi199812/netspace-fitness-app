<?php

namespace App\Services\Scanning;

/**
 * Turns whatever the model returned into a clean, bounded structure. Even with
 * structured outputs we never trust numbers or strings from a model blindly.
 */
final class ScanResult
{
    public const MAX_ITEMS = 15;

    private const CONFIDENCE = ['low', 'medium', 'high'];

    /** JSON schema given to the model (structured outputs: every field required, no extras). */
    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'is_food' => ['type' => 'boolean', 'description' => 'false if the photo shows no food or drink'],
            'items' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Short common name, e.g. "Red rice" or "Dhal curry"'],
                        'portion_grams' => ['type' => 'number', 'description' => 'Estimated portion in grams (millilitres for drinks)'],
                        'calories' => ['type' => 'number', 'description' => 'kcal for this portion'],
                        'protein_g' => ['type' => 'number'],
                        'carbs_g' => ['type' => 'number'],
                        'fat_g' => ['type' => 'number'],
                        'confidence' => ['type' => 'string', 'enum' => self::CONFIDENCE],
                    ],
                    'required' => ['name', 'portion_grams', 'calories', 'protein_g', 'carbs_g', 'fat_g', 'confidence'],
                    'additionalProperties' => false,
                ],
            ],
            'notes' => ['type' => 'string', 'description' => 'Short caveats, e.g. hidden oil or unclear portions. Max 200 characters.'],
        ],
        'required' => ['is_food', 'items', 'notes'],
        'additionalProperties' => false,
    ];

    /**
     * @return array{is_food: bool, items: list<array>, notes: string, totals: array}
     *
     * @throws ScanFailedException if the structure is unusable
     */
    public static function normalize(mixed $raw): array
    {
        if (! is_array($raw) || ! array_key_exists('is_food', $raw) || ! is_array($raw['items'] ?? null)) {
            throw new ScanFailedException('We could not read the result. Please try again.', 502, 'Model returned an unexpected structure.');
        }

        $isFood = (bool) $raw['is_food'];
        $items = [];

        if ($isFood) {
            foreach (array_slice($raw['items'], 0, self::MAX_ITEMS) as $item) {
                if (! is_array($item) || ! is_string($item['name'] ?? null) || trim($item['name']) === '') {
                    continue;
                }

                $items[] = [
                    'name' => mb_substr(trim($item['name']), 0, 80),
                    'portion_grams' => self::number($item['portion_grams'] ?? 0, 5000, 0),
                    'calories' => self::number($item['calories'] ?? 0, 5000, 0),
                    'protein_g' => self::number($item['protein_g'] ?? 0, 1000, 1),
                    'carbs_g' => self::number($item['carbs_g'] ?? 0, 1000, 1),
                    'fat_g' => self::number($item['fat_g'] ?? 0, 1000, 1),
                    'confidence' => in_array($item['confidence'] ?? null, self::CONFIDENCE, true) ? $item['confidence'] : 'low',
                ];
            }
        }

        $isFood = $isFood && $items !== [];

        return [
            'is_food' => $isFood,
            'items' => $items,
            'notes' => is_string($raw['notes'] ?? null) ? mb_substr(trim($raw['notes']), 0, 200) : '',
            'totals' => self::totals($items),
        ];
    }

    /** @param  list<array>  $items */
    public static function totals(array $items): array
    {
        return [
            'calories' => round(array_sum(array_column($items, 'calories'))),
            'protein_g' => round(array_sum(array_column($items, 'protein_g')), 1),
            'carbs_g' => round(array_sum(array_column($items, 'carbs_g')), 1),
            'fat_g' => round(array_sum(array_column($items, 'fat_g')), 1),
        ];
    }

    private static function number(mixed $value, float $max, int $decimals): float|int
    {
        $n = is_numeric($value) ? (float) $value : 0.0;
        $n = max(0.0, min($max, $n));

        return $decimals === 0 ? (int) round($n) : round($n, $decimals);
    }
}
