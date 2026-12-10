<?php

namespace App\Services;

use App\Models\AppSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Settings the owner can change from the admin panel. A value saved here wins over the
 * server's .env; if nothing is saved, the .env value is used.
 */
class AppSettings
{
    private const KEY_API_KEY = 'anthropic_api_key';

    private const KEY_MODEL = 'anthropic_model';

    /** Models the admin panel offers, with the label shown in the dropdown. */
    public const MODELS = [
        'claude-haiku-5-5' => 'Haiku 5.5: cheapest, good for most plates',
        'claude-sonnet-5-5' => 'Sonnet 5.5: better portion estimates, costs more',
    ];

    private const KEY_INITIAL_CREDITS = 'initial_credits';

    private const KEY_REQUIRE_ORDER_ID = 'require_order_id';

    /** Must a new customer send an Etsy order ID and wait for approval? Off = free access on sign-up. */
    public function requireOrderId(): bool
    {
        $saved = $this->get(self::KEY_REQUIRE_ORDER_ID);

        return $saved !== null ? $saved === '1' : (bool) config('fitness.require_order_id');
    }

    public function saveRequireOrderId(bool $required): void
    {
        $this->put(self::KEY_REQUIRE_ORDER_ID, $required ? '1' : '0');
    }

    /** Scan credits a customer gets when their order is approved: saved in the panel, else .env. */
    public function initialCredits(): int
    {
        $saved = $this->get(self::KEY_INITIAL_CREDITS);

        return $saved !== null && ctype_digit($saved) ? (int) $saved : (int) config('fitness.initial_credits');
    }

    public function saveInitialCredits(int $credits): void
    {
        $this->put(self::KEY_INITIAL_CREDITS, (string) $credits);
    }

    public function anthropicKey(): ?string
    {
        return $this->storedKey() ?? (config('fitness.anthropic.key') ?: null);
    }

    /** "admin" (saved in the panel), "env" (server .env) or null (no key anywhere). */
    public function anthropicKeySource(): ?string
    {
        if ($this->storedKey() !== null) {
            return 'admin';
        }

        return config('fitness.anthropic.key') ? 'env' : null;
    }

    /** Only ever used to show "…abcd" in the panel. */
    public function anthropicKeyHint(): ?string
    {
        $key = $this->anthropicKey();

        return $key ? '…'.substr($key, -4) : null;
    }

    public function saveAnthropicKey(string $key): void
    {
        $this->put(self::KEY_API_KEY, Crypt::encryptString($key));
    }

    public function removeAnthropicKey(): void
    {
        $this->put(self::KEY_API_KEY, null);
    }

    public function model(): string
    {
        $saved = $this->get(self::KEY_MODEL);

        return $saved && isset(self::MODELS[$saved]) ? $saved : config('fitness.anthropic.model');
    }

    public function saveModel(string $model): void
    {
        $this->put(self::KEY_MODEL, $model);
    }

    private function storedKey(): ?string
    {
        $encrypted = $this->get(self::KEY_API_KEY);

        if ($encrypted === null) {
            return null;
        }

        try {
            return Crypt::decryptString($encrypted);
        } catch (DecryptException) {
            // APP_KEY changed since the key was saved. Treat it as not set so the owner re-enters it.
            Log::warning('Saved Anthropic API key could not be decrypted (APP_KEY changed?). Ignoring it.');

            return null;
        }
    }

    private function get(string $key): ?string
    {
        return AppSetting::query()->whereKey($key)->value('value');
    }

    private function put(string $key, ?string $value): void
    {
        if ($value === null) {
            AppSetting::query()->whereKey($key)->delete();

            return;
        }

        AppSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
