<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\CreditTransaction;
use App\Models\User;
use App\Services\AppSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fitness.require_order_id' => false, 'fitness.initial_credits' => 50]);
    }

    private function signUp(string $email = 'new@example.com')
    {
        return $this->postJson('/api/register', ['name' => 'New Person', 'email' => $email, 'password' => 'password-123']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    public function test_signing_up_gives_access_and_fifty_credits_at_once(): void
    {
        $this->signUp()
            ->assertCreated()
            ->assertJsonPath('user.access_status', 'approved')
            ->assertJsonPath('user.scan_credits', 50);

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertDatabaseHas('access_requests', ['user_id' => $user->id, 'status' => 'approved', 'etsy_order_id' => null]);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $user->id, 'amount' => 50, 'reason' => 'free_signup']);
        $this->getJson('/api/food-log')->assertOk();
    }

    public function test_the_credits_are_given_only_once(): void
    {
        $this->signUp()->assertCreated();
        $user = User::where('email', 'new@example.com')->firstOrFail();

        $this->actingAs($user)->getJson('/api/me')->assertOk();
        $this->actingAs($user)->getJson('/api/me')->assertJsonPath('user.scan_credits', 50);
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login', ['email' => 'new@example.com', 'password' => 'password-123'])->assertJsonPath('user.scan_credits', 50);

        $this->assertSame(1, CreditTransaction::where('user_id', $user->id)->count());
    }

    public function test_people_who_were_already_waiting_get_in_when_they_next_open_the_app(): void
    {
        $noOrder = User::factory()->create();
        $pending = User::factory()->create();
        AccessRequest::create(['user_id' => $pending->id, 'etsy_order_id' => '1234567890', 'status' => 'pending']);

        $this->actingAs($noOrder)->getJson('/api/me')->assertJsonPath('user.access_status', 'approved')->assertJsonPath('user.scan_credits', 50);
        $this->actingAs($pending)->getJson('/api/me')->assertJsonPath('user.access_status', 'approved')->assertJsonPath('user.scan_credits', 50);

        $this->assertDatabaseHas('access_requests', ['user_id' => $pending->id, 'etsy_order_id' => '1234567890']);
    }

    public function test_rejected_suspended_and_admin_accounts_get_nothing(): void
    {
        $rejected = User::factory()->create();
        AccessRequest::create(['user_id' => $rejected->id, 'status' => 'rejected']);
        $suspended = User::factory()->create();
        $suspended->is_active = false;
        $suspended->save();
        $admin = $this->admin();

        foreach ([$rejected, $suspended, $admin] as $user) {
            $this->actingAs($user)->getJson('/api/me')->assertOk()->assertJsonPath('user.scan_credits', 0);
        }

        $this->assertSame(0, CreditTransaction::count());
    }

    public function test_the_owner_can_turn_the_order_id_back_on(): void
    {
        $this->actingAs($this->admin())->getJson('/api/admin/settings')->assertJsonPath('require_order_id', false);

        $this->actingAs($this->admin())->putJson('/api/admin/settings', ['require_order_id' => true])
            ->assertOk()
            ->assertJsonPath('require_order_id', true);

        $this->assertTrue(app(AppSettings::class)->requireOrderId());
        $this->postJson('/api/logout');

        $this->signUp('later@example.com')
            ->assertCreated()
            ->assertJsonPath('user.access_status', 'none')
            ->assertJsonPath('user.scan_credits', 0);
    }

    public function test_the_number_of_free_credits_follows_the_settings_page(): void
    {
        app(AppSettings::class)->saveInitialCredits(20);

        $this->signUp()->assertJsonPath('user.scan_credits', 20);
    }

    public function test_one_address_cannot_create_endless_accounts(): void
    {
        config(['fitness.signups_per_ip_per_day' => 3]);

        foreach (range(1, 3) as $i) {
            $this->signUp("person{$i}@example.com")->assertCreated();
            $this->postJson('/api/logout');
        }

        $this->signUp('person4@example.com')->assertStatus(429);
    }
}
