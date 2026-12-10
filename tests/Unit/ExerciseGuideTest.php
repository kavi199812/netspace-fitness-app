<?php

namespace Tests\Unit;

use App\Support\ExerciseGuide;
use App\Support\WorkoutLibrary;
use PHPUnit\Framework\TestCase;

class ExerciseGuideTest extends TestCase
{
    public function test_every_built_in_exercise_has_a_guide_and_nothing_extra(): void
    {
        $libraryNames = array_column(WorkoutLibrary::EXERCISES, 0);
        $guideNames = array_keys(ExerciseGuide::GUIDE);

        $this->assertSame([], array_values(array_diff($libraryNames, $guideNames)), 'Exercises without a how-to guide');
        $this->assertSame([], array_values(array_diff($guideNames, $libraryNames)), 'Guides for exercises that do not exist (typo in the name?)');
    }

    public function test_guides_are_complete_and_readable(): void
    {
        foreach (ExerciseGuide::GUIDE as $name => [$steps, $tips]) {
            $this->assertGreaterThanOrEqual(3, count($steps), "{$name}: too few steps");
            $this->assertLessThanOrEqual(6, count($steps), "{$name}: too many steps");
            $this->assertGreaterThanOrEqual(1, count($tips), "{$name}: needs a tip");

            foreach ([...$steps, ...$tips] as $line) {
                $this->assertIsString($line);
                $this->assertNotSame('', trim($line), "{$name}: empty line");
                $this->assertLessThanOrEqual(260, mb_strlen($line), "{$name}: line too long for a phone screen");
            }
        }
    }

    public function test_for_returns_steps_and_tips_or_null(): void
    {
        $squat = ExerciseGuide::for('Squat');

        $this->assertSame(['steps', 'tips'], array_keys($squat));
        $this->assertNotEmpty($squat['steps']);
        $this->assertNull(ExerciseGuide::for('Not a real exercise'));
    }
}
