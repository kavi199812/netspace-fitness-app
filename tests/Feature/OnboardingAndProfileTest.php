<?php

namespace Tests\Feature;

use App\Models\AccessRequest;
use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\NutritionProfile;
use App\Models\ProgressPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OnboardingAndProfileTest extends TestCase
{
    use RefreshDatabase;

    private function approvedUser(): User
    {
        $user = User::factory()->create();
        AccessRequest::create([
            'user_id' => $user->id,
            'etsy_order_id' => (string) random_int(1000000000, 9999999999),
            'status' => 'approved',
        ]);

        return $user;
    }

    public function test_new_approved_user_needs_onboarding_and_can_complete_it_with_optional_measurements_and_photos(): void
    {
        Storage::fake('local');
        $user = $this->approvedUser();

        $this->actingAs($user)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.needs_onboarding', true)
            ->assertJsonPath('user.checkin_due', false);

        $today = now()->toDateString();
        $dob = now()->subYears(27)->subDays(10)->toDateString();

        $this->actingAs($user)
            ->post('/api/onboarding', [
                'unit_system' => 'imperial',
                'sex' => 'male',
                'date_of_birth' => $dob,
                'height_cm' => 178,
                'weight_kg' => 76.5,
                'goal' => 'muscle',
                'activity' => 'moderate',
                'level' => 'intermediate',
                'measured_on' => $today,
                'waist_cm' => 84,
                'chest_cm' => 101,
                'health_notes' => 'no injuries',
                'photos' => [
                    UploadedFile::fake()->image('front.jpg', 600, 800),
                    UploadedFile::fake()->image('side.jpg', 600, 800),
                ],
                'poses' => ['front', 'side'],
            ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('user.needs_onboarding', false)
            ->assertJsonPath('user.unit_system', 'imperial')
            ->assertJsonPath('photos_saved', 2);

        $this->assertDatabaseHas('assistant_profiles', ['user_id' => $user->id, 'goal' => 'muscle', 'weight_kg' => 76.5]);
        $this->assertDatabaseHas('nutrition_profiles', ['user_id' => $user->id, 'goal' => 'gain', 'activity' => 'moderate']);
        $this->assertDatabaseHas('body_entries', ['user_id' => $user->id, 'weight_kg' => 76.5, 'waist_cm' => 84, 'chest_cm' => 101]);
        $this->assertSame(2, ProgressPhoto::where('user_id', $user->id)->count());

        $photo = ProgressPhoto::where('user_id', $user->id)->first();
        Storage::disk('local')->assertExists($photo->path);
    }

    public function test_weekly_checkin_becomes_due_after_seven_days_and_updates_profiles(): void
    {
        Storage::fake('local');
        $user = $this->approvedUser();
        $user->forceFill([
            'onboarded_at' => now()->subDays(10),
            'last_checkin_at' => now()->subDays(8),
        ])->save();

        AssistantProfile::create([
            'user_id' => $user->id,
            'sex' => 'female',
            'age' => 25,
            'height_cm' => 165,
            'weight_kg' => 64,
            'goal' => 'lose',
            'level' => 'beginner',
        ]);
        NutritionProfile::create([
            'user_id' => $user->id,
            'sex' => 'female',
            'age' => 25,
            'height_cm' => 165,
            'weight_kg' => 64,
            'activity' => 'moderate',
            'goal' => 'lose',
            'calories' => 1650,
            'protein_g' => 115,
            'carbs_g' => 190,
            'fat_g' => 46,
        ]);

        $this->actingAs($user)
            ->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('user.checkin_due', true);

        $this->actingAs($user)
            ->postJson('/api/checkin', [
                'action' => 'update',
                'measured_on' => now()->toDateString(),
                'weight_kg' => 62.5,
                'waist_cm' => 74,
                'recalculate_goals' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('user.checkin_due', false);

        $this->assertSame(62.5, (float) AssistantProfile::where('user_id', $user->id)->value('weight_kg'));
        $this->assertSame(62.5, (float) NutritionProfile::where('user_id', $user->id)->value('weight_kg'));
        $this->assertDatabaseHas('body_entries', ['user_id' => $user->id, 'weight_kg' => 62.5, 'waist_cm' => 74]);
    }

    public function test_weekly_checkin_no_change_resets_seven_day_timer(): void
    {
        $user = $this->approvedUser();
        $user->forceFill([
            'onboarded_at' => now()->subDays(14),
            'last_checkin_at' => now()->subDays(7),
        ])->save();

        $this->actingAs($user)
            ->postJson('/api/checkin', ['action' => 'no_change'])
            ->assertOk()
            ->assertJsonPath('user.checkin_due', false);

        $this->assertSame(0, BodyEntry::where('user_id', $user->id)->count());
    }

    public function test_profile_units_and_details_can_be_updated_anytime(): void
    {
        $user = $this->approvedUser();
        $user->forceFill(['onboarded_at' => now(), 'last_checkin_at' => now()])->save();

        $this->actingAs($user)
            ->patchJson('/api/profile/units', [
                'weight_unit' => 'kg',
                'height_unit' => 'ft_in',
                'length_unit' => 'in',
            ])
            ->assertOk()
            ->assertJsonPath('user.units.weight', 'kg')
            ->assertJsonPath('user.units.height', 'ft_in')
            ->assertJsonPath('user.units.length', 'in');

        $this->actingAs($user)
            ->putJson('/api/profile', [
                'name' => 'Alex Carter',
                'weight_unit' => 'kg',
                'height_unit' => 'ft_in',
                'length_unit' => 'in',
                'sex' => 'male',
                'age' => 30,
                'height_cm' => 180,
                'weight_kg' => 82,
                'goal' => 'fit',
                'activity' => 'light',
                'level' => 'advanced',
                'health_notes' => 'shoulder stiffness',
                'recalculate_goals' => true,
            ])
            ->assertOk()
            ->assertJsonPath('user.name', 'Alex Carter');

        $this->assertDatabaseHas('assistant_profiles', ['user_id' => $user->id, 'level' => 'advanced', 'health_notes' => 'shoulder stiffness']);
        $this->assertDatabaseHas('nutrition_profiles', ['user_id' => $user->id, 'goal' => 'maintain', 'activity' => 'light']);
    }

    public function test_progress_photos_are_strictly_private_to_owner_and_cleaned_up_on_delete(): void
    {
        Storage::fake('local');
        $owner = $this->approvedUser();
        $other = $this->approvedUser();

        $res = $this->actingAs($owner)
            ->post('/api/progress-photos', [
                'taken_on' => now()->toDateString(),
                'photos' => [UploadedFile::fake()->image('me.jpg', 500, 700)],
                'poses' => ['front'],
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $photoId = $res->json('photos.0.id');
        $photo = ProgressPhoto::findOrFail($photoId);
        Storage::disk('local')->assertExists($photo->path);

        // Owner can view; another customer gets 404.
        $this->actingAs($owner)->get("/api/progress-photos/{$photoId}/image")->assertOk();
        $this->actingAs($other)->get("/api/progress-photos/{$photoId}/image")->assertNotFound();
        $this->actingAs($other)->deleteJson("/api/progress-photos/{$photoId}")->assertNotFound();

        // Owner deletes -> DB row and disk file are both removed.
        $this->actingAs($owner)->deleteJson("/api/progress-photos/{$photoId}")->assertOk();
        $this->assertDatabaseMissing('progress_photos', ['id' => $photoId]);
        Storage::disk('local')->assertMissing($photo->path);
    }

    public function test_user_can_upload_view_and_remove_profile_avatar(): void
    {
        Storage::fake('local');
        $user = $this->approvedUser();

        $this->actingAs($user)
            ->post('/api/profile/avatar', [
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 400, 400),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        Storage::disk('local')->assertExists($user->avatar_path);

        $this->actingAs($user)->get('/api/profile/avatar')->assertOk();

        $oldPath = $user->avatar_path;
        $this->actingAs($user)->deleteJson('/api/profile/avatar')->assertOk()->assertJsonPath('user.avatar_url', null);
        Storage::disk('local')->assertMissing($oldPath);
    }

    public function test_user_can_register_with_pin_login_with_pin_and_update_pin_and_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Sam Taylor',
            'email' => 'sam@example.com',
            'password' => 'SecretPass123',
            'pin' => '4829',
        ])
            ->assertCreated()
            ->assertJsonPath('user.has_pin', true);

        $this->postJson('/api/logout')->assertOk();

        // Wrong PIN fails
        $this->postJson('/api/login/pin', [
            'email' => 'sam@example.com',
            'pin' => '0000',
        ])->assertJsonValidationErrors('pin');

        // Right PIN logs in
        $this->postJson('/api/login/pin', [
            'email' => 'sam@example.com',
            'pin' => '4829',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'sam@example.com');

        // Ensure approved access for profile endpoints
        $user = User::where('email', 'sam@example.com')->firstOrFail();
        AccessRequest::updateOrCreate(['user_id' => $user->id], ['status' => 'approved']);

        // Change PIN requires correct current password
        $this->actingAs($user)
            ->putJson('/api/profile/pin', [
                'current_password' => 'wrong-pass',
                'pin' => '1357',
            ])
            ->assertJsonValidationErrors('current_password');

        $this->actingAs($user)
            ->putJson('/api/profile/pin', [
                'current_password' => 'SecretPass123',
                'pin' => '1357',
            ])
            ->assertOk()
            ->assertJsonPath('user.has_pin', true);

        // Change password
        $this->actingAs($user)
            ->putJson('/api/profile/password', [
                'current_password' => 'SecretPass123',
                'password' => 'NewSecretPass456',
                'password_confirmation' => 'NewSecretPass456',
            ])
            ->assertOk();

        // Logout and verify new PIN works without sending email
        $this->postJson('/api/logout')->assertOk();
        $this->postJson('/api/login/pin', [
            'pin' => '1357',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'sam@example.com');
    }
}
