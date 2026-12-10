<?php

namespace Tests\Feature;

use App\Contracts\MealEstimator;
use App\Models\AccessRequest;
use App\Models\FoodLogEntry;
use App\Models\FoodScan;
use App\Models\User;
use App\Services\Scanning\MockMealEstimator;
use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;
use App\Services\Scanning\ScanResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MealEstimateTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(int $credits = 5): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);
        $user->scan_credits = $credits;
        $user->save();

        return $user;
    }

    private function fakeEstimator(?\Throwable $fail = null, bool $isFood = true): void
    {
        $this->app->instance(MealEstimator::class, new class($fail, $isFood) implements MealEstimator
        {
            public function __construct(private ?\Throwable $fail, private bool $isFood) {}

            public function estimate(array $foods): ScanReport
            {
                if ($this->fail) {
                    throw $this->fail;
                }

                return new ScanReport(ScanResult::normalize([
                    'is_food' => $this->isFood,
                    'notes' => '',
                    'items' => array_map(fn ($f) => [
                        'name' => $f['name'], 'portion_grams' => $f['grams'], 'calories' => $f['grams'], 'protein_g' => 1, 'carbs_g' => 2, 'fat_g' => 3, 'confidence' => 'high',
                    ], $foods),
                ]), 'fake-model', 80, 120);
            }
        });
    }

    private function foods(): array
    {
        return ['foods' => [['name' => 'Rice', 'grams' => 200], ['name' => 'Chicken', 'grams' => 120], ['name' => 'Eggs', 'grams' => 100]]];
    }

    public function test_customer_gets_one_card_per_food_and_it_costs_no_credit(): void
    {
        $this->fakeEstimator();
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/meal-estimates', $this->foods())
            ->assertCreated()
            ->assertJsonCount(3, 'scan.result.items')
            ->assertJsonPath('scan.result.items.1.name', 'Chicken')
            ->assertJsonPath('scan.result.items.1.portion_grams', 120)
            ->assertJsonPath('scan.result.totals.calories', 420);

        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertDatabaseHas('food_scans', ['user_id' => $user->id, 'kind' => 'text', 'model' => 'fake-model']);
    }

    public function test_confirming_saves_the_foods_to_the_log_as_ai_entries(): void
    {
        $this->fakeEstimator();
        $user = $this->approvedUser();

        $id = $this->actingAs($user)->postJson('/api/meal-estimates', $this->foods())->json('scan.id');
        $items = FoodScan::find($id)->result['items'];

        $this->actingAs($user)->patchJson("/api/scans/{$id}", ['items' => $items, 'eaten_on' => now()->toDateString(), 'meal_type' => 'lunch'])
            ->assertOk();

        $this->assertSame(3, FoodLogEntry::where('user_id', $user->id)->where('source', 'ai')->where('meal_type', 'lunch')->count());
    }

    public function test_input_is_validated(): void
    {
        $this->fakeEstimator();
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/meal-estimates', ['foods' => []])->assertJsonValidationErrors('foods');
        $this->actingAs($user)->postJson('/api/meal-estimates', ['foods' => [['name' => 'Rice', 'grams' => 0]]])->assertJsonValidationErrors('foods.0.grams');
        $this->actingAs($user)->postJson('/api/meal-estimates', ['foods' => [['name' => '', 'grams' => 100]]])->assertJsonValidationErrors('foods.0.name');
        $this->actingAs($user)->postJson('/api/meal-estimates', ['foods' => array_fill(0, 11, ['name' => 'Rice', 'grams' => 100])])->assertJsonValidationErrors('foods');

        $this->assertSame(0, FoodScan::count());
    }

    public function test_something_that_is_not_food_is_rejected(): void
    {
        $this->fakeEstimator(isFood: false);

        $this->actingAs($this->approvedUser())->postJson('/api/meal-estimates', $this->foods())->assertStatus(422);

        $this->assertSame(0, FoodScan::count());
    }

    public function test_a_failing_ai_call_shows_a_friendly_message(): void
    {
        $this->fakeEstimator(new ScanFailedException('The calculator is very busy right now. Please try again in a minute.', 503, 'overloaded'));

        $this->actingAs($this->approvedUser())->postJson('/api/meal-estimates', $this->foods())
            ->assertStatus(503)
            ->assertJsonPath('message', 'The calculator is very busy right now. Please try again in a minute.');
    }

    public function test_only_approved_customers_can_use_it(): void
    {
        $this->fakeEstimator();

        $this->postJson('/api/meal-estimates', $this->foods())->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/api/meal-estimates', $this->foods())->assertForbidden();
    }

    public function test_the_mock_estimator_scales_with_the_weight(): void
    {
        $report = (new MockMealEstimator)->estimate([['name' => 'White rice', 'grams' => 200.0]]);

        $this->assertSame(260, $report->result['items'][0]['calories']);
        $this->assertSame(200.0, (float) $report->result['items'][0]['portion_grams']);
    }
}
