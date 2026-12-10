<?php

namespace App\Services;

use App\Models\WorkoutSet;

final class WorkoutStats
{
    /** Estimated one-rep max (Epley formula): a guide for comparing sets, not a promise. */
    public static function oneRepMax(float $weightKg, int $reps): float
    {
        if ($weightKg <= 0 || $reps <= 0) {
            return 0.0;
        }

        return $reps === 1 ? round($weightKg, 1) : round($weightKg * (1 + $reps / 30), 1);
    }

    /** Total kg lifted: sum of weight x reps. */
    public static function volume(iterable $sets): float
    {
        $total = 0.0;

        /** @var WorkoutSet $set */
        foreach ($sets as $set) {
            $total += ($set->weight_kg ?? 0) * ($set->reps ?? 0);
        }

        return round($total, 1);
    }
}
