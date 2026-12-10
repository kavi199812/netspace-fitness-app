<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\BodyEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BodyEntryTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);

        return $user;
    }

    public function test_customer_saves_weight_and_measurements_for_a_day(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/body', [
            'measured_on' => '2026-11-20', 'weight_kg' => 72.46, 'waist_cm' => 81, 'chest_cm' => 98.5,
        ])
            ->assertCreated()
            ->assertJsonPath('entry.weight_kg', 72.5)
            ->assertJsonPath('entry.waist_cm', 81)
            ->assertJsonPath('entry.hips_cm', null);

        $this->assertDatabaseHas('body_entries', ['user_id' => $user->id, 'measured_on' => '2026-11-20']);
    }

    public function test_saving_the_same_day_again_replaces_it(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20', 'weight_kg' => 72, 'waist_cm' => 81])->assertCreated();
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20', 'weight_kg' => 71.5])
            ->assertOk()
            ->assertJsonPath('entry.weight_kg', 71.5)
            ->assertJsonPath('entry.waist_cm', null);

        $this->assertSame(1, BodyEntry::where('user_id', $user->id)->count());
    }

    public function test_an_empty_entry_and_silly_numbers_are_rejected(): void
    {
        $user = $this->approvedUser();

        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20'])->assertJsonValidationErrors('weight_kg');
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20', 'weight_kg' => 5])->assertJsonValidationErrors('weight_kg');
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20', 'weight_kg' => 'heavy'])->assertJsonValidationErrors('weight_kg');
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => '2026-11-20', 'waist_cm' => 900])->assertJsonValidationErrors('waist_cm');
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => 'yesterday', 'weight_kg' => 70])->assertJsonValidationErrors('measured_on');
        $this->actingAs($user)->postJson('/api/body', ['measured_on' => now()->addDays(30)->toDateString(), 'weight_kg' => 70])->assertJsonValidationErrors('measured_on');

        $this->assertSame(0, BodyEntry::count());
    }

    public function test_the_list_is_newest_first_and_only_my_own(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();

        BodyEntry::create(['user_id' => $me->id, 'measured_on' => '2026-11-18', 'weight_kg' => 73]);
        BodyEntry::create(['user_id' => $me->id, 'measured_on' => '2026-11-20', 'weight_kg' => 72]);
        BodyEntry::create(['user_id' => $other->id, 'measured_on' => '2026-11-19', 'weight_kg' => 99]);

        $this->actingAs($me)->getJson('/api/body')
            ->assertOk()
            ->assertJsonCount(2, 'entries')
            ->assertJsonPath('entries.0.measured_on', '2026-11-20')
            ->assertJsonPath('entries.1.weight_kg', 73);
    }

    public function test_a_customer_deletes_their_entry_but_not_someone_elses(): void
    {
        $me = $this->approvedUser();
        $other = $this->approvedUser();

        $mine = BodyEntry::create(['user_id' => $me->id, 'measured_on' => '2026-11-20', 'weight_kg' => 72]);
        $theirs = BodyEntry::create(['user_id' => $other->id, 'measured_on' => '2026-11-20', 'weight_kg' => 90]);

        $this->actingAs($me)->deleteJson("/api/body/{$theirs->id}")->assertNotFound();
        $this->actingAs($me)->deleteJson("/api/body/{$mine->id}")->assertOk();

        $this->assertDatabaseMissing('body_entries', ['id' => $mine->id]);
        $this->assertDatabaseHas('body_entries', ['id' => $theirs->id]);
    }

    public function test_only_approved_customers_can_use_it(): void
    {
        $this->getJson('/api/body')->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson('/api/body')->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson('/api/body', ['measured_on' => '2026-11-20', 'weight_kg' => 70])->assertForbidden();
    }
}
