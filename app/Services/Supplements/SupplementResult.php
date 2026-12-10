<?php

namespace App\Services\Supplements;

use App\Services\Scanning\ScanFailedException;

/**
 * Turns whatever the model returned for a supplement guide into a clean, bounded structure.
 * Even with structured outputs we never trust strings, enum values, or list lengths blindly.
 */
final class SupplementResult
{
    public const PRIORITIES = ['essential', 'helpful', 'optional'];

    public const STORES = [
        'iHerb',
        'Amazon',
        'Bodybuilding.com',
        'Myprotein',
        'GNC',
        'Official Brand Site',
    ];

    /** JSON schema given to the model (structured outputs: every field required, no extras). */
    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'title' => ['type' => 'string', 'description' => 'Short stack title, e.g. "Lean Muscle Essentials". Max 80 characters.'],
            'summary' => ['type' => 'string', 'description' => '2-3 practical sentences explaining why this stack fits the person. Max 320 characters.'],
            'food_first_note' => ['type' => 'string', 'description' => 'Short reminder on whole-food priorities before spending on supplements. Max 240 characters.'],
            'supplements' => [
                'type' => 'array',
                'description' => '3 to 6 evidence-based supplements ranked from most essential to optional.',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Supplement name, e.g. "Creatine Monohydrate" or "Whey Protein Isolate"'],
                        'category' => ['type' => 'string', 'description' => 'Short category, e.g. "Strength & Performance", "Protein", "Recovery", "Micronutrient"'],
                        'priority' => ['type' => 'string', 'enum' => self::PRIORITIES],
                        'why_for_you' => ['type' => 'string', 'description' => 'Personalized reason tied to their goal, diet, and training. Max 220 characters.'],
                        'dosage' => ['type' => 'string', 'description' => 'Typical evidence-based daily dose, e.g. "3-5 g daily". Max 100 characters.'],
                        'timing' => ['type' => 'string', 'description' => 'Best time to take it, e.g. "Any time of day with water or a meal". Max 120 characters.'],
                        'top_brands' => [
                            'type' => 'array',
                            'items' => ['type' => 'string'],
                            'description' => '2 to 3 globally trusted, reputable brands known for third-party testing (e.g. Optimum Nutrition, Thorne, NOW Foods, Myprotein, Dymatize).',
                        ],
                        'what_to_look_for' => ['type' => 'string', 'description' => 'Form, purity, or certification to check on the label (e.g. Creapure, NSF Certified for Sport, Informed Choice, USP). Max 180 characters.'],
                        'cautions' => ['type' => 'string', 'description' => 'Any specific caution or interaction note, or empty string if none. Max 180 characters.'],
                        'where_to_buy' => [
                            'type' => 'array',
                            'description' => '2 to 3 trusted global stores where this supplement can be bought.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'store' => ['type' => 'string', 'enum' => self::STORES],
                                    'search_query' => ['type' => 'string', 'description' => 'Clean product search phrase for that store, e.g. "Optimum Nutrition Micronized Creatine Monohydrate"'],
                                    'note' => ['type' => 'string', 'description' => 'Short buying note, e.g. "Ships worldwide with authenticity guarantee". Max 120 characters.'],
                                ],
                                'required' => ['store', 'search_query', 'note'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['name', 'category', 'priority', 'why_for_you', 'dosage', 'timing', 'top_brands', 'what_to_look_for', 'cautions', 'where_to_buy'],
                    'additionalProperties' => false,
                ],
            ],
            'avoid' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => 'Up to 4 supplements or ingredients this user should skip (e.g. proprietary fat burners, high-stim pre-workouts if caffeine sensitive).',
            ],
            'buying_tips' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => '3 to 4 practical global shopping tips (third-party testing seals, avoiding counterfeit sellers, checking serving cost).',
            ],
            'safety_disclaimer' => ['type' => 'string', 'description' => 'Brief non-medical disclaimer reminding them to check with a doctor if pregnant, under 18, or on medication. Max 240 characters.'],
        ],
        'required' => ['title', 'summary', 'food_first_note', 'supplements', 'avoid', 'buying_tips', 'safety_disclaimer'],
        'additionalProperties' => false,
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws ScanFailedException if the structure is unusable
     */
    public static function normalize(mixed $raw): array
    {
        if (! is_array($raw) || ! is_array($raw['supplements'] ?? null)) {
            throw new ScanFailedException('We could not read the supplement guide. Please try again.', 502, 'Model returned an unexpected structure.');
        }

        $supplements = [];

        foreach (array_slice($raw['supplements'], 0, 6) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $name = self::text($item['name'] ?? '', 80);

            if ($name === '') {
                continue;
            }

            $whereToBuy = [];
            if (is_array($item['where_to_buy'] ?? null)) {
                foreach (array_slice($item['where_to_buy'], 0, 3) as $shop) {
                    if (! is_array($shop)) {
                        continue;
                    }

                    $store = is_string($shop['store'] ?? null) && in_array($shop['store'], self::STORES, true)
                        ? $shop['store']
                        : 'iHerb';

                    $query = self::text($shop['search_query'] ?? '', 100) ?: $name;

                    $whereToBuy[] = [
                        'store' => $store,
                        'search_query' => $query,
                        'note' => self::text($shop['note'] ?? '', 120),
                    ];
                }
            }

            $supplements[] = [
                'name' => $name,
                'category' => self::text($item['category'] ?? '', 50) ?: 'General',
                'priority' => in_array($item['priority'] ?? null, self::PRIORITIES, true) ? $item['priority'] : 'helpful',
                'why_for_you' => self::text($item['why_for_you'] ?? '', 220),
                'dosage' => self::text($item['dosage'] ?? '', 100),
                'timing' => self::text($item['timing'] ?? '', 120),
                'top_brands' => self::textList($item['top_brands'] ?? [], 3, 50),
                'what_to_look_for' => self::text($item['what_to_look_for'] ?? '', 180),
                'cautions' => self::text($item['cautions'] ?? '', 180),
                'where_to_buy' => $whereToBuy,
            ];
        }

        if ($supplements === []) {
            throw new ScanFailedException('We could not build a supplement list. Please try again.', 502, 'Model returned zero valid supplements.');
        }

        return [
            'title' => self::text($raw['title'] ?? '', 80) ?: 'Your Supplement Guide',
            'summary' => self::text($raw['summary'] ?? '', 320),
            'food_first_note' => self::text($raw['food_first_note'] ?? '', 240),
            'supplements' => $supplements,
            'avoid' => self::textList($raw['avoid'] ?? [], 4, 180),
            'buying_tips' => self::textList($raw['buying_tips'] ?? [], 4, 180),
            'safety_disclaimer' => self::text($raw['safety_disclaimer'] ?? '', 240)
                ?: 'This guide is for general fitness information, not medical advice. Consult a doctor before starting new supplements, especially if you have a medical condition or take medication.',
        ];
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, $max) : '';
    }

    /** @return list<string> */
    private static function textList(mixed $value, int $max, int $length): array
    {
        if (! is_array($value)) {
            return [];
        }

        $out = [];

        foreach (array_slice($value, 0, $max) as $item) {
            $text = self::text($item, $length);

            if ($text !== '') {
                $out[] = $text;
            }
        }

        return $out;
    }
}
