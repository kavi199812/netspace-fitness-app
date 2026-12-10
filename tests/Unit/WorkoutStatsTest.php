<?php

namespace Tests\Unit;

use App\Models\WorkoutSet;
use App\Services\SetRules;
use App\Services\WorkoutStats;
use PHPUnit\Framework\TestCase;

class WorkoutStatsTest extends TestCase
{
    public function test_estimated_one_rep_max_uses_epley(): void
    {
        $this->assertSame(116.7, WorkoutStats::oneRepMax(100, 5));
        $this->assertSame(80.0, WorkoutStats::oneRepMax(60, 10));
        $this->assertSame(100.0, WorkoutStats::oneRepMax(100, 1)); // one rep is the max itself
    }

    public function test_one_rep_max_is_zero_without_weight_or_reps(): void
    {
        $this->assertSame(0.0, WorkoutStats::oneRepMax(0, 10));
        $this->assertSame(0.0, WorkoutStats::oneRepMax(50, 0));
    }

    public function test_volume_is_weight_times_reps_and_ignores_empty_values(): void
    {
        $sets = [
            new WorkoutSet(['weight_kg' => 100, 'reps' => 5]),
            new WorkoutSet(['weight_kg' => 80.5, 'reps' => 8]),
            new WorkoutSet(['reps' => 12]),            // bodyweight: no weight
            new WorkoutSet(['duration_sec' => 45]),    // timed set
        ];

        $this->assertSame(1144.0, WorkoutStats::volume($sets));
    }

    public function test_set_rules_depend_on_how_the_exercise_is_tracked(): void
    {
        $this->assertSame(['reps', 'weight_kg'], array_keys(SetRules::for('weight_reps', true)));
        $this->assertSame(['reps'], array_keys(SetRules::for('reps', true)));
        $this->assertSame(['duration_sec'], array_keys(SetRules::for('time', true)));
        $this->assertContains('required', SetRules::for('reps', true)['reps']);
        $this->assertContains('sometimes', SetRules::for('reps', false)['reps']);
    }

    public function test_clean_keeps_only_relevant_columns(): void
    {
        $this->assertSame(['reps' => 8, 'weight_kg' => 42.5], SetRules::clean('weight_reps', ['reps' => '8', 'weight_kg' => '42.499', 'duration_sec' => 30]));
        $this->assertSame(['reps' => 12], SetRules::clean('reps', ['reps' => 12, 'weight_kg' => 20]));
        $this->assertSame(['duration_sec' => 45], SetRules::clean('time', ['reps' => 5, 'duration_sec' => 45]));
    }
}
