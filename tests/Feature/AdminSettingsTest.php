<?php

namespace Tests\Feature;

use App\Contracts\KeyChecker;
use App\Contracts\PlateScanner;
use App\Models\AppSetting;
use App\Models\User;
use App\Services\AppSettings;
use App\Services\KeyCheckFailed;
use App\Services\Scanning\ClaudePlateScanner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use ReflectionProperty;
use Tests\TestCase;

class AdminSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'sk-ant-api03-TESTKEYabcdefghijklmnopqrstuvwxyz1234';

    protected function setUp(): void
    {
        parent::setUp();

        config(['fitness.anthropic.key' => null, 'fitness.anthropic.model' => 'claude-haiku-5-5', 'fitness.scan.driver' => 'claude']);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->is_admin = true;
        $admin->save();

        return $admin;
    }

    public function test_only_admins_can_use_settings(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->getJson('/api/admin/settings')->assertForbidden();
        $this->actingAs($customer)->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY])->assertForbidden();
        $this->actingAs($customer)->postJson('/api/admin/settings/test-key')->assertForbidden();

        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_settings_require_login(): void
    {
        $this->getJson('/api/admin/settings')->assertUnauthorized();
        $this->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY])->assertUnauthorized();
        $this->postJson('/api/admin/settings/test-key')->assertUnauthorized();
    }

    public function test_whitespace_around_a_pasted_key_is_trimmed(): void
    {
        $this->actingAs($this->admin())->putJson('/api/admin/settings', ['anthropic_api_key' => "  ".self::KEY."\n"])->assertOk();

        $this->assertSame(self::KEY, app(AppSettings::class)->anthropicKey());
    }

    public function test_fresh_install_has_no_key(): void
    {
        $this->actingAs($this->admin())->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('anthropic.key_set', false)
            ->assertJsonPath('anthropic.key_source', null)
            ->assertJsonPath('anthropic.model', 'claude-haiku-5-5')
            ->assertJsonPath('scanner_driver', 'claude');
    }

    public function test_saved_key_is_encrypted_and_never_returned(): void
    {
        $response = $this->actingAs($this->admin())->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY])
            ->assertOk()
            ->assertJsonPath('anthropic.key_set', true)
            ->assertJsonPath('anthropic.key_source', 'admin')
            ->assertJsonPath('anthropic.key_hint', '…1234');

        $this->assertStringNotContainsString(self::KEY, $response->getContent());
        $this->assertStringNotContainsString(self::KEY, $this->getJson('/api/admin/settings')->getContent());

        $raw = AppSetting::find('anthropic_api_key')->value;
        $this->assertStringNotContainsString('TESTKEY', $raw);
        $this->assertSame(self::KEY, Crypt::decryptString($raw));
    }

    public function test_saved_key_wins_over_env_and_removing_it_falls_back(): void
    {
        config(['fitness.anthropic.key' => 'sk-ant-env-key-from-dotenv-9999']);
        $admin = $this->admin();
        $settings = app(AppSettings::class);

        $this->actingAs($admin)->getJson('/api/admin/settings')
            ->assertJsonPath('anthropic.key_source', 'env')->assertJsonPath('anthropic.key_hint', '…9999');

        $this->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY])->assertOk();
        $this->assertSame(self::KEY, $settings->anthropicKey());

        $this->putJson('/api/admin/settings', ['remove_key' => true])
            ->assertOk()->assertJsonPath('anthropic.key_source', 'env');
        $this->assertSame('sk-ant-env-key-from-dotenv-9999', $settings->anthropicKey());
        $this->assertDatabaseMissing('app_settings', ['key' => 'anthropic_api_key']);
    }

    public function test_malformed_keys_are_rejected(): void
    {
        $admin = $this->admin();

        foreach (['hello', 'sk-ant-', 'sk-ant-api03-has space inside', "sk-ant-api03-new\nline123456", 'sk-ant-api03-"quoted"-key-123456', 'sk-proj-openai-style-key-1234567890', str_repeat('x', 400)] as $bad) {
            $this->actingAs($admin)->putJson('/api/admin/settings', ['anthropic_api_key' => $bad])
                ->assertUnprocessable()->assertJsonValidationErrors('anthropic_api_key');
        }

        $this->assertDatabaseCount('app_settings', 0);
    }

    public function test_model_can_be_changed_only_to_a_known_model(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->putJson('/api/admin/settings', ['model' => 'claude-sonnet-5-5'])
            ->assertOk()->assertJsonPath('anthropic.model', 'claude-sonnet-5-5');

        $this->putJson('/api/admin/settings', ['model' => 'some-random-model'])->assertUnprocessable();
        $this->assertSame('claude-sonnet-5-5', app(AppSettings::class)->model());
    }

    public function test_the_scanner_is_built_with_the_saved_key_and_model(): void
    {
        $this->actingAs($this->admin())->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY, 'model' => 'claude-sonnet-5-5'])->assertOk();

        $scanner = $this->app->make(PlateScanner::class);

        $this->assertInstanceOf(ClaudePlateScanner::class, $scanner);
        $this->assertSame(self::KEY, (new ReflectionProperty($scanner, 'apiKey'))->getValue($scanner));
        $this->assertSame('claude-sonnet-5-5', (new ReflectionProperty($scanner, 'model'))->getValue($scanner));
    }

    public function test_an_undecryptable_saved_key_is_treated_as_not_set(): void
    {
        AppSetting::create(['key' => 'anthropic_api_key', 'value' => 'garbage-not-encrypted']);

        $this->actingAs($this->admin())->getJson('/api/admin/settings')
            ->assertOk()->assertJsonPath('anthropic.key_set', false);
    }

    public function test_test_key_reports_success_and_failure(): void
    {
        $seen = [];
        $this->app->instance(KeyChecker::class, new class($seen) implements KeyChecker
        {
            public static ?string $fail = null;

            public static array $calls = [];

            public function __construct(array &$unused) {}

            public function check(string $key, string $model): void
            {
                self::$calls[] = [$key, $model];

                if (self::$fail) {
                    throw new KeyCheckFailed(self::$fail);
                }
            }
        });
        $checker = get_class($this->app->make(KeyChecker::class));
        $admin = $this->admin();

        // no key yet
        $this->actingAs($admin)->postJson('/api/admin/settings/test-key')->assertUnprocessable();
        $this->assertSame([], $checker::$calls);

        $this->putJson('/api/admin/settings', ['anthropic_api_key' => self::KEY])->assertOk();

        $this->postJson('/api/admin/settings/test-key')->assertOk()->assertJsonPath('message', 'The key works.');
        $this->assertSame([[self::KEY, 'claude-haiku-5-5']], $checker::$calls);

        $checker::$fail = 'Anthropic rejected this key.';
        $this->postJson('/api/admin/settings/test-key')
            ->assertUnprocessable()->assertJsonPath('message', 'Anthropic rejected this key.');

        $checker::$fail = null;
        $checker::$calls = [];
    }
}
