<?php

namespace Tests\Feature;

use App\Contracts\FitnessAssistant;
use App\Contracts\SupplementAdvisor;
use App\Models\AccessRequest;
use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\SupplementGuide;
use App\Models\User;
use App\Services\Assistant\MockFitnessAssistant;
use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;
use App\Services\Supplements\MockSupplementAdvisor;
use App\Services\Supplements\SupplementResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplementGuideTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(int $credits = 5): User
    {
        $user = User::factory()->create();
        AccessRequest::create([
            'user_id' => $user->id,
            'etsy_order_id' => (string) random_int(1000000000, 9999999999),
            'status' => 'approved',
        ]);
        $user->scan_credits = $credits;
        $user->save();

        return $user;
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'sex' => 'male',
            'age' => 26,
            'height_cm' => 175,
            'weight_kg' => 72,
            'goal' => 'muscle',
            'level' => 'intermediate',
            'training_days' => 4,
            'diet' => 'omnivore',
            'budget' => 'moderate',
            'caffeine' => 'normal',
            'allergies' => 'peanuts',
            'health_notes' => null,
            'consent' => true,
        ], $overrides);
    }

    public function test_approved_customer_can_generate_guide_without_spending_credits(): void
    {
        $this->app->instance(SupplementAdvisor::class, new MockSupplementAdvisor);
        $user = $this->approvedUser(5);

        $response = $this->actingAs($user)
            ->postJson('/api/supplement-guides', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('guide.title', 'Muscle & Strength Essentials')
            ->assertJsonPath('remaining_today', config('fitness.supplements.daily_limit') - 1);

        $this->assertNotEmpty($response->json('guide.supplements'));
        $this->assertNotEmpty($response->json('guide.supplements.0.where_to_buy'));
        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertDatabaseHas('supplement_guides', ['user_id' => $user->id, 'model' => 'mock']);
    }

    public function test_validation_rejects_incomplete_or_unconsented_requests(): void
    {
        $this->app->instance(SupplementAdvisor::class, new MockSupplementAdvisor);
        $user = $this->approvedUser();

        $this->actingAs($user)
            ->postJson('/api/supplement-guides', $this->validPayload(['consent' => false, 'age' => 10]))
            ->assertJsonValidationErrors(['consent', 'age']);

        $this->assertSame(0, SupplementGuide::count());
    }

    public function test_daily_limit_blocks_extra_guides(): void
    {
        config(['fitness.supplements.daily_limit' => 2]);
        $this->app->instance(SupplementAdvisor::class, new MockSupplementAdvisor);
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/supplement-guides', $this->validPayload())->assertCreated();
        $this->actingAs($user)->postJson('/api/supplement-guides', $this->validPayload())->assertCreated();
        $this->actingAs($user)
            ->postJson('/api/supplement-guides', $this->validPayload())
            ->assertStatus(429)
            ->assertJsonPath('code', 'daily_limit');
    }

    public function test_index_prefills_from_assistant_profile_and_latest_body_weight(): void
    {
        $user = $this->approvedUser();
        AssistantProfile::create([
            'user_id' => $user->id,
            'sex' => 'female',
            'age' => 28,
            'height_cm' => 165,
            'weight_kg' => 60,
            'goal' => 'lose',
            'level' => 'beginner',
            'health_notes' => 'mild asthma',
        ]);
        BodyEntry::create([
            'user_id' => $user->id,
            'measured_on' => now()->toDateString(),
            'weight_kg' => 58.4,
        ]);

        $this->actingAs($user)
            ->getJson('/api/supplement-guides')
            ->assertOk()
            ->assertJsonPath('prefill.sex', 'female')
            ->assertJsonPath('prefill.age', 28)
            ->assertJsonPath('prefill.weight_kg', 58.4)
            ->assertJsonPath('prefill.goal', 'lose')
            ->assertJsonPath('prefill.health_notes', 'mild asthma');
    }

    public function test_users_can_only_view_and_delete_their_own_guides(): void
    {
        $this->app->instance(SupplementAdvisor::class, new MockSupplementAdvisor);
        $owner = $this->approvedUser();
        $other = $this->approvedUser();

        $id = $this->actingAs($owner)
            ->postJson('/api/supplement-guides', $this->validPayload())
            ->assertCreated()
            ->json('guide.id');

        $this->actingAs($other)->getJson("/api/supplement-guides/{$id}")->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/supplement-guides/{$id}")->assertNotFound();

        $this->actingAs($owner)->getJson("/api/supplement-guides/{$id}")->assertOk();
        $this->actingAs($owner)->deleteJson("/api/supplement-guides/{$id}")->assertOk();
        $this->assertDatabaseMissing('supplement_guides', ['id' => $id]);
    }

    public function test_unapproved_user_cannot_access_supplement_guides(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/supplement-guides')->assertForbidden();
        $this->actingAs($user)->postJson('/api/supplement-guides', $this->validPayload())->assertForbidden();
    }

    public function test_advisor_failure_returns_friendly_error_and_saves_nothing(): void
    {
        $this->app->instance(SupplementAdvisor::class, new class implements SupplementAdvisor
        {
            public function recommend(array $profile): ScanReport
            {
                throw new ScanFailedException('Busy right now.', 503, 'Overloaded');
            }
        });

        $user = $this->approvedUser();

        $this->actingAs($user)
            ->postJson('/api/supplement-guides', $this->validPayload())
            ->assertStatus(503)
            ->assertJsonPath('message', 'Busy right now.');

        $this->assertSame(0, SupplementGuide::count());
    }

    public function test_result_normalizer_sanitizes_unknown_stores_and_rejects_empty_list(): void
    {
        $normalized = SupplementResult::normalize([
            'title' => 'Test Stack',
            'summary' => 'Summary',
            'food_first_note' => 'Eat well',
            'supplements' => [[
                'name' => 'Creatine Monohydrate',
                'category' => 'Strength',
                'priority' => 'invalid-priority',
                'why_for_you' => 'Helps strength',
                'dosage' => '5g daily',
                'timing' => 'Anytime',
                'top_brands' => ['Thorne'],
                'what_to_look_for' => 'Pure',
                'cautions' => '',
                'where_to_buy' => [[
                    'store' => 'SketchySite',
                    'search_query' => 'Creatine',
                    'note' => 'Fast',
                ]],
            ]],
            'avoid' => [],
            'buying_tips' => [],
            'safety_disclaimer' => '',
        ]);

        $this->assertSame('helpful', $normalized['supplements'][0]['priority']);
        $this->assertSame('iHerb', $normalized['supplements'][0]['where_to_buy'][0]['store']);
        $this->assertNotEmpty($normalized['safety_disclaimer']);

        $this->expectException(ScanFailedException::class);
        SupplementResult::normalize(['supplements' => []]);
    }

    public function test_user_can_ask_followup_question_about_their_supplement_guide(): void
    {
        $this->app->instance(SupplementAdvisor::class, new MockSupplementAdvisor);
        $this->app->instance(FitnessAssistant::class, new MockFitnessAssistant);
        $owner = $this->approvedUser();
        $other = $this->approvedUser();

        $id = $this->actingAs($owner)
            ->postJson('/api/supplement-guides', $this->validPayload())
            ->assertCreated()
            ->json('guide.id');

        $this->actingAs($owner)
            ->postJson("/api/supplement-guides/{$id}/ask", ['question' => 'Can I take creatine with whey?'])
            ->assertOk()
            ->assertJsonStructure(['answer']);

        $this->actingAs($other)
            ->postJson("/api/supplement-guides/{$id}/ask", ['question' => 'Can I take creatine?'])
            ->assertNotFound();
    }
}
