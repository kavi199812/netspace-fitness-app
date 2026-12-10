<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\NutritionProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoalsTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);

        return $user;
    }

    private function goals(array $overrides = []): array
    {
        return $overrides + ['calories' => 2100, 'protein_g' => 140, 'carbs_g' => 230, 'fat_g' => 60];
    }

    public function test_no_goals_yet(): void
    {
        $this->actingAs($this->approvedUser())->getJson('/api/goals')
            ->assertOk()->assertJsonPath('goals', null)->assertJsonPath('profile', null);
    }

    public function test_goals_are_saved_per_customer_and_updated_in_place(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();

        $this->actingAs($me)->putJson('/api/goals', $this->goals())->assertOk()->assertJsonPath('goals.calories', 2100);
        $this->actingAs($me)->putJson('/api/goals', $this->goals(['calories' => 1900]))->assertOk();

        $this->assertSame(1, NutritionProfile::where('user_id', $me->id)->count());
        $this->actingAs($me)->getJson('/api/goals')->assertJsonPath('goals.calories', 1900);
        $this->actingAs($other)->getJson('/api/goals')->assertJsonPath('goals', null);
    }

    public function test_body_details_are_kept_for_prefilling_the_calculator(): void
    {
        $user = $this->approvedUser();
        $profile = ['sex' => 'female', 'age' => 31, 'height_cm' => 162.5, 'weight_kg' => 58.4, 'activity' => 'light', 'goal' => 'lose'];

        $this->actingAs($user)->putJson('/api/goals', $this->goals(['profile' => $profile]))->assertOk();

        $this->actingAs($user)->getJson('/api/goals')
            ->assertJsonPath('profile.sex', 'female')
            ->assertJsonPath('profile.age', 31)
            ->assertJsonPath('profile.height_cm', 162.5)
            ->assertJsonPath('profile.goal', 'lose');
    }

    public function test_unreasonable_goals_are_rejected(): void
    {
        $user = $this->approvedUser();

        foreach ([['calories' => 300], ['calories' => 20000], ['protein_g' => -1], ['fat_g' => 5000], ['calories' => 'lots']] as $bad) {
            $this->actingAs($user)->putJson('/api/goals', $this->goals($bad))->assertUnprocessable();
        }

        $this->assertDatabaseCount('nutrition_profiles', 0);
    }

    public function test_calculator_suggests_targets_without_saving(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/goals/calculate', [
            'sex' => 'male', 'age' => 30, 'height_cm' => 180, 'weight_kg' => 80, 'activity' => 'sedentary', 'goal' => 'maintain',
        ])->assertOk()
            ->assertJsonPath('suggestion.calories', 2140)
            ->assertJsonPath('suggestion.protein_g', 144)
            ->assertJsonPath('suggestion.floored', false);

        $this->assertDatabaseCount('nutrition_profiles', 0);
    }

    public function test_calculator_is_for_adults_and_validates_input(): void
    {
        $user = $this->approvedUser();
        $ok = ['sex' => 'female', 'age' => 30, 'height_cm' => 165, 'weight_kg' => 60, 'activity' => 'light', 'goal' => 'lose'];

        $this->actingAs($user)->postJson('/api/goals/calculate', array_merge($ok, ['age' => 16]))
            ->assertUnprocessable()->assertJsonValidationErrors('age');

        foreach ([['sex' => 'x'], ['height_cm' => 50], ['weight_kg' => 5], ['activity' => 'extreme'], ['goal' => 'bulk']] as $bad) {
            $this->actingAs($user)->postJson('/api/goals/calculate', array_merge($ok, $bad))->assertUnprocessable();
        }
    }
}
