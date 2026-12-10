<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\CreditTransaction;
use App\Models\FoodLogEntry;
use App\Models\FoodScan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminCustomersTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['name' => 'Shop Owner']);
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    /** A customer; $status = approved|pending|rejected|null (no order submitted yet). */
    private function customer(?string $status = 'approved', array $attrs = []): User
    {
        $user = User::factory()->create($attrs);

        if ($status) {
            AccessRequest::create([
                'user_id' => $user->id,
                'etsy_order_id' => $status === 'rejected' ? null : (string) random_int(1000000000, 9999999999),
                'rejected_order_id' => $status === 'rejected' ? (string) random_int(1000000000, 9999999999) : null,
                'status' => $status,
            ]);
        }

        return $user->fresh();
    }

    // ------------------------------------------------------------- access

    public function test_only_the_admin_can_use_the_customer_tools(): void
    {
        $customer = $this->customer();
        $target = $this->customer();

        foreach (['/api/admin/customers', "/api/admin/customers/{$target->id}", '/api/admin/stats'] as $url) {
            $this->actingAs($customer)->getJson($url)->assertForbidden();
        }
        $this->actingAs($customer)->patchJson("/api/admin/customers/{$target->id}", ['is_active' => false])->assertForbidden();
        $this->actingAs($customer)->postJson("/api/admin/customers/{$target->id}/credits", ['mode' => 'add', 'amount' => 5])->assertForbidden();
        $this->actingAs($customer)->deleteJson("/api/admin/customers/{$target->id}", ['confirm_email' => $target->email])->assertForbidden();

        $this->assertTrue($target->fresh()->is_active);
        $this->assertSame(0, $target->fresh()->scan_credits);
        $this->assertNotNull(User::find($target->id));
    }

    public function test_guests_are_asked_to_sign_in(): void
    {
        $this->getJson('/api/admin/customers')->assertUnauthorized();
        $this->getJson('/api/admin/stats')->assertUnauthorized();
    }

    // -------------------------------------------------------------- stats

    public function test_dashboard_numbers(): void
    {
        $admin = $this->admin();
        $a = $this->customer('approved');
        $b = $this->customer('approved');
        $this->customer('pending');
        $suspended = $this->customer('approved');
        $suspended->forceFill(['is_active' => false])->save();
        foreach ([$a, $b] as $u) {
            $u->forceFill(['scan_credits' => 10])->save();
        }
        $suspended->forceFill(['scan_credits' => 5])->save();
        $admin->forceFill(['scan_credits' => 999])->save(); // the owner is not a customer

        FoodScan::create(['user_id' => $a->id, 'model' => 'm', 'result' => ['x' => 1]]);
        $old = FoodScan::create(['user_id' => $a->id, 'model' => 'm', 'result' => ['x' => 1]]);
        $old->forceFill(['created_at' => now()->subDays(45)])->save();

        $stats = $this->actingAs($admin)->getJson('/api/admin/stats')->assertOk()->json();

        $this->assertSame(4, $stats['customers']);
        $this->assertSame(3, $stats['active']);
        $this->assertSame(1, $stats['suspended']);
        $this->assertSame(1, $stats['pending_requests']);
        $this->assertSame(1, $stats['scans_30d']);
        $this->assertSame(25, $stats['credits_outstanding']);
    }

    // --------------------------------------------------------------- list

    public function test_the_list_shows_customers_not_admins(): void
    {
        $admin = $this->admin();
        $alice = $this->customer('approved', ['name' => 'Alice Perera', 'email' => 'alice@example.test']);
        $alice->forceFill(['scan_credits' => 12, 'last_login_at' => now()])->save();
        FoodScan::create(['user_id' => $alice->id, 'model' => 'm', 'result' => ['x' => 1]]);

        $list = $this->actingAs($admin)->getJson('/api/admin/customers')->assertOk()->json('customers');

        $this->assertCount(1, $list);
        $this->assertSame('Alice Perera', $list[0]['name']);
        $this->assertSame('approved', $list[0]['access_status']);
        $this->assertSame(12, $list[0]['scan_credits']);
        $this->assertSame(1, $list[0]['scans_total']);
        $this->assertTrue($list[0]['is_active']);
        $this->assertNotNull($list[0]['last_login_at']);
        $this->assertArrayNotHasKey('password', $list[0]);
        $this->assertSame([], array_filter($list, fn ($c) => $c['name'] === 'Shop Owner'));
    }

    public function test_filtering_by_status(): void
    {
        $admin = $this->admin();
        $approved = $this->customer('approved', ['name' => 'Approved One']);
        $pending = $this->customer('pending', ['name' => 'Pending One']);
        $rejected = $this->customer('rejected', ['name' => 'Rejected One']);
        $none = $this->customer(null, ['name' => 'Nothing Yet']);
        $suspended = $this->customer('approved', ['name' => 'Suspended One']);
        $suspended->forceFill(['is_active' => false])->save();

        $names = fn (string $status) => collect($this->actingAs($admin)->getJson("/api/admin/customers?status={$status}")->json('customers'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Approved One', 'Nothing Yet', 'Pending One', 'Rejected One', 'Suspended One'], $names('all'));
        $this->assertSame(['Approved One', 'Nothing Yet', 'Pending One', 'Rejected One'], $names('active'));
        $this->assertSame(['Suspended One'], $names('suspended'));
        $this->assertSame(['Pending One'], $names('pending'));
        $this->assertSame(['Approved One', 'Suspended One'], $names('approved'));
        $this->assertSame(['Rejected One'], $names('rejected'));
        $this->assertSame(['Nothing Yet'], $names('none'));

        $this->actingAs($admin)->getJson('/api/admin/customers?status=bogus')->assertUnprocessable();
    }

    public function test_searching_by_name_email_or_order_number(): void
    {
        $admin = $this->admin();
        $this->customer('approved', ['name' => 'Nimal Silva', 'email' => 'nimal@example.test']);
        $order = $this->customer('approved', ['name' => 'Kamal Fernando', 'email' => 'kamal@example.test']);
        $orderId = $order->accessRequest->etsy_order_id;
        $this->customer('approved', ['name' => '100% Real_Name', 'email' => 'real@example.test']);

        $find = fn (string $q) => collect($this->actingAs($admin)->getJson('/api/admin/customers?search='.urlencode($q))->json('customers'))->pluck('name')->all();

        $this->assertSame(['Nimal Silva'], $find('nimal'));
        $this->assertSame(['Kamal Fernando'], $find('KAMAL@example'));
        $this->assertSame(['Kamal Fernando'], $find($orderId));
        $this->assertSame(['100% Real_Name'], $find('100%'));   // % is a plain character, not a wildcard
        $this->assertSame([], $find('%'.'zzz'));
        $this->assertCount(3, $find('example.test'));
    }

    public function test_the_list_is_paginated_newest_first(): void
    {
        $admin = $this->admin();
        foreach (range(1, 21) as $i) {
            $this->customer(null, ['name' => "Customer {$i}"]);
        }

        $first = $this->actingAs($admin)->getJson('/api/admin/customers')->assertJsonCount(20, 'customers')->assertJsonPath('has_more', true);
        $this->assertSame('Customer 21', $first->json('customers.0.name'));
        $this->actingAs($admin)->getJson('/api/admin/customers?page=2')->assertJsonCount(1, 'customers')->assertJsonPath('has_more', false);
    }

    // ------------------------------------------------------------- detail

    public function test_customer_detail_has_usage_access_and_recent_credit_history(): void
    {
        $admin = $this->admin();
        $c = $this->customer('approved', ['name' => 'Detail Person']);
        $c->forceFill(['admin_note' => 'Paid by bank transfer'])->save();
        FoodScan::create(['user_id' => $c->id, 'model' => 'm', 'result' => ['x' => 1]]);
        FoodLogEntry::create(['user_id' => $c->id, 'eaten_on' => now()->toDateString(), 'meal_type' => 'lunch', 'name' => 'Rice', 'calories' => 300]);
        foreach (range(1, 25) as $i) {
            CreditTransaction::create(['user_id' => $c->id, 'amount' => 1, 'balance_after' => $i, 'reason' => 'approval_grant']);
        }

        $res = $this->actingAs($admin)->getJson("/api/admin/customers/{$c->id}")->assertOk();
        $detail = $res->json('customer');

        $this->assertSame('Detail Person', $detail['name']);
        $this->assertSame('Paid by bank transfer', $detail['admin_note']);
        $this->assertSame('approved', $detail['access']['status']);
        $this->assertSame($c->accessRequest->etsy_order_id, $detail['access']['etsy_order_id']);
        $this->assertSame(['scans' => 1, 'food_entries' => 1, 'workouts' => 0, 'plans' => 0], $detail['usage']);
        $this->assertCount(20, $res->json('transactions'));            // only the latest 20
        $this->assertSame(25, $res->json('transactions.0.balance_after')); // newest first
        $this->assertArrayNotHasKey('password', $detail);
    }

    public function test_the_owner_and_unknown_ids_are_not_found(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->getJson("/api/admin/customers/{$admin->id}")->assertNotFound();
        $this->actingAs($admin)->patchJson("/api/admin/customers/{$admin->id}", ['is_active' => false])->assertNotFound();
        $this->actingAs($admin)->postJson("/api/admin/customers/{$admin->id}/credits", ['mode' => 'add', 'amount' => 1])->assertNotFound();
        $this->actingAs($admin)->deleteJson("/api/admin/customers/{$admin->id}", ['confirm_email' => $admin->email])->assertNotFound();
        $this->actingAs($admin)->getJson('/api/admin/customers/999999')->assertNotFound();

        $this->assertTrue($admin->fresh()->is_active);
        $this->assertNotNull(User::find($admin->id));
    }

    // ------------------------------------------------ suspend / reactivate

    public function test_a_suspended_customer_is_locked_out_but_can_see_why_and_sign_out(): void
    {
        $admin = $this->admin();
        $c = $this->customer('approved');

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['is_active' => false])
            ->assertOk()->assertJsonPath('customer.is_active', false);
        $this->assertFalse($c->fresh()->is_active);

        $suspended = $c->fresh();
        foreach (['/api/food-log', '/api/workouts', '/api/goals', '/api/plan/today', '/api/exercises'] as $url) {
            $this->actingAs($suspended)->getJson($url)->assertForbidden()->assertJsonPath('code', 'suspended');
        }
        $this->actingAs($suspended)->postJson('/api/scans', [])->assertForbidden()->assertJsonPath('code', 'suspended');
        $this->actingAs($suspended)->postJson('/api/access-request', ['etsy_order_id' => '1234567890'])->assertForbidden()->assertJsonPath('code', 'suspended');

        // Still allowed: see their own state (so the app can say "suspended") and sign out.
        $this->actingAs($suspended)->getJson('/api/me')->assertOk()->assertJsonPath('user.is_active', false);
        $this->actingAs($suspended)->postJson('/api/logout')->assertOk();
    }

    public function test_a_suspended_customer_cannot_sign_in_and_can_after_reactivation(): void
    {
        $admin = $this->admin();
        $c = User::factory()->create(['email' => 'locked@example.test', 'password' => 'correct-horse-9']);
        $creds = ['email' => 'locked@example.test', 'password' => 'correct-horse-9'];

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['is_active' => false])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', $creds)->assertUnprocessable()->assertJsonValidationErrors('email')
            ->assertJsonPath('errors.email.0', 'This account has been suspended. Please contact the shop.');
        $this->assertGuest();

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['is_active' => true])->assertOk()->assertJsonPath('customer.is_active', true);
        $this->app['auth']->forgetGuards();

        $this->postJson('/api/login', $creds)->assertOk()->assertJsonPath('user.is_active', true);
        $this->assertAuthenticatedAs($c->fresh());
    }

    public function test_suspending_ends_their_open_sessions(): void
    {
        $admin = $this->admin();
        $c = $this->customer();
        $other = $this->customer();
        foreach ([[$c->id, 's1'], [$c->id, 's2'], [$other->id, 's3']] as [$uid, $sid]) {
            DB::table('sessions')->insert(['id' => $sid, 'user_id' => $uid, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()]);
        }

        $oldToken = $c->remember_token;
        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['is_active' => false])->assertOk();

        $this->assertSame(0, DB::table('sessions')->where('user_id', $c->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count()); // others untouched
        $this->assertNotSame($oldToken, $c->fresh()->remember_token); // "remember me" cookies stop working too
    }

    public function test_an_admin_note_is_private_and_can_be_cleared(): void
    {
        $admin = $this->admin();
        $c = $this->customer();

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['admin_note' => '  Refund asked on 3 Dec  '])
            ->assertOk()->assertJsonPath('customer.admin_note', 'Refund asked on 3 Dec');
        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['admin_note' => ''])->assertJsonPath('customer.admin_note', null);

        // The customer never sees it.
        $c->forceFill(['admin_note' => 'secret'])->save();
        $this->actingAs($c->fresh())->getJson('/api/me')->assertOk()->assertJsonMissingPath('user.admin_note');
        $this->assertStringNotContainsString('secret', $this->actingAs($c->fresh())->getJson('/api/me')->getContent());
    }

    public function test_update_validation(): void
    {
        $admin = $this->admin();
        $c = $this->customer();

        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['is_active' => 'maybe'])->assertUnprocessable();
        $this->actingAs($admin)->patchJson("/api/admin/customers/{$c->id}", ['admin_note' => str_repeat('x', 2001)])->assertUnprocessable();
        $this->assertTrue($c->fresh()->is_active);
    }

    public function test_signing_up_cannot_set_status_credits_notes_or_admin(): void
    {
        // Mass assignment: sign-up cannot smuggle in these columns.
        $this->postJson('/api/register', ['name' => 'Sneaky', 'email' => 'sneaky@example.test', 'password' => 'a-long-password', 'is_active' => false, 'scan_credits' => 500, 'admin_note' => 'x', 'is_admin' => true])->assertCreated();
        $sneaky = User::where('email', 'sneaky@example.test')->first();

        $this->assertTrue($sneaky->is_active);
        $this->assertSame(0, $sneaky->scan_credits);
        $this->assertFalse($sneaky->is_admin);
        $this->assertNull($sneaky->admin_note);
    }

    // ------------------------------------------------------------ credits

    public function test_adding_credits_is_recorded_with_who_and_why(): void
    {
        $admin = $this->admin();
        $c = $this->customer();
        $c->forceFill(['scan_credits' => 10])->save();

        $res = $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'add', 'amount' => 15, 'note' => '  Goodwill after a failed scan  '])
            ->assertOk()->assertJsonPath('changed', true)->assertJsonPath('scan_credits', 25)
            ->assertJsonPath('transaction.amount', 15)->assertJsonPath('transaction.balance_after', 25)->assertJsonPath('transaction.note', 'Goodwill after a failed scan');

        $this->assertSame(25, $c->fresh()->scan_credits);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $c->id, 'amount' => 15, 'balance_after' => 25, 'reason' => 'admin_adjust']);
        $this->assertSame($admin->id, CreditTransaction::latest('id')->first()->meta['by_admin']);
        $this->assertTrue($res->json('transaction.by_admin'));
    }

    public function test_removing_credits_never_goes_below_zero(): void
    {
        $admin = $this->admin();
        $c = $this->customer();
        $c->forceFill(['scan_credits' => 10])->save();

        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'remove', 'amount' => 4])
            ->assertOk()->assertJsonPath('scan_credits', 6)->assertJsonPath('transaction.amount', -4);

        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'remove', 'amount' => 7])
            ->assertUnprocessable()->assertJsonValidationErrors('amount')
            ->assertJsonPath('errors.amount.0', 'This customer only has 6 credits.');

        $this->assertSame(6, $c->fresh()->scan_credits);
        $this->assertSame(1, CreditTransaction::where('user_id', $c->id)->count()); // the refused change left no trace
    }

    public function test_setting_an_exact_balance(): void
    {
        $admin = $this->admin();
        $c = $this->customer();
        $c->forceFill(['scan_credits' => 40])->save();

        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'set', 'amount' => 5])
            ->assertOk()->assertJsonPath('changed', true)->assertJsonPath('scan_credits', 5)->assertJsonPath('transaction.amount', -35);
        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'set', 'amount' => 0])
            ->assertOk()->assertJsonPath('scan_credits', 0)->assertJsonPath('transaction.amount', -5);

        // Setting it to what it already is changes nothing and writes nothing.
        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'set', 'amount' => 0])
            ->assertOk()->assertJsonPath('changed', false)->assertJsonPath('transaction', null);
        $this->assertSame(2, CreditTransaction::where('user_id', $c->id)->count());
    }

    public function test_credit_input_is_validated(): void
    {
        $admin = $this->admin();
        $c = $this->customer();
        $url = "/api/admin/customers/{$c->id}/credits";

        foreach ([[], ['mode' => 'give', 'amount' => 5], ['mode' => 'add'], ['mode' => 'add', 'amount' => 0], ['mode' => 'remove', 'amount' => 0], ['mode' => 'add', 'amount' => -3], ['mode' => 'add', 'amount' => 'lots'], ['mode' => 'add', 'amount' => 100001], ['mode' => 'add', 'amount' => 1.5], ['mode' => 'add', 'amount' => 5, 'note' => str_repeat('n', 201)]] as $bad) {
            $this->actingAs($admin)->postJson($url, $bad)->assertUnprocessable();
        }

        $this->assertSame(0, $c->fresh()->scan_credits);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_adjusted_credits_are_what_the_customer_can_spend(): void
    {
        $admin = $this->admin();
        $c = $this->customer('approved');

        $this->actingAs($admin)->postJson("/api/admin/customers/{$c->id}/credits", ['mode' => 'set', 'amount' => 3])->assertOk();

        $this->actingAs($c->fresh())->getJson('/api/me')->assertJsonPath('user.scan_credits', 3);
    }

    // ------------------------------------------------------------- delete

    public function test_deleting_a_customer_needs_their_email_and_removes_their_data(): void
    {
        $admin = $this->admin();
        $c = $this->customer('approved', ['email' => 'goodbye@example.test']);
        FoodLogEntry::create(['user_id' => $c->id, 'eaten_on' => now()->toDateString(), 'meal_type' => 'lunch', 'name' => 'Rice', 'calories' => 300]);
        CreditTransaction::create(['user_id' => $c->id, 'amount' => 5, 'balance_after' => 5, 'reason' => 'approval_grant']);
        DB::table('sessions')->insert(['id' => 'gone', 'user_id' => $c->id, 'ip_address' => null, 'user_agent' => null, 'payload' => '', 'last_activity' => time()]);

        $url = "/api/admin/customers/{$c->id}";
        $this->actingAs($admin)->deleteJson($url, [])->assertUnprocessable();
        $this->actingAs($admin)->deleteJson($url, ['confirm_email' => 'someone-else@example.test'])->assertUnprocessable()->assertJsonValidationErrors('confirm_email');
        $this->assertNotNull(User::find($c->id));

        $this->actingAs($admin)->deleteJson($url, ['confirm_email' => '  GOODBYE@example.test '])->assertOk();

        $this->assertNull(User::find($c->id));
        $this->assertSame(0, FoodLogEntry::where('user_id', $c->id)->count());
        $this->assertSame(0, CreditTransaction::where('user_id', $c->id)->count());
        $this->assertSame(0, AccessRequest::where('user_id', $c->id)->count());
        $this->assertSame(0, DB::table('sessions')->where('user_id', $c->id)->count());
    }

    // ------------------------------------------------ sign-in bookkeeping

    public function test_the_last_sign_in_time_is_kept(): void
    {
        $user = User::factory()->create(['email' => 'visitor@example.test', 'password' => 'correct-horse-9']);
        $this->assertNull($user->fresh()->last_login_at);

        $this->postJson('/api/login', ['email' => 'visitor@example.test', 'password' => 'correct-horse-9'])->assertOk();
        $this->assertNotNull($user->fresh()->last_login_at);

        $this->postJson('/api/register', ['name' => 'New', 'email' => 'new@example.test', 'password' => 'a-long-password'])->assertCreated();
        $this->assertNotNull(User::where('email', 'new@example.test')->first()->last_login_at);
    }

    // ---------------------------------------------- default credits setting

    public function test_default_credits_on_approval_can_be_changed_in_the_panel(): void
    {
        config(['fitness.initial_credits' => 50]);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/api/admin/settings')->assertOk()->assertJsonPath('initial_credits', 50); // falls back to .env

        $this->actingAs($admin)->putJson('/api/admin/settings', ['initial_credits' => 20])->assertOk()->assertJsonPath('initial_credits', 20);

        $c = $this->customer('pending');
        $request = $c->accessRequest;
        $this->actingAs($admin)->postJson("/api/admin/access-requests/{$request->id}/approve")->assertOk();

        $this->assertSame(20, $c->fresh()->scan_credits);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $c->id, 'amount' => 20, 'reason' => 'approval_grant']);
    }

    public function test_zero_is_a_valid_default_and_bad_values_are_refused(): void
    {
        config(['fitness.initial_credits' => 50]);
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/admin/settings', ['initial_credits' => 0])->assertOk()->assertJsonPath('initial_credits', 0);

        foreach ([-1, 1001, 'many', 2.5] as $bad) {
            $this->actingAs($admin)->putJson('/api/admin/settings', ['initial_credits' => $bad])->assertUnprocessable();
        }

        $this->actingAs($admin)->getJson('/api/admin/settings')->assertJsonPath('initial_credits', 0);
    }

    public function test_customers_cannot_change_the_default_credits(): void
    {
        $this->actingAs($this->customer())->putJson('/api/admin/settings', ['initial_credits' => 999])->assertForbidden();
    }
}
