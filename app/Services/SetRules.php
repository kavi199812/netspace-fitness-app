<?php

namespace App\Services;

/** Which numbers a set needs depends on how the exercise is tracked. */
final class SetRules
{
    /** @return array<string, list<string>> validation rules */
    public static function for(string $tracking, bool $creating): array
    {
        $req = $creating ? 'required' : 'sometimes';

        return match ($tracking) {
            'weight_reps' => [
                'reps' => [$req, 'integer', 'min:0', 'max:1000'],
                'weight_kg' => [$req, 'numeric', 'min:0', 'max:1000'],
            ],
            'reps' => [
                'reps' => [$req, 'integer', 'min:0', 'max:1000'],
            ],
            default => [ // time
                'duration_sec' => [$req, 'integer', 'min:0', 'max:86400'],
            ],
        };
    }

    /** Only the columns that make sense for this tracking type, rounded. */
    public static function clean(string $tracking, array $data): array
    {
        $out = [];

        if (in_array($tracking, ['weight_reps', 'reps'], true) && array_key_exists('reps', $data)) {
            $out['reps'] = (int) $data['reps'];
        }
        if ($tracking === 'weight_reps' && array_key_exists('weight_kg', $data)) {
            $out['weight_kg'] = round((float) $data['weight_kg'], 2);
        }
        if ($tracking === 'time' && array_key_exists('duration_sec', $data)) {
            $out['duration_sec'] = (int) $data['duration_sec'];
        }

        return $out;
    }
}
