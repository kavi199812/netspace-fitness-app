<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\Exercise;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExerciseGuidesTest extends TestCase
{
    use RefreshDatabase;

    private const YOUTUBE = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);

        return $user;
    }

    private function builtIn(string $name): Exercise
    {
        return Exercise::whereNull('user_id')->where('name', $name)->firstOrFail();
    }

    private function customBody(array $extra = []): array
    {
        return $extra + ['name' => 'Sandbag carry', 'muscle_group' => 'full_body', 'equipment' => 'other', 'tracking' => 'time'];
    }

    private function create(User $user, array $extra = []): int
    {
        return $this->actingAs($user)->postJson('/api/exercises', $this->customBody($extra))->assertCreated()->json('exercise.id');
    }

    // ---------------------------------------------------------- built-in

    public function test_a_built_in_exercise_explains_how_to_do_it(): void
    {
        $user = $this->approvedUser();

        $e = $this->actingAs($user)->getJson('/api/exercises/'.$this->builtIn('Squat')->id)->assertOk()->json('exercise');

        $this->assertSame('Squat', $e['name']);
        $this->assertFalse($e['custom']);
        $this->assertGreaterThanOrEqual(3, count($e['steps']));
        $this->assertNotEmpty($e['tips']);
        $this->assertNull($e['video_url']);
    }

    public function test_every_built_in_exercise_has_steps_in_the_database(): void
    {
        $this->assertSame(0, Exercise::whereNull('user_id')->whereNull('steps')->count());
        $this->assertSame(0, Exercise::whereNull('user_id')->whereNull('tips')->count());
    }

    public function test_the_list_stays_light_without_the_long_text(): void
    {
        $list = $this->actingAs($this->approvedUser())->getJson('/api/exercises?q=squat')->json('exercises');

        $this->assertArrayNotHasKey('steps', $list[0]);
        $this->assertArrayNotHasKey('tips', $list[0]);
    }

    public function test_built_in_exercises_cannot_be_edited_by_customers(): void
    {
        $this->actingAs($this->approvedUser())
            ->patchJson('/api/exercises/'.$this->builtIn('Squat')->id, ['video_url' => self::YOUTUBE])->assertNotFound();

        $this->assertNull($this->builtIn('Squat')->video_url);
    }

    public function test_guides_need_an_approved_account(): void
    {
        $pending = User::factory()->create();
        $id = $this->builtIn('Squat')->id;

        $this->actingAs($pending)->getJson("/api/exercises/{$id}")->assertForbidden();
        $this->actingAs($pending)->patchJson("/api/exercises/{$id}", ['video_url' => self::YOUTUBE])->assertForbidden();
    }

    // ------------------------------------------------------ own exercises

    public function test_a_custom_exercise_can_have_steps_and_a_video(): void
    {
        $user = $this->approvedUser();

        $id = $this->create($user, ['video_url' => self::YOUTUBE, 'how_to' => "1. Pick up the bag\n- Walk 20 metres\n\n  3) Put it down  \n"]);

        $e = $this->actingAs($user)->getJson("/api/exercises/{$id}")->assertOk()->json('exercise');
        $this->assertTrue($e['custom']);
        $this->assertSame(self::YOUTUBE, $e['video_url']);
        $this->assertSame(['Pick up the bag', 'Walk 20 metres', 'Put it down'], $e['steps']);
        $this->assertSame([], $e['tips']);
    }

    public function test_other_customers_cannot_see_or_change_my_exercise(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $id = $this->create($me, ['how_to' => 'Secret step']);

        $this->actingAs($other)->getJson("/api/exercises/{$id}")->assertNotFound();
        $this->actingAs($other)->patchJson("/api/exercises/{$id}", ['how_to' => 'Hacked'])->assertNotFound();
        $this->assertSame(['Secret step'], Exercise::find($id)->steps);
    }

    public function test_editing_and_clearing_steps_and_video(): void
    {
        $user = $this->approvedUser();
        $id = $this->create($user, ['video_url' => self::YOUTUBE, 'how_to' => 'One']);

        $this->actingAs($user)->patchJson("/api/exercises/{$id}", ['how_to' => "Step A\nStep B"])
            ->assertOk()->assertJsonPath('exercise.steps', ['Step A', 'Step B'])->assertJsonPath('exercise.video_url', self::YOUTUBE);

        $this->actingAs($user)->patchJson("/api/exercises/{$id}", ['video_url' => null])
            ->assertOk()->assertJsonPath('exercise.video_url', null)->assertJsonPath('exercise.steps', ['Step A', 'Step B']);

        $this->actingAs($user)->patchJson("/api/exercises/{$id}", ['how_to' => ''])
            ->assertOk()->assertJsonPath('exercise.steps', []);
    }

    public function test_video_links_must_be_https_urls(): void
    {
        $user = $this->approvedUser();
        $id = $this->create($user);

        foreach (['http://youtube.com/watch?v=abc', 'javascript:alert(1)', 'ftp://example.com/v.mp4', 'not a url', 'youtube.com/watch?v=abc', 'data:text/html,<script>1</script>', 'https://example.com/'.str_repeat('a', 250)] as $bad) {
            $this->actingAs($user)->patchJson("/api/exercises/{$id}", ['video_url' => $bad])->assertUnprocessable()->assertJsonValidationErrors('video_url');
            $this->actingAs($user)->postJson('/api/exercises', $this->customBody(['name' => 'Move '.md5($bad), 'video_url' => $bad]))->assertUnprocessable();
        }

        $this->actingAs($user)->patchJson("/api/exercises/{$id}", ['video_url' => 'https://youtu.be/dQw4w9WgXcQ'])->assertOk();
        $this->assertNull($this->builtIn('Squat')->video_url);
    }

    public function test_steps_are_capped(): void
    {
        $steps = Exercise::stepsFromText(implode("\n", array_map(fn ($i) => "Step {$i}", range(1, 15))));
        $this->assertCount(12, $steps);

        $long = Exercise::stepsFromText(str_repeat('x', 500));
        $this->assertSame(200, mb_strlen($long[0]));

        $this->assertSame([], Exercise::stepsFromText(null));
        $this->assertSame([], Exercise::stepsFromText("  \n\n  "));
    }

    // ------------------------------------------------------ coach's video

    private function dayWithExercise(User $user, array $extra = []): array
    {
        $plan = $this->actingAs($user)->postJson('/api/plans', ['name' => 'Coach plan'])->assertCreated()->json('plan');
        $day = $plan['days'][0]['id'];
        $entry = $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $this->builtIn('Squat')->id] + $extra)->assertCreated()->json('exercise');

        return [$plan, $day, $entry];
    }

    public function test_the_coach_video_is_kept_on_the_plan_exercise(): void
    {
        $user = $this->approvedUser();

        [, , $entry] = $this->dayWithExercise($user, ['video_url' => self::YOUTUBE]);
        $this->assertSame(self::YOUTUBE, $entry['video_url']);

        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$entry['id']}", ['video_url' => 'https://youtu.be/abcdefghijk'])
            ->assertOk()->assertJsonPath('exercise.video_url', 'https://youtu.be/abcdefghijk');
        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$entry['id']}", ['video_url' => null])
            ->assertOk()->assertJsonPath('exercise.video_url', null);

        foreach (['http://example.com/v', 'javascript:alert(1)', 'nope'] as $bad) {
            $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$entry['id']}", ['video_url' => $bad])->assertUnprocessable();
        }
    }

    public function test_adding_a_plan_exercise_rejects_an_unsafe_video_link(): void
    {
        $user = $this->approvedUser();
        $plan = $this->actingAs($user)->postJson('/api/plans', ['name' => 'Coach plan'])->json('plan');
        $day = $plan['days'][0]['id'];

        $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $this->builtIn('Squat')->id, 'video_url' => 'javascript:alert(1)'])
            ->assertUnprocessable()->assertJsonValidationErrors('video_url');
    }

    public function test_copying_a_day_copies_the_coach_videos(): void
    {
        $user = $this->approvedUser();
        [$plan, $day] = $this->dayWithExercise($user, ['video_url' => self::YOUTUBE]);

        $copied = $this->actingAs($user)->postJson("/api/plan-days/{$day}/copy", ['weekdays' => [3]])->assertOk()->json('plan');

        $wednesday = collect($copied['days'])->firstWhere('weekday', 3);
        $this->assertSame(self::YOUTUBE, $wednesday['exercises'][0]['video_url']);
    }

    public function test_a_workout_started_from_the_plan_carries_the_coach_video(): void
    {
        $user = $this->approvedUser();
        [, $day] = $this->dayWithExercise($user, ['video_url' => self::YOUTUBE]);

        $workout = $this->actingAs($user)->postJson('/api/workouts', [
            'performed_on' => Carbon::now()->toDateString(),
            'plan_day_id' => $day,
        ])->assertCreated()->json('workout');

        $this->assertSame(self::YOUTUBE, $workout['exercises'][0]['video_url']);
        $this->actingAs($user)->getJson("/api/workouts/{$workout['id']}")->assertJsonPath('workout.exercises.0.video_url', self::YOUTUBE);
    }

    public function test_workouts_from_routines_or_scratch_have_no_coach_video(): void
    {
        $user = $this->approvedUser();
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => now()->toDateString()])->json('workout.id');

        $entry = $this->actingAs($user)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $this->builtIn('Plank')->id])->assertCreated();

        $entry->assertJsonPath('exercise.video_url', null);
    }
}
