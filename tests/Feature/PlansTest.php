<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\Exercise;
use App\Models\Plan;
use App\Models\PlanDay;
use App\Models\User;
use App\Models\Workout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlansTest extends TestCase
{
    use RefreshDatabase;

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

    /** Monday of the current week: workouts on Monday and Tuesday are always allowed by the date rules. */
    private function monday(): Carbon
    {
        return now()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }

    private function newPlan(User $user, array $overrides = []): array
    {
        return $this->actingAs($user)->postJson('/api/plans', $overrides + ['name' => 'Coach Nimal plan'])->assertCreated()->json('plan');
    }

    private function dayId(array $plan, int $weekday): int
    {
        return collect($plan['days'])->firstWhere('weekday', $weekday)['id'];
    }

    private function addExercise(User $user, int $dayId, string $name, array $extra = []): array
    {
        return $this->actingAs($user)->postJson("/api/plan-days/{$dayId}/exercises", ['exercise_id' => $this->builtIn($name)->id] + $extra)->assertCreated()->json('exercise');
    }

    /** Mon: Squat (Push-day style title), Wed: Bench press, Fri: Deadlift. Returns [plan, mondayId, wednesdayId, fridayId]. */
    private function threeDayPlan(User $user, array $overrides = []): array
    {
        $plan = $this->newPlan($user, $overrides);
        $mon = $this->dayId($plan, 1);
        $wed = $this->dayId($plan, 3);
        $fri = $this->dayId($plan, 5);

        $this->actingAs($user)->patchJson("/api/plan-days/{$mon}", ['title' => 'Leg day'])->assertOk();
        $this->addExercise($user, $mon, 'Squat', ['target_sets' => 4, 'target_reps' => '6-8', 'note' => 'Rest 2 min']);
        $this->addExercise($user, $wed, 'Bench press');
        $this->addExercise($user, $fri, 'Deadlift');

        return [$plan, $mon, $wed, $fri];
    }

    private function startAndFinish(User $user, int $dayId, Carbon $on): int
    {
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $on->toDateString(), 'plan_day_id' => $dayId])->assertCreated()->json('workout.id');
        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['finished' => true])->assertOk();

        return $id;
    }

    private function week(User $user, int $planId, Carbon $today, ?Carbon $anchor = null): array
    {
        $url = "/api/plans/{$planId}/week?today={$today->toDateString()}".($anchor ? "&date={$anchor->toDateString()}" : '');

        return $this->actingAs($user)->getJson($url)->assertOk()->json();
    }

    private function statuses(array $week): array
    {
        return collect($week['days'])->pluck('status', 'weekday')->all();
    }

    // ------------------------------------------------------------- access

    public function test_plans_need_an_approved_account(): void
    {
        $pending = User::factory()->create();

        $this->actingAs($pending)->getJson('/api/plans')->assertForbidden();
        $this->actingAs($pending)->getJson('/api/plan/today')->assertForbidden();
        $this->actingAs($pending)->postJson('/api/plans', ['name' => 'x'])->assertForbidden();
        $this->assertDatabaseCount('plans', 0);
    }

    public function test_plans_require_login(): void
    {
        $this->getJson('/api/plans')->assertUnauthorized();
        $this->getJson('/api/plan/today')->assertUnauthorized();
    }

    // ------------------------------------------------------- plan basics

    public function test_creating_a_plan_makes_seven_rest_days_and_the_first_plan_active(): void
    {
        $user = $this->approvedUser();

        $first = $this->newPlan($user, ['name' => '  Coach Nimal: 8 weeks  ', 'coach_name' => 'Nimal', 'weeks' => 8, 'start_date' => $this->monday()->toDateString(), 'notes' => 'Drink water']);
        $second = $this->newPlan($user, ['name' => 'Second plan']);

        $this->assertSame('Coach Nimal: 8 weeks', $first['name']);
        $this->assertTrue($first['is_active']);
        $this->assertFalse($second['is_active']);
        $this->assertSame(0, $first['training_days']);
        $this->assertSame([1, 2, 3, 4, 5, 6, 7], array_column($first['days'], 'weekday'));
        $this->assertSame('Monday', $first['days'][0]['weekday_name']);
        $this->assertSame([], $first['days'][0]['exercises']);
        $this->assertSame('Nimal', $first['coach_name']);
        $this->assertSame(8, $first['weeks']);

        $list = $this->actingAs($user)->getJson('/api/plans')->assertOk()->json('plans');
        $this->assertSame(['Coach Nimal: 8 weeks', 'Second plan'], array_column($list, 'name')); // active first
    }

    public function test_plan_validation_and_limit(): void
    {
        $user = $this->approvedUser();

        foreach ([[], ['name' => ''], ['name' => 'x', 'weeks' => 0], ['name' => 'x', 'weeks' => 100], ['name' => 'x', 'start_date' => '26/11/2026'], ['name' => 'x', 'start_date' => now()->addYears(5)->toDateString()], ['name' => str_repeat('a', 81)]] as $bad) {
            $this->actingAs($user)->postJson('/api/plans', $bad)->assertUnprocessable();
        }
        $this->assertDatabaseCount('plans', 0);

        for ($i = 0; $i < Plan::MAX_PER_USER; $i++) {
            $this->newPlan($user, ['name' => "Plan {$i}"]);
        }
        $this->actingAs($user)->postJson('/api/plans', ['name' => 'One too many'])->assertUnprocessable();
    }

    public function test_plans_belong_to_their_owner(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $plan = $this->newPlan($me);
        $day = $this->dayId($plan, 1);
        $exerciseId = $this->addExercise($me, $day, 'Squat')['id'];

        $this->actingAs($other)->getJson("/api/plans/{$plan['id']}")->assertNotFound();
        $this->actingAs($other)->patchJson("/api/plans/{$plan['id']}", ['name' => 'Hacked'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/plans/{$plan['id']}")->assertNotFound();
        $this->actingAs($other)->getJson("/api/plans/{$plan['id']}/week")->assertNotFound();
        $this->actingAs($other)->getJson("/api/plans/{$plan['id']}/adherence")->assertNotFound();
        $this->actingAs($other)->patchJson("/api/plan-days/{$day}", ['title' => 'x'])->assertNotFound();
        $this->actingAs($other)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $this->builtIn('Plank')->id])->assertNotFound();
        $this->actingAs($other)->postJson("/api/plan-days/{$day}/copy", ['weekdays' => [2]])->assertNotFound();
        $this->actingAs($other)->patchJson("/api/plan-day-exercises/{$exerciseId}", ['target_sets' => 9])->assertNotFound();
        $this->actingAs($other)->postJson("/api/plan-day-exercises/{$exerciseId}/move", ['direction' => 'down'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/plan-day-exercises/{$exerciseId}")->assertNotFound();

        $this->assertSame('Coach Nimal plan', Plan::find($plan['id'])->name);
        $this->assertDatabaseHas('plan_day_exercises', ['id' => $exerciseId, 'target_sets' => 3]);
    }

    public function test_updating_a_plan_and_switching_the_active_one(): void
    {
        $user = $this->approvedUser();
        $a = $this->newPlan($user, ['name' => 'A', 'coach_name' => 'Coach']);
        $b = $this->newPlan($user, ['name' => 'B']);

        $this->actingAs($user)->patchJson("/api/plans/{$a['id']}", ['name' => ' A renamed ', 'coach_name' => '   ', 'notes' => 'Sleep 8h', 'weeks' => 12, 'start_date' => $this->monday()->toDateString()])
            ->assertOk()->assertJsonPath('plan.name', 'A renamed')->assertJsonPath('plan.coach_name', null)->assertJsonPath('plan.notes', 'Sleep 8h')->assertJsonPath('plan.weeks', 12);

        $this->actingAs($user)->patchJson("/api/plans/{$b['id']}", ['is_active' => true])->assertOk()->assertJsonPath('plan.is_active', true);
        $this->assertFalse(Plan::find($a['id'])->is_active); // only one active plan at a time

        $this->actingAs($user)->patchJson("/api/plans/{$b['id']}", ['is_active' => false])->assertOk();
        $this->actingAs($user)->getJson('/api/plan/today')->assertOk()->assertJsonPath('plan', null);

        $this->actingAs($user)->patchJson("/api/plans/{$a['id']}", ['weeks' => 0])->assertUnprocessable();
    }

    public function test_deleting_a_plan_keeps_the_workouts_already_done(): void
    {
        $user = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($user);
        $workoutId = $this->startAndFinish($user, $mon, $this->monday());

        $this->actingAs($user)->deleteJson("/api/plans/{$plan['id']}")->assertOk();

        $this->assertDatabaseMissing('plans', ['id' => $plan['id']]);
        $this->assertDatabaseCount('plan_days', 0);
        $this->assertDatabaseHas('workouts', ['id' => $workoutId, 'plan_day_id' => null]);
    }

    // ------------------------------------------------------------- days

    public function test_editing_a_day(): void
    {
        $user = $this->approvedUser();
        $plan = $this->newPlan($user);
        $day = $this->dayId($plan, 2);

        $this->actingAs($user)->patchJson("/api/plan-days/{$day}", ['title' => '  Upper body  ', 'notes' => 'Warm up 10 min'])
            ->assertOk()->assertJsonPath('day.title', 'Upper body')->assertJsonPath('day.notes', 'Warm up 10 min');
        $this->actingAs($user)->patchJson("/api/plan-days/{$day}", ['title' => '', 'notes' => null])
            ->assertOk()->assertJsonPath('day.title', null)->assertJsonPath('day.notes', null);
        $this->actingAs($user)->patchJson("/api/plan-days/{$day}", ['title' => str_repeat('x', 81)])->assertUnprocessable();
    }

    public function test_adding_exercises_to_a_day(): void
    {
        $user = $this->approvedUser();
        $other = $this->approvedUser();
        $day = $this->dayId($this->newPlan($user), 1);
        $theirs = $this->actingAs($other)->postJson('/api/exercises', ['name' => 'Private move', 'muscle_group' => 'arms', 'equipment' => 'band', 'tracking' => 'reps'])->json('exercise.id');

        $default = $this->addExercise($user, $day, 'Squat');
        $this->assertSame(3, $default['target_sets']);
        $this->assertNull($default['target_reps']);

        $custom = $this->addExercise($user, $day, 'Bench press', ['target_sets' => 5, 'target_reps' => ' 5 ', 'note' => ' Pause at the chest ']);
        $this->assertSame(5, $custom['target_sets']);
        $this->assertSame('5', $custom['target_reps']);
        $this->assertSame('Pause at the chest', $custom['note']);

        $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $theirs])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => 999999])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $this->builtIn('Plank')->id, 'target_sets' => 0])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/plan-days/{$day}/exercises", ['exercise_id' => $this->builtIn('Plank')->id, 'target_reps' => str_repeat('9', 17)])->assertUnprocessable();

        $names = collect($this->actingAs($user)->getJson('/api/plans/'.PlanDay::find($day)->plan_id)->json('plan.days.0.exercises'))->pluck('exercise.name');
        $this->assertSame(['Squat', 'Bench press'], $names->all());
    }

    public function test_a_day_has_an_exercise_limit(): void
    {
        $user = $this->approvedUser();
        $day = PlanDay::find($this->dayId($this->newPlan($user), 1));
        $plank = $this->builtIn('Plank')->id;

        for ($i = 1; $i <= PlanDay::MAX_EXERCISES; $i++) {
            $day->exercises()->create(['exercise_id' => $plank, 'position' => $i]);
        }

        $this->actingAs($user)->postJson("/api/plan-days/{$day->id}/exercises", ['exercise_id' => $plank])->assertUnprocessable();
    }

    public function test_changing_moving_and_removing_exercises(): void
    {
        $user = $this->approvedUser();
        $day = $this->dayId($this->newPlan($user), 1);
        $a = $this->addExercise($user, $day, 'Squat')['id'];
        $b = $this->addExercise($user, $day, 'Bench press')['id'];
        $c = $this->addExercise($user, $day, 'Deadlift')['id'];

        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$a}", ['target_sets' => 4, 'target_reps' => '8-10', 'note' => ' Slow '])
            ->assertOk()->assertJsonPath('exercise.target_sets', 4)->assertJsonPath('exercise.target_reps', '8-10')->assertJsonPath('exercise.note', 'Slow');
        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$a}", ['note' => ''])->assertJsonPath('exercise.note', null)->assertJsonPath('exercise.target_sets', 4);
        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$a}", ['target_sets' => 0])->assertUnprocessable();
        $this->actingAs($user)->patchJson("/api/plan-day-exercises/{$a}", ['target_sets' => 21])->assertUnprocessable();

        $this->actingAs($user)->postJson("/api/plan-day-exercises/{$c}/move", ['direction' => 'up'])->assertOk()->assertJsonPath('order', [$a, $c, $b]);
        $this->actingAs($user)->postJson("/api/plan-day-exercises/{$a}/move", ['direction' => 'down'])->assertJsonPath('order', [$c, $a, $b]);
        $this->actingAs($user)->postJson("/api/plan-day-exercises/{$c}/move", ['direction' => 'up'])->assertJsonPath('order', [$c, $a, $b]); // already first
        $this->actingAs($user)->postJson("/api/plan-day-exercises/{$b}/move", ['direction' => 'down'])->assertJsonPath('order', [$c, $a, $b]); // already last
        $this->actingAs($user)->postJson("/api/plan-day-exercises/{$b}/move", ['direction' => 'sideways'])->assertUnprocessable();

        $this->actingAs($user)->deleteJson("/api/plan-day-exercises/{$a}")->assertOk();
        $this->assertDatabaseMissing('plan_day_exercises', ['id' => $a]);
    }

    public function test_copying_a_day_to_other_weekdays_replaces_them(): void
    {
        $user = $this->approvedUser();
        $plan = $this->newPlan($user);
        $mon = $this->dayId($plan, 1);
        $thu = $this->dayId($plan, 4);
        $this->actingAs($user)->patchJson("/api/plan-days/{$mon}", ['title' => 'Legs', 'notes' => 'Heavy']);
        $this->addExercise($user, $mon, 'Squat', ['target_sets' => 4, 'target_reps' => '6', 'note' => 'Belt on']);
        $this->addExercise($user, $mon, 'Leg press');
        $this->addExercise($user, $thu, 'Plank'); // will be replaced

        $copied = $this->actingAs($user)->postJson("/api/plan-days/{$mon}/copy", ['weekdays' => [4, 6]])->assertOk()->json('plan');

        foreach ([4, 6] as $weekday) {
            $day = collect($copied['days'])->firstWhere('weekday', $weekday);
            $this->assertSame('Legs', $day['title']);
            $this->assertSame('Heavy', $day['notes']);
            $this->assertSame(['Squat', 'Leg press'], array_column(array_column($day['exercises'], 'exercise'), 'name'));
            $this->assertSame(4, $day['exercises'][0]['target_sets']);
            $this->assertSame('Belt on', $day['exercises'][0]['note']);
        }
        $this->assertSame(3, $copied['training_days']); // Mon, Thu, Sat
        $this->assertCount(2, collect($copied['days'])->firstWhere('weekday', 1)['exercises']); // the source is untouched
    }

    public function test_copy_rejects_bad_weekdays(): void
    {
        $user = $this->approvedUser();
        $mon = $this->dayId($this->newPlan($user), 1);

        foreach ([[], [1], [8], [0], [2, 2], ['x'], [2, 3, 4, 5, 6, 7, 1]] as $bad) {
            $this->actingAs($user)->postJson("/api/plan-days/{$mon}/copy", ['weekdays' => $bad])->assertUnprocessable();
        }
    }

    // ---------------------------------------------- tracking: today and week

    public function test_today_shows_the_session_to_do_and_rest_days(): void
    {
        $user = $this->approvedUser();
        [$plan] = $this->threeDayPlan($user);
        $monday = $this->monday();

        $mon = $this->actingAs($user)->getJson("/api/plan/today?today={$monday->toDateString()}")->assertOk()->json();
        $this->assertSame($plan['id'], $mon['plan']['id']);
        $this->assertSame('todo', $mon['status']);
        $this->assertSame('Leg day', $mon['day']['title']);
        $this->assertSame(1, $mon['day']['exercise_count']);
        $this->assertNull($mon['workout_id']);
        $this->assertSame(['planned' => 3, 'done' => 0], $mon['week']);

        $tue = $this->actingAs($user)->getJson('/api/plan/today?today='.$monday->copy()->addDay()->toDateString())->json();
        $this->assertSame('rest', $tue['status']);
        $this->assertNull($tue['workout_id']);
    }

    public function test_week_statuses_move_from_upcoming_to_missed_to_done(): void
    {
        $user = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($user);
        $monday = $this->monday();

        // Monday morning: today / upcoming / upcoming, the rest are rest days.
        $this->assertSame([1 => 'today', 2 => 'rest', 3 => 'upcoming', 4 => 'rest', 5 => 'upcoming', 6 => 'rest', 7 => 'rest'], $this->statuses($this->week($user, $plan['id'], $monday)));

        // Thursday, nothing done: Monday and Wednesday were missed, Friday is next.
        $this->assertSame([1 => 'missed', 3 => 'missed', 5 => 'upcoming'], array_intersect_key($this->statuses($this->week($user, $plan['id'], $monday->copy()->addDays(3))), [1 => 1, 3 => 1, 5 => 1]));

        // Started but not finished.
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $monday->toDateString(), 'plan_day_id' => $mon])->json('workout.id');
        $week = $this->week($user, $plan['id'], $monday->copy()->addDays(3));
        $this->assertSame('in_progress', $this->statuses($week)[1]);
        $this->assertSame($id, collect($week['days'])->firstWhere('weekday', 1)['workout_id']);

        // Finished: done, and it counts in the summary.
        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['finished' => true]);
        $week = $this->week($user, $plan['id'], $monday->copy()->addDays(3));
        $this->assertSame('done', $this->statuses($week)[1]);
        $this->assertSame(['planned' => 3, 'done' => 1], $week['summary']);
    }

    public function test_doing_a_session_on_another_day_still_counts_for_that_week(): void
    {
        $user = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($user);
        $monday = $this->monday();

        $this->startAndFinish($user, $mon, $monday->copy()->addDay()); // Monday's session done on Tuesday

        $week = $this->week($user, $plan['id'], $monday->copy()->addDay());
        $this->assertSame('done', $this->statuses($week)[1]);
        $this->assertSame('done', $this->actingAs($user)->getJson('/api/plan/today?today='.$monday->toDateString())->json('status'));
    }

    public function test_a_session_from_last_week_does_not_count_this_week(): void
    {
        $user = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($user);
        $monday = $this->monday();

        $this->startAndFinish($user, $mon, $monday->copy()->subWeek());

        $this->assertSame('today', $this->statuses($this->week($user, $plan['id'], $monday))[1]);
        $this->assertSame('done', $this->statuses($this->week($user, $plan['id'], $monday, $monday->copy()->subWeek()))[1]); // viewing last week
    }

    public function test_viewing_a_future_week_is_all_upcoming(): void
    {
        $user = $this->approvedUser();
        [$plan] = $this->threeDayPlan($user);
        $monday = $this->monday();

        $next = $this->week($user, $plan['id'], $monday, $monday->copy()->addWeek());

        $this->assertSame($monday->copy()->addWeek()->toDateString(), $next['week_start']);
        $this->assertSame('upcoming', $this->statuses($next)[1]);
    }

    public function test_week_days_carry_the_exercises_for_the_screen(): void
    {
        $user = $this->approvedUser();
        [$plan] = $this->threeDayPlan($user);

        $monday = collect($this->week($user, $plan['id'], $this->monday())['days'])->firstWhere('weekday', 1);

        $this->assertSame('Monday', $monday['weekday_name']);
        $this->assertSame($this->monday()->toDateString(), $monday['date']);
        $this->assertSame('Squat', $monday['exercises'][0]['exercise']['name']);
        $this->assertSame('6-8', $monday['exercises'][0]['target_reps']);
        $this->assertSame('Rest 2 min', $monday['exercises'][0]['note']);
    }

    public function test_plan_progress_follows_the_start_date_and_length(): void
    {
        $user = $this->approvedUser();
        $monday = $this->monday();
        $plan = $this->newPlan($user, ['weeks' => 4, 'start_date' => $monday->toDateString()]);
        $mon = $this->dayId($plan, 1);
        $this->addExercise($user, $mon, 'Squat');

        $on = fn (Carbon $d) => $this->actingAs($user)->getJson("/api/plan/today?today={$d->toDateString()}")->json();

        $this->assertSame(['state' => 'running', 'week' => 1, 'weeks' => 4, 'starts_on' => $monday->toDateString()], $on($monday)['progress']);
        $this->assertSame(2, $on($monday->copy()->addDays(7))['progress']['week']);
        $this->assertSame(4, $on($monday->copy()->addDays(27))['progress']['week']);

        $finished = $on($monday->copy()->addDays(28));
        $this->assertSame('finished', $finished['progress']['state']);
        $this->assertNull($finished['day']);
        $this->assertSame('none', $finished['status']);

        $early = $on($monday->copy()->subDay());
        $this->assertSame('not_started', $early['progress']['state']);
        $this->assertNull($early['day']);
        $this->assertSame('none', $early['status']);
    }

    public function test_today_without_an_active_plan(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->getJson('/api/plan/today')->assertOk()->assertJsonPath('plan', null);
        $this->actingAs($user)->getJson('/api/plan/today?today=nope')->assertUnprocessable();
    }

    // ---------------------------------------------------------- adherence

    public function test_adherence_counts_distinct_planned_days_per_week(): void
    {
        $user = $this->approvedUser();
        $monday = $this->monday();
        [$plan, $mon, $wed] = $this->threeDayPlan($user, ['start_date' => $monday->copy()->subWeeks(3)->toDateString()]);

        $this->startAndFinish($user, $mon, $monday->copy()->subWeeks(2));
        $this->startAndFinish($user, $wed, $monday->copy()->subWeeks(2)->addDay());
        $this->startAndFinish($user, $mon, $monday->copy()->subWeeks(2)->addDay()); // Monday done twice: still one day
        $this->startAndFinish($user, $mon, $monday);

        // An unfinished workout never counts.
        $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $monday->copy()->subWeek()->toDateString(), 'plan_day_id' => $wed]);

        $weeks = $this->actingAs($user)->getJson("/api/plans/{$plan['id']}/adherence?weeks=4&today={$monday->toDateString()}")->assertOk()->json('weeks');

        // Oldest first: 3 weeks ago nothing, 2 weeks ago Monday + Wednesday (Monday twice still counts once),
        // last week nothing finished (the unfinished one doesn't count), this week Monday.
        $this->assertSame([0, 2, 0, 1], array_column($weeks, 'done'));
        $this->assertSame([3, 3, 3, 3], array_column($weeks, 'planned'));
        $this->assertSame($monday->copy()->subWeeks(3)->toDateString(), $weeks[0]['week_start']); // oldest first
    }

    public function test_adherence_skips_weeks_before_the_plan_began(): void
    {
        $user = $this->approvedUser();
        $monday = $this->monday();
        [$plan] = $this->threeDayPlan($user, ['start_date' => $monday->copy()->subWeek()->toDateString()]);

        $weeks = $this->actingAs($user)->getJson("/api/plans/{$plan['id']}/adherence?weeks=6&today={$monday->toDateString()}")->json('weeks');

        $this->assertCount(2, $weeks); // last week and this week only
        $this->assertSame($monday->copy()->subWeek()->toDateString(), $weeks[0]['week_start']);
    }

    public function test_adherence_validates_its_input(): void
    {
        $user = $this->approvedUser();
        $plan = $this->newPlan($user);

        $this->actingAs($user)->getJson("/api/plans/{$plan['id']}/adherence?weeks=0")->assertUnprocessable();
        $this->actingAs($user)->getJson("/api/plans/{$plan['id']}/adherence?weeks=100")->assertUnprocessable();
        $this->actingAs($user)->getJson("/api/plans/{$plan['id']}/week?today=yesterday")->assertUnprocessable();
    }

    // --------------------------------------------- starting from a plan day

    public function test_starting_a_plan_day_copies_targets_and_coach_notes(): void
    {
        $user = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($user, ['coach_name' => 'Nimal']);
        $this->actingAs($user)->patchJson("/api/plan-days/{$mon}", ['notes' => 'Warm up well']);

        $workout = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->monday()->toDateString(), 'plan_day_id' => $mon])
            ->assertCreated()->json('workout');

        $this->assertSame('Leg day', $workout['name']);
        $this->assertSame('Squat', $workout['exercises'][0]['exercise']['name']);
        $this->assertSame(4, $workout['exercises'][0]['target_sets']);
        $this->assertSame('6-8', $workout['exercises'][0]['target_reps']);
        $this->assertSame('Rest 2 min', $workout['exercises'][0]['note']);
        $this->assertSame(['plan_name' => 'Coach Nimal plan', 'coach_name' => 'Nimal', 'weekday_name' => 'Monday', 'day_title' => 'Leg day', 'notes' => 'Warm up well'], $workout['plan']);
        $this->assertDatabaseHas('workouts', ['id' => $workout['id'], 'plan_day_id' => $mon]);

        // Reading it back later shows the same coach context.
        $this->actingAs($user)->getJson("/api/workouts/{$workout['id']}")->assertJsonPath('workout.plan.day_title', 'Leg day');
    }

    public function test_an_untitled_plan_day_is_named_after_the_weekday(): void
    {
        $user = $this->approvedUser();
        [, , $wed] = $this->threeDayPlan($user);

        $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->monday()->toDateString(), 'plan_day_id' => $wed])
            ->assertCreated()->assertJsonPath('workout.name', 'Wednesday workout');
    }

    public function test_workouts_without_a_plan_have_no_plan_block(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->monday()->toDateString()])
            ->assertCreated()->assertJsonPath('workout.plan', null);
    }

    public function test_rest_days_other_peoples_days_and_mixed_sources_are_refused(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        [$plan, $mon] = $this->threeDayPlan($me);
        $rest = $this->dayId($plan, 2);
        $routine = \App\Models\Routine::whereNull('user_id')->firstOrFail();
        $date = $this->monday()->toDateString();

        $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $date, 'plan_day_id' => $rest])->assertUnprocessable()->assertJsonValidationErrors('plan_day_id');
        $this->actingAs($other)->postJson('/api/workouts', ['performed_on' => $date, 'plan_day_id' => $mon])->assertUnprocessable();
        $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $date, 'plan_day_id' => $mon, 'routine_id' => $routine->id])->assertUnprocessable();
        $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $date, 'plan_day_id' => 999999])->assertUnprocessable();

        $this->assertSame(0, Workout::count());
    }
}
