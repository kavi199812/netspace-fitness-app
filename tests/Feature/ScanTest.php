<?php

namespace Tests\Feature;

use App\Contracts\PlateScanner;
use App\Models\AccessRequest;
use App\Models\FoodScan;
use App\Models\User;
use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;
use App\Services\Scanning\ScanResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ScanTest extends TestCase
{
    use RefreshDatabase;

    private function fakeScanner(?\Throwable $fail = null, bool $isFood = true): void
    {
        $this->app->instance(PlateScanner::class, new class($fail, $isFood) implements PlateScanner
        {
            public function __construct(private ?\Throwable $fail, private bool $isFood) {}

            public function scan(string $imageBytes, string $mediaType): ScanReport
            {
                if ($this->fail) {
                    throw $this->fail;
                }

                return new ScanReport(ScanResult::normalize([
                    'is_food' => $this->isFood,
                    'notes' => 'test',
                    'items' => [
                        ['name' => 'Rice', 'portion_grams' => 200, 'calories' => 260, 'protein_g' => 5, 'carbs_g' => 56, 'fat_g' => 2, 'confidence' => 'high'],
                        ['name' => 'Dhal', 'portion_grams' => 100, 'calories' => 130, 'protein_g' => 7, 'carbs_g' => 16, 'fat_g' => 4, 'confidence' => 'medium'],
                    ],
                ]), 'fake-model', 1200, 150);
            }
        });
    }

    private function approvedUser(int $credits = 5): User
    {
        $user = User::factory()->create();
        AccessRequest::create(['user_id' => $user->id, 'etsy_order_id' => (string) random_int(1000000000, 9999999999), 'status' => 'approved']);
        $user->scan_credits = $credits;
        $user->save();

        return $user;
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->image('plate.jpg', 800, 600);
    }

    public function test_approved_customer_scans_and_spends_one_credit(): void
    {
        $this->fakeScanner();
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])
            ->assertCreated()
            ->assertJsonPath('scan_credits', 4)
            ->assertJsonPath('scan.result.items.0.name', 'Rice')
            ->assertJsonPath('scan.result.totals.calories', 390);

        $this->assertSame(4, $user->fresh()->scan_credits);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $user->id, 'amount' => -1, 'balance_after' => 4, 'reason' => 'scan']);
        $this->assertDatabaseHas('food_scans', ['user_id' => $user->id, 'model' => 'fake-model', 'input_tokens' => 1200]);
    }

    public function test_customer_without_access_cannot_scan(): void
    {
        $this->fakeScanner();
        $user = User::factory()->create();
        $user->scan_credits = 10; // even with credits, no approval means no access
        $user->save();

        $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])->assertForbidden();
        $this->assertSame(10, $user->fresh()->scan_credits);
        $this->assertDatabaseCount('food_scans', 0);
    }

    public function test_no_credits_returns_402_and_nothing_changes(): void
    {
        $this->fakeScanner();
        $user = $this->approvedUser(0);

        $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])
            ->assertStatus(402)->assertJsonPath('code', 'no_credits');
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_invalid_upload_costs_nothing(): void
    {
        $this->fakeScanner();
        $user = $this->approvedUser(3);

        $this->actingAs($user)->postJson('/api/scans', ['image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/scans', [])->assertUnprocessable();
        $this->actingAs($user)->postJson('/api/scans', ['image' => UploadedFile::fake()->image('huge.jpg')->size(6000)])->assertUnprocessable();

        $this->assertSame(3, $user->fresh()->scan_credits);
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_scanner_failure_refunds_the_credit(): void
    {
        $this->fakeScanner(new ScanFailedException('Scanning is very busy right now.', 503, 'rate limited'));
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])
            ->assertStatus(503)->assertJsonPath('message', 'Scanning is very busy right now.');

        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $user->id, 'amount' => -1, 'reason' => 'scan']);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $user->id, 'amount' => 1, 'reason' => 'scan_refund']);
        $this->assertDatabaseCount('food_scans', 0);
    }

    public function test_unexpected_error_refunds_and_does_not_leak_details(): void
    {
        $this->fakeScanner(new \RuntimeException('secret provider detail sk-ant-123'));
        $user = $this->approvedUser(5);

        $response = $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])->assertStatus(500);

        $this->assertStringNotContainsString('sk-ant', $response->getContent());
        $this->assertSame(5, $user->fresh()->scan_credits);
    }

    public function test_photo_without_food_refunds_the_credit(): void
    {
        $this->fakeScanner(isFood: false);
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])
            ->assertUnprocessable()->assertJsonPath('message', "We couldn't find any food in this photo. No credit was used.");

        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertDatabaseCount('food_scans', 0);
    }

    public function test_admin_can_scan_without_credits(): void
    {
        $this->fakeScanner();
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        $this->actingAs($admin)->postJson('/api/scans', ['image' => $this->photo()])->assertCreated();
        $this->assertDatabaseCount('credit_transactions', 0);
    }

    public function test_customer_can_save_edited_portions_and_only_their_own_scan(): void
    {
        $this->fakeScanner();
        $user = $this->approvedUser();
        $scanId = $this->actingAs($user)->postJson('/api/scans', ['image' => $this->photo()])->json('scan.id');

        $payload = ['eaten_on' => now()->toDateString(), 'meal_type' => 'lunch', 'items' => [
            ['name' => 'Rice', 'portion_grams' => 100, 'calories' => 130, 'protein_g' => 2.5, 'carbs_g' => 28, 'fat_g' => 1, 'extra' => 'ignored'],
        ]];

        $this->actingAs($user)->patchJson("/api/scans/{$scanId}", $payload)
            ->assertOk()->assertJsonPath('scan.totals.calories', 130);

        $saved = FoodScan::find($scanId);
        $this->assertNotNull($saved->saved_at);
        $this->assertArrayNotHasKey('extra', $saved->final_items[0]);

        $other = $this->approvedUser();
        $this->actingAs($other)->patchJson("/api/scans/{$scanId}", $payload)->assertNotFound();
    }

    public function test_mock_driver_is_refused_in_production(): void
    {
        config(['fitness.scan.driver' => 'mock']);
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        $this->app->make(PlateScanner::class);
    }
}
