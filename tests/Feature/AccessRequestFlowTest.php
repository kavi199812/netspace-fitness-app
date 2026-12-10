<?php

namespace Tests\Feature;

use App\Mail\AccessApproved;
use App\Mail\AccessRejected;
use App\Mail\AccessRequestSubmitted;
use App\Models\AccessRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccessRequestFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['fitness.admin_email' => 'owner@example.com', 'fitness.initial_credits' => 50]);
        Mail::fake();
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    public function test_register_signs_the_customer_in_with_no_access(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Nimal', 'email' => 'nimal@example.com', 'password' => 'secret-pass-1',
        ])->assertCreated()->assertJsonPath('user.access_status', 'none');

        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.email', 'nimal@example.com');
    }

    public function test_register_cannot_set_admin_or_credits(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Sneaky', 'email' => 's@example.com', 'password' => 'secret-pass-1',
            'is_admin' => true, 'scan_credits' => 9999,
        ])->assertCreated()->assertJsonPath('user.is_admin', false)->assertJsonPath('user.scan_credits', 0);
    }

    public function test_api_requires_login(): void
    {
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/access-request', ['etsy_order_id' => '1234567890'])->assertUnauthorized();
    }

    public function test_submitting_an_order_id_creates_a_pending_request_and_emails_the_owner(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->postJson('/api/access-request', ['etsy_order_id' => '#1234567890'])
            ->assertCreated()
            ->assertJsonPath('user.access_status', 'pending');

        $this->assertDatabaseHas('access_requests', ['user_id' => $user->id, 'etsy_order_id' => '1234567890', 'status' => 'pending']);
        Mail::assertSent(AccessRequestSubmitted::class, fn ($m) => $m->hasTo('owner@example.com'));
    }

    public function test_bad_order_ids_are_rejected(): void
    {
        $user = User::factory()->create();

        foreach (['', 'abc', '123', '12345678901234567890'] as $bad) {
            $this->actingAs($user)->postJson('/api/access-request', ['etsy_order_id' => $bad])->assertUnprocessable();
        }
    }

    public function test_one_order_id_cannot_unlock_two_accounts(): void
    {
        $first = User::factory()->create();
        $second = User::factory()->create();

        $this->actingAs($first)->postJson('/api/access-request', ['etsy_order_id' => '1234567890'])->assertCreated();
        $this->actingAs($second)->postJson('/api/access-request', ['etsy_order_id' => '1234567890'])
            ->assertUnprocessable()->assertJsonValidationErrors('etsy_order_id');
    }

    public function test_a_customer_can_fix_a_typo_while_pending(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/access-request', ['etsy_order_id' => '1111111111'])->assertCreated();
        $this->actingAs($user)->postJson('/api/access-request', ['etsy_order_id' => '2222222222'])->assertCreated();

        $this->assertSame(1, AccessRequest::count());
        $this->assertDatabaseHas('access_requests', ['user_id' => $user->id, 'etsy_order_id' => '2222222222']);
    }

    public function test_customers_cannot_use_admin_endpoints(): void
    {
        $user = User::factory()->create();
        $request = AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => '1234567890']);

        $this->actingAs($user)->getJson('/api/admin/access-requests')->assertForbidden();
        $this->actingAs($user)->postJson("/api/admin/access-requests/{$request->id}/approve")->assertForbidden();
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_approving_grants_credits_once_and_emails_the_customer(): void
    {
        $customer = User::factory()->create();
        $request = AccessRequest::create(['user_id' => $customer->id, 'etsy_order_id' => '1234567890']);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/access-requests/{$request->id}/approve")->assertOk();

        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(50, $customer->fresh()->scan_credits);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $customer->id, 'amount' => 50, 'balance_after' => 50, 'reason' => 'approval_grant',
        ]);
        Mail::assertSent(AccessApproved::class, fn ($m) => $m->hasTo($customer->email));

        // Double-click / replay must not grant credits twice.
        $this->actingAs($admin)->postJson("/api/admin/access-requests/{$request->id}/approve")->assertStatus(409);
        $this->assertSame(50, $customer->fresh()->scan_credits);
    }

    public function test_rejecting_frees_the_order_id_and_emails_the_customer(): void
    {
        $customer = User::factory()->create();
        $request = AccessRequest::create(['user_id' => $customer->id, 'etsy_order_id' => '1234567890']);

        $this->actingAs($this->admin())
            ->postJson("/api/admin/access-requests/{$request->id}/reject", ['note' => 'Not found in my orders'])
            ->assertOk();

        $request->refresh();
        $this->assertSame('rejected', $request->status);
        $this->assertNull($request->etsy_order_id);
        $this->assertSame('1234567890', $request->rejected_order_id);
        $this->assertSame(0, $customer->fresh()->scan_credits);
        Mail::assertSent(AccessRejected::class, fn ($m) => $m->hasTo($customer->email));

        // The ID is free again: its real owner can use it.
        $realOwner = User::factory()->create();
        $this->actingAs($realOwner)->postJson('/api/access-request', ['etsy_order_id' => '1234567890'])->assertCreated();

        // And the rejected customer can resubmit a corrected ID.
        $this->actingAs($customer)->postJson('/api/access-request', ['etsy_order_id' => '9999999999'])
            ->assertCreated()->assertJsonPath('user.access_status', 'pending');
    }

    public function test_admin_lists_pending_requests(): void
    {
        $customer = User::factory()->create();
        AccessRequest::create(['user_id' => $customer->id, 'etsy_order_id' => '1234567890']);

        $this->actingAs($this->admin())->getJson('/api/admin/access-requests')
            ->assertOk()
            ->assertJsonCount(1, 'requests')
            ->assertJsonPath('requests.0.etsy_order_id', '1234567890')
            ->assertJsonPath('requests.0.user.email', $customer->email);
    }
}
