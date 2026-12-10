<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanDay;

class PlanPresenter
{
    /** One line per plan for the "my plans" list. */
    public function summary(Plan $plan): array
    {
        $plan->loadMissing('days.exercises');

        return [
            'id' => $plan->id,
            'name' => $plan->name,
            'coach_name' => $plan->coach_name,
            'is_active' => $plan->is_active,
            'weeks' => $plan->weeks,
            'start_date' => $plan->start_date?->toDateString(),
            'notes' => $plan->notes,
            'training_days' => $plan->days->filter(fn (PlanDay $d) => $d->exercises->isNotEmpty())->count(),
        ];
    }

    /** The whole plan, for the editor. */
    public function full(Plan $plan): array
    {
        $plan->load('days.exercises.exercise');

        return $this->summary($plan) + [
            'days' => $plan->days->map(fn (PlanDay $day) => [
                'id' => $day->id,
                'weekday' => $day->weekday,
                'weekday_name' => $day->weekdayName(),
                'title' => $day->title,
                'notes' => $day->notes,
                'exercises' => $day->exercises->map->toSpa()->values(),
            ])->values(),
        ];
    }
}
