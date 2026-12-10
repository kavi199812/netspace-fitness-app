<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\FoodLogEntry;
use App\Models\FoodScan;
use App\Models\NutritionProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoodLogTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);

        return $user;
    }

    private function entry(User $user, string $date, int $kcal, string $name = 'Rice', string $meal = 'lunch'): FoodLogEntry
    {
        return FoodLogEntry::create([
            'user_id' => $user->id, 'eaten_on' => $date, 'meal_type' => $meal, 'name' => $name,
            'calories' => $kcal, 'protein_g' => 10, 'carbs_g' => 20, 'fat_g' => 5, 'source' => 'manual',
        ]);
    }

    private function manual(array $overrides = []): array
    {
        return $overrides + [
            'eaten_on' => now()->toDateString(), 'meal_type' => 'breakfast', 'name' => 'Egg hopper',
            'portion_grams' => 90, 'calories' => 120, 'protein_g' => 5.25, 'carbs_g' => 14, 'fat_g' => 4,
        ];
    }

    public function test_customers_without_access_are_blocked(): void
    {
        $pending = User::factory()->create();

        $this->actingAs($pending)->getJson('/api/food-log')->assertForbidden();
        $this->actingAs($pending)->postJson('/api/food-log', $this->manual())->assertForbidden();
        $this->actingAs($pending)->getJson('/api/goals')->assertForbidden();
        $this->assertDatabaseCount('food_log_entries', 0);
    }

    public function test_log_requires_login(): void
    {
        $this->getJson('/api/food-log')->assertUnauthorized();
        $this->getJson('/api/goals')->assertUnauthorized();
    }

    public function test_manual_entry_is_saved_and_rounded(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/food-log', $this->manual(['calories' => 119.6, 'protein_g' => 5.26]))
            ->assertCreated()
            ->assertJsonPath('entry.name', 'Egg hopper')
            ->assertJsonPath('entry.calories', 120)
            ->assertJsonPath('entry.protein_g', 5.3)
            ->assertJsonPath('entry.source', 'manual');

        $this->assertDatabaseHas('food_log_entries', ['user_id' => $user->id, 'meal_type' => 'breakfast', 'source' => 'manual']);
    }

    public function test_macros_and_portion_are_optional(): void
    {
        $this->actingAs($this->approvedUser())
            ->postJson('/api/food-log', ['eaten_on' => now()->toDateString(), 'meal_type' => 'snack', 'name' => 'Banana', 'calories' => 90])
            ->assertCreated()->assertJsonPath('entry.protein_g', 0)->assertJsonPath('entry.portion_grams', null);
    }

    public function test_invalid_manual_entries_are_rejected(): void
    {
        $user = $this->approvedUser();

        $bad = [
            ['meal_type' => 'brunch'],
            ['calories' => -5],
            ['calories' => 99999],
            ['name' => ''],
            ['eaten_on' => now()->addDays(10)->toDateString()],
            ['eaten_on' => now()->subYears(3)->toDateString()],
            ['eaten_on' => '25/11/2026'],
            ['protein_g' => -1],
        ];

        foreach ($bad as $overrides) {
            $this->actingAs($user)->postJson('/api/food-log', $this->manual($overrides))->assertUnprocessable();
        }

        $this->assertDatabaseCount('food_log_entries', 0);
    }

    public function test_day_view_has_only_that_day_and_only_my_entries_with_totals(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $this->entry($me, '2026-11-20', 300, 'Oats', 'breakfast');
        $this->entry($me, '2026-11-20', 500, 'Kottu', 'dinner');
        $this->entry($me, '2026-11-21', 999, 'Other day');
        $this->entry($other, '2026-11-20', 777, 'Not mine');

        $this->actingAs($me)->getJson('/api/food-log?date=2026-11-20')
            ->assertOk()
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('totals.calories', 800)
            ->assertJsonPath('totals.protein_g', 20)
            ->assertJsonPath('goals', null);
    }

    public function test_day_view_includes_goals_and_defaults_to_today(): void
    {
        $user = $this->approvedUser();
        NutritionProfile::create(['user_id' => $user->id, 'calories' => 2000, 'protein_g' => 120, 'carbs_g' => 220, 'fat_g' => 60]);
        $this->entry($user, now()->toDateString(), 250);

        $this->actingAs($user)->getJson('/api/food-log')
            ->assertOk()
            ->assertJsonPath('date', now()->toDateString())
            ->assertJsonPath('totals.calories', 250)
            ->assertJsonPath('goals.calories', 2000);
    }

    public function test_bad_date_parameter_is_rejected(): void
    {
        $this->actingAs($this->approvedUser())->getJson('/api/food-log?date=yesterday')->assertUnprocessable();
    }

    public function test_deleting_only_works_on_my_own_entries(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();
        $mine = $this->entry($me, '2026-11-20', 100);
        $theirs = $this->entry($other, '2026-11-20', 100);

        $this->actingAs($me)->deleteJson("/api/food-log/{$theirs->id}")->assertNotFound();
        $this->assertDatabaseHas('food_log_entries', ['id' => $theirs->id]);

        $this->actingAs($me)->deleteJson("/api/food-log/{$mine->id}")->assertOk();
        $this->assertDatabaseMissing('food_log_entries', ['id' => $mine->id]);
    }

    public function test_summary_fills_empty_days_with_zero(): void
    {
        $user = $this->approvedUser();
        NutritionProfile::create(['user_id' => $user->id, 'calories' => 1800, 'protein_g' => 100, 'carbs_g' => 200, 'fat_g' => 50]);
        $this->entry($user, '2026-11-24', 400);
        $this->entry($user, '2026-11-24', 600);
        $this->entry($user, '2026-11-22', 1000);
        $this->entry($user, '2026-11-10', 5000); // outside the window

        $response = $this->actingAs($user)->getJson('/api/food-log/summary?to=2026-11-25&days=4')->assertOk();

        $this->assertSame([
            ['date' => '2026-11-22', 'calories' => 1000],
            ['date' => '2026-11-23', 'calories' => 0],
            ['date' => '2026-11-24', 'calories' => 1000],
            ['date' => '2026-11-25', 'calories' => 0],
        ], $response->json('days'));
        $response->assertJsonPath('goal_calories', 1800);
    }

    public function test_saving_a_scan_adds_its_items_to_the_log_and_resaving_replaces_them(): void
    {
        $user = $this->approvedUser();
        $scan = FoodScan::create(['user_id' => $user->id, 'model' => 'mock', 'result' => ['is_food' => true, 'items' => [], 'notes' => '']]);
        $items = [
            ['name' => 'Rice', 'portion_grams' => 200, 'calories' => 260, 'protein_g' => 5, 'carbs_g' => 56, 'fat_g' => 2],
            ['name' => 'Dhal', 'portion_grams' => 100, 'calories' => 130, 'protein_g' => 7, 'carbs_g' => 16, 'fat_g' => 4],
        ];

        $this->actingAs($user)->patchJson("/api/scans/{$scan->id}", ['items' => $items, 'eaten_on' => '2026-11-24', 'meal_type' => 'dinner'])->assertOk();

        $this->assertSame(2, FoodLogEntry::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('food_log_entries', ['name' => 'Rice', 'meal_type' => 'dinner', 'source' => 'scan', 'food_scan_id' => $scan->id]);
        $this->actingAs($user)->getJson('/api/food-log?date=2026-11-24')->assertJsonPath('totals.calories', 390);

        // Edit the portions and save again: replaced, not doubled.
        $this->actingAs($user)->patchJson("/api/scans/{$scan->id}", ['items' => [$items[0]], 'eaten_on' => '2026-11-25', 'meal_type' => 'lunch'])->assertOk();

        $this->assertSame(1, FoodLogEntry::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('food_log_entries', ['name' => 'Rice', 'meal_type' => 'lunch', 'eaten_on' => '2026-11-25 00:00:00']);
    }

    public function test_saving_a_scan_needs_a_valid_meal_and_date(): void
    {
        $user = $this->approvedUser();
        $scan = FoodScan::create(['user_id' => $user->id, 'model' => 'mock', 'result' => ['is_food' => true, 'items' => [], 'notes' => '']]);
        $items = [['name' => 'Rice', 'portion_grams' => 200, 'calories' => 260, 'protein_g' => 5, 'carbs_g' => 56, 'fat_g' => 2]];

        $this->actingAs($user)->patchJson("/api/scans/{$scan->id}", ['items' => $items])->assertUnprocessable();
        $this->actingAs($user)->patchJson("/api/scans/{$scan->id}", ['items' => $items, 'eaten_on' => '2026-11-24', 'meal_type' => 'brunch'])->assertUnprocessable();
        $this->actingAs($user)->patchJson("/api/scans/{$scan->id}", ['items' => $items, 'eaten_on' => 'nope', 'meal_type' => 'lunch'])->assertUnprocessable();

        $this->assertDatabaseCount('food_log_entries', 0);
    }
}
