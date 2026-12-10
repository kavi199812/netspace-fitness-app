<?php

namespace App\Services\Scanning;

/**
 * Turns whatever the model said about a gym machine into a clean, bounded structure.
 * Even with structured outputs we never trust strings or list lengths from a model blindly.
 */
final class MachineResult
{
    private const CONFIDENCE = ['low', 'medium', 'high'];

    private const LISTS = [
        'primary_muscles' => [4, 40],
        'secondary_muscles' => [4, 40],
        'how_to_use' => [8, 220],
        'setup_tips' => [4, 200],
        'common_mistakes' => [4, 200],
        'safety' => [3, 200],
    ];

    /** JSON schema given to the model (structured outputs: every field required, no extras). */
    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'is_gym_equipment' => ['type' => 'boolean', 'description' => 'false if the photos show no gym machine or exercise equipment'],
            'machine_name' => ['type' => 'string', 'description' => 'Common name, e.g. "Lat pulldown machine"'],
            'summary' => ['type' => 'string', 'description' => 'One or two sentences: what the machine is for. Max 200 characters.'],
            'primary_muscles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Main muscles worked, plain names like "Lats" or "Quadriceps"'],
            'secondary_muscles' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Helper muscles worked less'],
            'how_to_use' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Numbered-style steps, in order: adjust seat and pad, grip, move, breathe, return. 4 to 8 short steps.'],
            'setup_tips' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'How to adjust the machine to your body and choose a starting weight'],
            'common_mistakes' => ['type' => 'array', 'items' => ['type' => 'string']],
            'safety' => ['type' => 'array', 'items' => ['type' => 'string']],
            'suggested_sets_reps' => ['type' => 'string', 'description' => 'A general beginner starting point, e.g. "2-3 sets of 10-12 reps with a light weight". Max 120 characters.'],
            'exercises' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'name' => ['type' => 'string', 'description' => 'Exercise name; use an exact name from the provided library list when one fits'],
                        'how' => ['type' => 'string', 'description' => 'One short sentence on how this exercise is done on or with this machine. Max 160 characters.'],
                        'search_query' => ['type' => 'string', 'description' => 'A good YouTube search to find a form tutorial, e.g. "lat pulldown proper form beginner"'],
                    ],
                    'required' => ['name', 'how', 'search_query'],
                    'additionalProperties' => false,
                ],
            ],
            'confidence' => ['type' => 'string', 'enum' => self::CONFIDENCE],
        ],
        'required' => ['is_gym_equipment', 'machine_name', 'summary', 'primary_muscles', 'secondary_muscles', 'how_to_use', 'setup_tips', 'common_mistakes', 'safety', 'suggested_sets_reps', 'exercises', 'confidence'],
        'additionalProperties' => false,
    ];

    /**
     * @return array<string, mixed>
     *
     * @throws ScanFailedException if the structure is unusable
     */
    public static function normalize(mixed $raw): array
    {
        if (! is_array($raw) || ! array_key_exists('is_gym_equipment', $raw)) {
            throw new ScanFailedException('We could not read the result. Please try again.', 502, 'Model returned an unexpected structure.');
        }

        $name = self::text($raw['machine_name'] ?? '', 80);
        $isEquipment = (bool) $raw['is_gym_equipment'] && $name !== '';

        $result = [
            'is_gym_equipment' => $isEquipment,
            'machine_name' => $name,
            'summary' => self::text($raw['summary'] ?? '', 200),
            'suggested_sets_reps' => self::text($raw['suggested_sets_reps'] ?? '', 120),
            'confidence' => in_array($raw['confidence'] ?? null, self::CONFIDENCE, true) ? $raw['confidence'] : 'low',
        ];

        foreach (self::LISTS as $key => [$max, $length]) {
            $result[$key] = $isEquipment ? self::textList($raw[$key] ?? [], $max, $length) : [];
        }

        $result['exercises'] = [];

        if ($isEquipment && is_array($raw['exercises'] ?? null)) {
            foreach (array_slice($raw['exercises'], 0, 5) as $exercise) {
                $exName = is_array($exercise) ? self::text($exercise['name'] ?? '', 80) : '';

                if ($exName === '') {
                    continue;
                }

                $result['exercises'][] = [
                    'name' => $exName,
                    'how' => self::text($exercise['how'] ?? '', 160),
                    'search_query' => self::text($exercise['search_query'] ?? '', 100) ?: "{$exName} proper form",
                ];
            }
        }

        return $result;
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
