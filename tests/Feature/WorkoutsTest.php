<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Models\Workout;
use App\Models\WorkoutExercise;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkoutsTest extends TestCase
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

    private function day(int $daysAgo = 0): string
    {
        return now()->subDays($daysAgo)->toDateString();
    }

    /** A workout with one exercise and the given [reps, kg] sets, made through the API. */
    private function loggedWorkout(User $user, int $daysAgo, string $exercise, array $sets): array
    {
        $workoutId = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day($daysAgo)])->json('workout.id');
        $entryId = $this->actingAs($user)->postJson("/api/workouts/{$workoutId}/exercises", ['exercise_id' => $this->builtIn($exercise)->id])->json('exercise.id');

        foreach ($sets as [$reps, $kg]) {
            $this->actingAs($user)->postJson("/api/workout-exercises/{$entryId}/sets", ['reps' => $reps, 'weight_kg' => $kg])->assertCreated();
        }

        return [$workoutId, $entryId];
    }

    // ---------------------------------------------------------------- access

    public function test_workouts_need_an_approved_account(): void
    {
        $pending = User::factory()->create();

        foreach (['/api/workouts', '/api/exercises', '/api/routines'] as $url) {
            $this->actingAs($pending)->getJson($url)->assertForbidden();
        }
        $this->actingAs($pending)->postJson('/api/workouts', ['performed_on' => $this->day()])->assertForbidden();
        $this->assertDatabaseCount('workouts', 0);
    }

    // --------------------------------------------------------------- library

    public function test_built_in_library_is_seeded_and_can_be_filtered(): void
    {
        $user = $this->approvedUser();

        $this->assertGreaterThanOrEqual(40, Exercise::whereNull('user_id')->count());
        $this->assertGreaterThanOrEqual(6, Routine::whereNull('user_id')->count());

        $all = $this->actingAs($user)->getJson('/api/exercises')->assertOk()->json('exercises');
        $this->assertGreaterThanOrEqual(40, count($all));

        $legs = $this->actingAs($user)->getJson('/api/exercises?muscle=legs')->json('exercises');
        $this->assertNotEmpty($legs);
        $this->assertSame([], array_values(array_filter($legs, fn ($e) => $e['muscle_group'] !== 'legs')));

        $press = collect($this->actingAs($user)->getJson('/api/exercises?q=press')->json('exercises'))->pluck('name');
        $this->assertTrue($press->contains('Bench press'));
        $this->assertFalse($press->contains('Squat'));

        // % and _ are plain characters in a search, not wildcards.
        $this->actingAs($user)->getJson('/api/exercises?q=%25')->assertJsonCount(0, 'exercises');
        $this->actingAs($user)->getJson('/api/exercises?muscle=toes')->assertUnprocessable();
    }

    public function test_custom_exercises_are_private_and_names_cannot_clash(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $body = ['name' => 'Sandbag carry', 'muscle_group' => 'full_body', 'equipment' => 'other', 'tracking' => 'time'];

        $this->actingAs($me)->postJson('/api/exercises', $body)->assertCreated()->assertJsonPath('exercise.custom', true);

        $mine = collect($this->actingAs($me)->getJson('/api/exercises?q=sandbag')->json('exercises'));
        $theirs = collect($this->actingAs($other)->getJson('/api/exercises?q=sandbag')->json('exercises'));
        $this->assertCount(1, $mine);
        $this->assertCount(0, $theirs);

        // Another customer may use the same name for their own exercise.
        $this->actingAs($other)->postJson('/api/exercises', $body)->assertCreated();

        // But not a name that already exists for them (any letter case), built-in included.
        $this->actingAs($me)->postJson('/api/exercises', ['name' => 'SANDBAG CARRY'] + $body)->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->actingAs($me)->postJson('/api/exercises', ['name' => 'bench PRESS'] + $body)->assertUnprocessable();

        foreach ([['muscle_group' => 'toes'], ['equipment' => 'laser'], ['tracking' => 'vibes'], ['name' => '']] as $bad) {
            $this->actingAs($me)->postJson('/api/exercises', $bad + ['name' => 'Valid name'] + $body)->assertUnprocessable();
        }
    }

    public function test_deleting_exercises(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $make = fn (User $u, string $name) => $this->actingAs($u)->postJson('/api/exercises', ['name' => $name, 'muscle_group' => 'core', 'equipment' => 'band', 'tracking' => 'reps'])->json('exercise.id');

        $unused = $make($me, 'Band twist');
        $used = $make($me, 'Band pull-apart');
        $others = $make($other, 'Their move');

        $workoutId = $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');
        $this->actingAs($me)->postJson("/api/workouts/{$workoutId}/exercises", ['exercise_id' => $used])->assertCreated();

        $this->actingAs($me)->deleteJson("/api/exercises/{$unused}")->assertOk();
        $this->actingAs($me)->deleteJson("/api/exercises/{$used}")->assertStatus(409);
        $this->actingAs($me)->deleteJson("/api/exercises/{$others}")->assertNotFound();
        $this->actingAs($me)->deleteJson('/api/exercises/'.$this->builtIn('Plank')->id)->assertNotFound();

        $this->assertDatabaseHas('exercises', ['id' => $used]);
        $this->assertDatabaseHas('exercises', ['id' => $others]);
    }

    public function test_routines_show_built_ins_and_only_my_own(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        Routine::create(['user_id' => $other->id, 'name' => 'Secret plan']);
        Routine::create(['user_id' => $me->id, 'name' => 'My plan']);

        $routines = collect($this->actingAs($me)->getJson('/api/routines')->assertOk()->json('routines'));

        $this->assertTrue($routines->contains('name', 'My plan'));
        $this->assertFalse($routines->contains('name', 'Secret plan'));

        $starter = $routines->firstWhere('name', 'Full body: beginner (home)');
        $this->assertFalse($starter['custom']);
        $this->assertSame('beginner', $starter['level']);
        $this->assertSame('Bodyweight squat', $starter['exercises'][0]['name']);
        $this->assertSame(3, $starter['exercises'][0]['target_sets']);
        $this->assertSame('Plank', collect($starter['exercises'])->last()['name']);
    }

    // -------------------------------------------------------------- workouts

    public function test_start_an_empty_workout_and_validate_the_date(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day(), 'name' => 'Morning lift'])
            ->assertCreated()
            ->assertJsonPath('workout.name', 'Morning lift')
            ->assertJsonPath('workout.finished', false)
            ->assertJsonPath('workout.exercises', [])
            ->assertJsonPath('workout.totals.sets', 0);

        foreach ([now()->addDays(10)->toDateString(), now()->subYears(3)->toDateString(), '26/11/2026', null] as $bad) {
            $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $bad])->assertUnprocessable();
        }
        $this->assertDatabaseCount('workouts', 1);
    }

    public function test_starting_from_a_routine_copies_its_exercises_and_targets(): void
    {
        $user = $this->approvedUser();
        $routine = Routine::whereNull('user_id')->where('name', 'Push day: intermediate (gym)')->firstOrFail();

        $workout = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day(), 'routine_id' => $routine->id])
            ->assertCreated()->json('workout');

        $this->assertSame('Push day: intermediate (gym)', $workout['name']);
        $this->assertSame($routine->id, $workout['routine_id']);
        $this->assertSame('Bench press', $workout['exercises'][0]['exercise']['name']);
        $this->assertSame(4, $workout['exercises'][0]['target_sets']);
        $this->assertSame('6-8', $workout['exercises'][0]['target_reps']);
        $this->assertCount(5, $workout['exercises']);
        $this->assertSame([], $workout['exercises'][0]['sets']);
    }

    public function test_someone_elses_routine_cannot_be_used(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $theirs = Routine::create(['user_id' => $other->id, 'name' => 'Theirs']);

        $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $this->day(), 'routine_id' => $theirs->id])
            ->assertUnprocessable()->assertJsonValidationErrors('routine_id');
        $this->assertDatabaseCount('workouts', 0);
    }

    public function test_workouts_belong_to_their_owner(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $workoutId = $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');

        $this->actingAs($other)->getJson("/api/workouts/{$workoutId}")->assertNotFound();
        $this->actingAs($other)->patchJson("/api/workouts/{$workoutId}", ['name' => 'Hacked'])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/workouts/{$workoutId}")->assertNotFound();
        $this->actingAs($other)->postJson("/api/workouts/{$workoutId}/exercises", ['exercise_id' => $this->builtIn('Plank')->id])->assertNotFound();
        $this->actingAs($other)->postJson("/api/workouts/{$workoutId}/save-as-routine", ['name' => 'x'])->assertNotFound();

        $this->assertNull(Workout::find($workoutId)->name);
    }

    public function test_update_rename_notes_and_finish(): void
    {
        $user = $this->approvedUser();
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');

        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['name' => '  Leg day  ', 'notes' => 'Felt strong'])
            ->assertOk()->assertJsonPath('workout.name', 'Leg day')->assertJsonPath('workout.notes', 'Felt strong');

        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['finished' => true])->assertJsonPath('workout.finished', true);
        $firstFinish = Workout::find($id)->finished_at;
        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['finished' => true]);
        $this->assertEquals($firstFinish, Workout::find($id)->finished_at); // finishing twice keeps the first time

        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['finished' => false])->assertJsonPath('workout.finished', false);
        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['name' => null])->assertJsonPath('workout.name', null);
        $this->actingAs($user)->patchJson("/api/workouts/{$id}", ['performed_on' => now()->addDays(30)->toDateString()])->assertUnprocessable();

        $this->actingAs($user)->deleteJson("/api/workouts/{$id}")->assertOk();
        $this->assertDatabaseMissing('workouts', ['id' => $id]);
    }

    public function test_adding_exercises_to_a_workout(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $id = $this->actingAs($me)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');
        $theirCustom = $this->actingAs($other)->postJson('/api/exercises', ['name' => 'Private move', 'muscle_group' => 'arms', 'equipment' => 'band', 'tracking' => 'reps'])->json('exercise.id');

        $this->actingAs($me)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $this->builtIn('Squat')->id])
            ->assertCreated()->assertJsonPath('exercise.exercise.name', 'Squat')->assertJsonPath('exercise.sets', []);
        $this->actingAs($me)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $this->builtIn('Plank')->id])->assertCreated();

        $names = collect($this->actingAs($me)->getJson("/api/workouts/{$id}")->json('workout.exercises'))->pluck('exercise.name');
        $this->assertSame(['Squat', 'Plank'], $names->all());

        $this->actingAs($me)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $theirCustom])->assertUnprocessable();
        $this->actingAs($me)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => 999999])->assertUnprocessable();
        $this->actingAs($me)->postJson("/api/workouts/{$id}/exercises", [])->assertUnprocessable();
    }

    public function test_a_workout_has_an_exercise_limit(): void
    {
        $user = $this->approvedUser();
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');
        $plank = $this->builtIn('Plank')->id;

        for ($i = 1; $i <= Workout::MAX_EXERCISES; $i++) {
            WorkoutExercise::create(['workout_id' => $id, 'exercise_id' => $plank, 'position' => $i]);
        }

        $this->actingAs($user)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $plank])->assertUnprocessable();
    }

    // ------------------------------------------------------------------ sets

    public function test_sets_need_the_right_numbers_for_the_exercise_type(): void
    {
        $user = $this->approvedUser();
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');
        $entry = fn (string $name) => $this->actingAs($user)->postJson("/api/workouts/{$id}/exercises", ['exercise_id' => $this->builtIn($name)->id])->json('exercise.id');

        $bench = $entry('Bench press');       // weight_reps
        $pushup = $entry('Push-up');           // reps
        $plank = $entry('Plank');              // time

        $this->actingAs($user)->postJson("/api/workout-exercises/{$bench}/sets", ['reps' => 8, 'weight_kg' => 62.5])
            ->assertCreated()->assertJsonPath('set.set_number', 1)->assertJsonPath('set.reps', 8)->assertJsonPath('set.weight_kg', 62.5)->assertJsonPath('set.duration_sec', null);
        $this->actingAs($user)->postJson("/api/workout-exercises/{$bench}/sets", ['reps' => 6, 'weight_kg' => 65])->assertJsonPath('set.set_number', 2);
        $this->actingAs($user)->postJson("/api/workout-exercises/{$bench}/sets", ['reps' => 8])->assertUnprocessable()->assertJsonValidationErrors('weight_kg');
        $this->actingAs($user)->postJson("/api/workout-exercises/{$bench}/sets", ['weight_kg' => 60])->assertUnprocessable()->assertJsonValidationErrors('reps');

        // Bodyweight: reps only; a stray weight is ignored.
        $this->actingAs($user)->postJson("/api/workout-exercises/{$pushup}/sets", ['reps' => 15, 'weight_kg' => 99])
            ->assertCreated()->assertJsonPath('set.weight_kg', null);

        // Timed: seconds only.
        $this->actingAs($user)->postJson("/api/workout-exercises/{$plank}/sets", ['duration_sec' => 45])->assertCreated()->assertJsonPath('set.duration_sec', 45);
        $this->actingAs($user)->postJson("/api/workout-exercises/{$plank}/sets", ['reps' => 5])->assertUnprocessable()->assertJsonValidationErrors('duration_sec');

        foreach ([['reps' => -1, 'weight_kg' => 10], ['reps' => 5, 'weight_kg' => -5], ['reps' => 5000, 'weight_kg' => 10], ['reps' => 'ten', 'weight_kg' => 10], ['reps' => 5, 'weight_kg' => 5000]] as $bad) {
            $this->actingAs($user)->postJson("/api/workout-exercises/{$bench}/sets", $bad)->assertUnprocessable();
        }
    }

    public function test_an_exercise_has_a_set_limit(): void
    {
        $user = $this->approvedUser();
        $id = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');
        $entry = WorkoutExercise::create(['workout_id' => $id, 'exercise_id' => $this->builtIn('Push-up')->id, 'position' => 1]);

        for ($i = 1; $i <= WorkoutExercise::MAX_SETS; $i++) {
            $entry->sets()->create(['set_number' => $i, 'reps' => 10]);
        }

        $this->actingAs($user)->postJson("/api/workout-exercises/{$entry->id}/sets", ['reps' => 10])->assertUnprocessable();
    }

    public function test_edit_and_delete_a_set(): void
    {
        $user = $this->approvedUser();
        [, $entry] = $this->loggedWorkout($user, 0, 'Bench press', [[8, 60]]);
        $setId = $this->actingAs($user)->postJson("/api/workout-exercises/{$entry}/sets", ['reps' => 8, 'weight_kg' => 60])->json('set.id');

        $this->actingAs($user)->patchJson("/api/sets/{$setId}", ['weight_kg' => 62.5])->assertOk()->assertJsonPath('set.weight_kg', 62.5)->assertJsonPath('set.reps', 8);
        $this->actingAs($user)->patchJson("/api/sets/{$setId}", ['reps' => 10])->assertJsonPath('set.reps', 10)->assertJsonPath('set.weight_kg', 62.5);
        $this->actingAs($user)->patchJson("/api/sets/{$setId}", ['reps' => -3])->assertUnprocessable();
        $this->actingAs($user)->patchJson("/api/sets/{$setId}", ['weight_kg' => null])->assertUnprocessable();

        $this->actingAs($user)->deleteJson("/api/sets/{$setId}")->assertOk();
        $this->assertDatabaseMissing('workout_sets', ['id' => $setId]);
    }

    public function test_other_customers_cannot_touch_my_sets_or_entries(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        [, $entry] = $this->loggedWorkout($me, 0, 'Squat', [[5, 100]]);
        $setId = WorkoutExercise::find($entry)->sets()->first()->id;

        $this->actingAs($other)->postJson("/api/workout-exercises/{$entry}/sets", ['reps' => 5, 'weight_kg' => 50])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/workout-exercises/{$entry}")->assertNotFound();
        $this->actingAs($other)->patchJson("/api/sets/{$setId}", ['reps' => 99])->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/sets/{$setId}")->assertNotFound();

        $this->assertDatabaseHas('workout_sets', ['id' => $setId, 'reps' => 5]);
    }

    public function test_removing_an_exercise_from_a_workout_removes_its_sets(): void
    {
        $user = $this->approvedUser();
        [$workoutId, $entry] = $this->loggedWorkout($user, 0, 'Squat', [[5, 100], [5, 100]]);

        $this->actingAs($user)->deleteJson("/api/workout-exercises/{$entry}")->assertOk();

        $this->assertDatabaseCount('workout_sets', 0);
        $this->actingAs($user)->getJson("/api/workouts/{$workoutId}")->assertJsonCount(0, 'workout.exercises');
    }

    // ----------------------------------------------- history, hints, progress

    public function test_previous_sets_come_from_the_latest_earlier_workout(): void
    {
        $user = $this->approvedUser();
        $this->loggedWorkout($user, 14, 'Bench press', [[10, 60]]);
        $this->loggedWorkout($user, 7, 'Bench press', [[8, 65], [6, 67.5]]);
        [$today] = $this->loggedWorkout($user, 0, 'Bench press', [[5, 70]]);
        [$earliest] = [Workout::orderBy('performed_on')->first()->id];

        // Today's previous = last week's sets (not the older ones, not its own).
        $prev = $this->actingAs($user)->getJson("/api/workouts/{$today}")->json('workout.exercises.0.previous');
        $this->assertEquals([[8, 65], [6, 67.5]], array_map(fn ($s) => [$s['reps'], $s['weight_kg']], $prev));

        // The oldest workout has nothing before it.
        $this->actingAs($user)->getJson("/api/workouts/{$earliest}")->assertJsonPath('workout.exercises.0.previous', []);
    }

    public function test_previous_sets_ignore_other_customers(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $this->loggedWorkout($other, 7, 'Squat', [[5, 200]]);
        [$mine] = $this->loggedWorkout($me, 0, 'Squat', [[5, 100]]);

        $this->actingAs($me)->getJson("/api/workouts/{$mine}")->assertJsonPath('workout.exercises.0.previous', []);
    }

    public function test_history_lists_my_workouts_with_totals_newest_first(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $this->loggedWorkout($me, 3, 'Squat', [[5, 100], [5, 100]]);          // volume 1000, 2 sets
        $this->loggedWorkout($me, 1, 'Bench press', [[10, 50]]);              // volume 500
        $this->loggedWorkout($other, 0, 'Squat', [[5, 300]]);

        $list = $this->actingAs($me)->getJson('/api/workouts')->assertOk()->json('workouts');

        $this->assertCount(2, $list);
        $this->assertSame($this->day(1), $list[0]['performed_on']);
        $this->assertEquals(500, $list[0]['volume_kg']);
        $this->assertSame(1, $list[0]['exercise_count']);
        $this->assertSame(2, $list[1]['set_count']);
        $this->assertEquals(1000, $list[1]['volume_kg']);
        $this->assertFalse($list[1]['finished']);
    }

    public function test_history_is_paginated(): void
    {
        $user = $this->approvedUser();
        for ($i = 0; $i < 17; $i++) {
            Workout::create(['user_id' => $user->id, 'performed_on' => $this->day($i)]);
        }

        $first = $this->actingAs($user)->getJson('/api/workouts')->assertJsonCount(15, 'workouts')->assertJsonPath('has_more', true);
        $this->assertSame($this->day(0), $first->json('workouts.0.performed_on'));
        $this->actingAs($user)->getJson('/api/workouts?page=2')->assertJsonCount(2, 'workouts')->assertJsonPath('has_more', false);
    }

    public function test_progress_has_sessions_and_personal_bests(): void
    {
        $user = $this->approvedUser();
        $other = $this->approvedUser();
        $this->loggedWorkout($user, 14, 'Bench press', [[5, 100], [8, 80]]);   // est 1RM 116.7, volume 1140
        $this->loggedWorkout($user, 7, 'Bench press', [[5, 105]]);             // est 1RM 122.5, volume 525
        $this->loggedWorkout($other, 3, 'Bench press', [[1, 300]]);            // never counted
        $bench = $this->builtIn('Bench press')->id;

        $p = $this->actingAs($user)->getJson("/api/exercises/{$bench}/progress")->assertOk()->json();

        $this->assertCount(2, $p['sessions']);
        $this->assertSame($this->day(14), $p['sessions'][0]['date']); // oldest first, ready for a chart
        $this->assertEquals(116.7, $p['sessions'][0]['est_1rm']);
        $this->assertEquals(1140, $p['sessions'][0]['volume_kg']);
        $this->assertEquals(105, $p['records']['max_weight_kg']);
        $this->assertEquals(122.5, $p['records']['best_1rm']);
        $this->assertEquals(1140, $p['records']['best_volume_kg']);
        $this->assertEquals(8, $p['records']['max_reps']);
    }

    public function test_progress_for_an_exercise_never_done_is_empty_and_others_custom_ones_are_hidden(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $theirs = $this->actingAs($other)->postJson('/api/exercises', ['name' => 'Their lift', 'muscle_group' => 'back', 'equipment' => 'other', 'tracking' => 'weight_reps'])->json('exercise.id');

        $this->actingAs($me)->getJson('/api/exercises/'.$this->builtIn('Deadlift')->id.'/progress')
            ->assertOk()->assertJsonPath('sessions', [])->assertJsonPath('records.best_1rm', null);
        $this->actingAs($me)->getJson("/api/exercises/{$theirs}/progress")->assertNotFound();
    }

    // -------------------------------------------------------- save as routine

    public function test_a_finished_workout_can_be_saved_as_a_routine(): void
    {
        $user = $this->approvedUser();
        $other = $this->approvedUser();
        [$workoutId] = $this->loggedWorkout($user, 0, 'Bench press', [[8, 60], [8, 60], [6, 62.5]]);
        $entry = $this->actingAs($user)->postJson("/api/workouts/{$workoutId}/exercises", ['exercise_id' => $this->builtIn('Plank')->id])->json('exercise.id');
        $this->actingAs($user)->postJson("/api/workout-exercises/{$entry}/sets", ['duration_sec' => 40]);

        $routine = $this->actingAs($user)->postJson("/api/workouts/{$workoutId}/save-as-routine", ['name' => 'My upper day', 'level' => 'beginner', 'place' => 'gym'])
            ->assertCreated()->json('routine');

        $this->assertTrue($routine['custom']);
        $this->assertSame('Bench press', $routine['exercises'][0]['name']);
        $this->assertSame(3, $routine['exercises'][0]['target_sets']);
        $this->assertSame('8', $routine['exercises'][0]['target_reps']);
        $this->assertSame('40 s', $routine['exercises'][1]['target_reps']);

        $this->assertTrue(collect($this->actingAs($user)->getJson('/api/routines')->json('routines'))->contains('name', 'My upper day'));
        $this->assertFalse(collect($this->actingAs($other)->getJson('/api/routines')->json('routines'))->contains('name', 'My upper day'));

        // And it can be started again like any other routine.
        $again = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day(), 'routine_id' => $routine['id']])->assertCreated()->json('workout');
        $this->assertCount(2, $again['exercises']);
    }

    public function test_saving_a_routine_needs_exercises_and_a_name(): void
    {
        $user = $this->approvedUser();
        $empty = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day()])->json('workout.id');

        $this->actingAs($user)->postJson("/api/workouts/{$empty}/save-as-routine", ['name' => 'Empty'])->assertUnprocessable();
        $this->actingAs($user)->postJson("/api/workouts/{$empty}/save-as-routine", [])->assertUnprocessable();
        $this->assertSame(0, Routine::where('user_id', $user->id)->count());
    }

    public function test_only_my_own_routines_can_be_deleted(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $mine = Routine::create(['user_id' => $me->id, 'name' => 'Mine']);
        $theirs = Routine::create(['user_id' => $other->id, 'name' => 'Theirs']);
        $starter = Routine::whereNull('user_id')->firstOrFail();

        $this->actingAs($me)->deleteJson("/api/routines/{$theirs->id}")->assertNotFound();
        $this->actingAs($me)->deleteJson("/api/routines/{$starter->id}")->assertNotFound();
        $this->actingAs($me)->deleteJson("/api/routines/{$mine->id}")->assertOk();

        $this->assertDatabaseMissing('routines', ['id' => $mine->id]);
        $this->assertDatabaseHas('routines', ['id' => $starter->id]);
    }

    public function test_deleting_a_routine_keeps_workouts_that_used_it(): void
    {
        $user = $this->approvedUser();
        $routine = Routine::create(['user_id' => $user->id, 'name' => 'Temp']);
        $workoutId = $this->actingAs($user)->postJson('/api/workouts', ['performed_on' => $this->day(), 'routine_id' => $routine->id])->json('workout.id');

        $this->actingAs($user)->deleteJson("/api/routines/{$routine->id}")->assertOk();

        $this->assertDatabaseHas('workouts', ['id' => $workoutId, 'routine_id' => null]);
    }
}
