<?php

namespace Tests\Feature;

use App\Contracts\MachineAnalyzer;
use App\Models\AccessRequest;
use App\Models\Exercise;
use App\Models\MachineGuide;
use App\Models\User;
use App\Services\Scanning\MachineResult;
use App\Services\Scanning\MockMachineAnalyzer;
use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class MachineGuideTest extends TestCase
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

    private function fakeAnalyzer(?\Throwable $fail = null, bool $isEquipment = true): void
    {
        $this->app->instance(MachineAnalyzer::class, new class($fail, $isEquipment) implements MachineAnalyzer
        {
            public function __construct(private ?\Throwable $fail, private bool $isEquipment) {}

            public function analyze(array $images, array $libraryNames): ScanReport
            {
                if ($this->fail) {
                    throw $this->fail;
                }

                return new ScanReport(MachineResult::normalize([
                    'is_gym_equipment' => $this->isEquipment,
                    'machine_name' => 'Lat pulldown machine',
                    'summary' => 'Builds your back.',
                    'primary_muscles' => ['Lats'],
                    'secondary_muscles' => ['Biceps'],
                    'how_to_use' => ['Sit down.', 'Pull the bar.'],
                    'setup_tips' => ['Start light.'],
                    'common_mistakes' => ['Swinging.'],
                    'safety' => ['Control the bar.'],
                    'suggested_sets_reps' => '2-3 sets of 10-12',
                    'exercises' => [
                        ['name' => 'lat pulldown', 'how' => 'Pull to chest.', 'search_query' => 'lat pulldown form'],
                        ['name' => 'Behind the machine stretch', 'how' => 'Gentle.', 'search_query' => 'stretch'],
                    ],
                    'confidence' => 'high',
                ]), 'fake-model', 1500, 400);
            }
        });
    }

    private function photos(int $n = 1): array
    {
        return ['images' => array_map(fn ($i) => UploadedFile::fake()->image("m{$i}.jpg", 800, 600), range(1, $n))];
    }

    public function test_photos_become_a_guide_and_cost_one_credit(): void
    {
        $this->fakeAnalyzer();
        Exercise::create(['name' => 'Lat pulldown', 'muscle_group' => 'back', 'equipment' => 'cable', 'tracking' => 'weight_reps']);
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/machine-guides', $this->photos(2))
            ->assertCreated()
            ->assertJsonPath('scan_credits', 4)
            ->assertJsonPath('guide.machine_name', 'Lat pulldown machine')
            ->assertJsonPath('guide.primary_muscles.0', 'Lats')
            ->assertJsonPath('guide.exercises.0.library.name', 'Lat pulldown')
            ->assertJsonPath('guide.exercises.1.library', null);

        $this->assertSame(4, $user->fresh()->scan_credits);
        $this->assertDatabaseHas('machine_guides', ['user_id' => $user->id, 'model' => 'fake-model']);
    }

    public function test_the_upload_is_validated_before_any_credit_is_spent(): void
    {
        $this->fakeAnalyzer();
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/machine-guides', [])->assertJsonValidationErrors('images');
        $this->actingAs($user)->postJson('/api/machine-guides', $this->photos(4))->assertJsonValidationErrors('images');
        $this->actingAs($user)->postJson('/api/machine-guides', ['images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')]])->assertJsonValidationErrors('images.0');

        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertSame(0, MachineGuide::count());
    }

    public function test_no_credits_means_no_analysis(): void
    {
        $this->fakeAnalyzer();

        $this->actingAs($this->approvedUser(0))->postJson('/api/machine-guides', $this->photos())
            ->assertStatus(402)
            ->assertJsonPath('code', 'no_credits');
    }

    public function test_something_that_is_not_a_machine_is_refunded(): void
    {
        $this->fakeAnalyzer(isEquipment: false);
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/machine-guides', $this->photos())->assertStatus(422);

        $this->assertSame(5, $user->fresh()->scan_credits);
        $this->assertSame(0, MachineGuide::count());
    }

    public function test_an_ai_failure_is_refunded_with_a_friendly_message(): void
    {
        $this->fakeAnalyzer(new ScanFailedException('The machine guide is very busy right now. Please try again in a minute.', 503, 'overloaded'));
        $user = $this->approvedUser(5);

        $this->actingAs($user)->postJson('/api/machine-guides', $this->photos())
            ->assertStatus(503)
            ->assertJsonPath('message', 'The machine guide is very busy right now. Please try again in a minute.');

        $this->assertSame(5, $user->fresh()->scan_credits);
    }

    public function test_a_customer_lists_and_reopens_only_their_own_guides(): void
    {
        $this->fakeAnalyzer();
        $me = $this->approvedUser();
        $other = $this->approvedUser();

        $mine = $this->actingAs($me)->postJson('/api/machine-guides', $this->photos())->json('guide.id');
        $theirs = $this->actingAs($other)->postJson('/api/machine-guides', $this->photos())->json('guide.id');

        $this->actingAs($me)->getJson('/api/machine-guides')
            ->assertOk()
            ->assertJsonCount(1, 'guides')
            ->assertJsonPath('guides.0.id', $mine)
            ->assertJsonPath('guides.0.machine_name', 'Lat pulldown machine');

        $this->actingAs($me)->getJson("/api/machine-guides/{$mine}")->assertOk()->assertJsonPath('guide.suggested_sets_reps', '2-3 sets of 10-12');
        $this->actingAs($me)->getJson("/api/machine-guides/{$theirs}")->assertNotFound();
    }

    public function test_only_approved_customers_can_use_it(): void
    {
        $this->fakeAnalyzer();

        $this->postJson('/api/machine-guides', $this->photos())->assertUnauthorized();
        $this->actingAs(User::factory()->create())->postJson('/api/machine-guides', $this->photos())->assertForbidden();
    }

    public function test_results_are_cleaned_and_bounded(): void
    {
        $clean = MachineResult::normalize([
            'is_gym_equipment' => true,
            'machine_name' => '  Leg   press  ',
            'summary' => str_repeat('x', 500),
            'primary_muscles' => array_fill(0, 10, 'Quads'),
            'secondary_muscles' => 'not a list',
            'how_to_use' => ['Step', '', 42, str_repeat('y', 500)],
            'setup_tips' => [], 'common_mistakes' => [], 'safety' => [],
            'suggested_sets_reps' => 'x',
            'exercises' => array_fill(0, 9, ['name' => 'Leg press', 'how' => 'h', 'search_query' => '']),
            'confidence' => 'weird',
        ]);

        $this->assertSame('Leg press', $clean['machine_name']);
        $this->assertSame(200, mb_strlen($clean['summary']));
        $this->assertCount(4, $clean['primary_muscles']);
        $this->assertSame([], $clean['secondary_muscles']);
        $this->assertCount(2, $clean['how_to_use']);
        $this->assertSame(220, mb_strlen($clean['how_to_use'][1]));
        $this->assertCount(5, $clean['exercises']);
        $this->assertSame('Leg press proper form', $clean['exercises'][0]['search_query']);
        $this->assertSame('low', $clean['confidence']);
    }

    public function test_the_mock_analyzer_returns_a_usable_guide(): void
    {
        $report = (new MockMachineAnalyzer)->analyze([['bytes' => 'abc', 'mediaType' => 'image/jpeg']], []);

        $this->assertTrue($report->result['is_gym_equipment']);
        $this->assertNotEmpty($report->result['how_to_use']);
        $this->assertNotEmpty($report->result['exercises']);
    }
}
