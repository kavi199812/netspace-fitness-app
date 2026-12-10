<?php

namespace Tests\Unit;

use App\Services\NutritionCalculator;
use PHPUnit\Framework\TestCase;

class NutritionCalculatorTest extends TestCase
{
    public function test_maintenance_for_a_sedentary_man(): void
    {
        // BMR = 10*80 + 6.25*180 - 5*30 + 5 = 1780; x1.2 = 2136 -> 2140
        $r = NutritionCalculator::suggest('male', 30, 180, 80, 'sedentary', 'maintain');

        $this->assertSame(1780, $r['bmr']);
        $this->assertSame(2136, $r['tdee']);
        $this->assertSame(2140, $r['calories']);
        $this->assertSame(144, $r['protein_g']); // 1.8 g per kg
        $this->assertSame(59, $r['fat_g']);      // 25% of calories
        $this->assertSame(258, $r['carbs_g']);   // the remaining calories
        $this->assertFalse($r['floored']);
    }

    public function test_goal_adjusts_calories(): void
    {
        $lose = NutritionCalculator::suggest('male', 30, 180, 80, 'sedentary', 'lose');
        $gain = NutritionCalculator::suggest('male', 30, 180, 80, 'sedentary', 'gain');

        $this->assertSame(1640, $lose['calories']); // 2136 - 500
        $this->assertSame(2440, $gain['calories']); // 2136 + 300
    }

    public function test_calories_never_go_below_the_safety_floor(): void
    {
        $r = NutritionCalculator::suggest('female', 40, 150, 45, 'sedentary', 'lose');

        $this->assertSame(1200, $r['calories']);
        $this->assertTrue($r['floored']);
        $this->assertSame(81, $r['protein_g']);
        $this->assertGreaterThanOrEqual(0, $r['carbs_g']);
    }

    public function test_macros_add_up_to_roughly_the_calories(): void
    {
        $r = NutritionCalculator::suggest('female', 28, 165, 62, 'moderate', 'maintain');
        $kcal = $r['protein_g'] * 4 + $r['carbs_g'] * 4 + $r['fat_g'] * 9;

        $this->assertEqualsWithDelta($r['calories'], $kcal, 15);
    }
}
