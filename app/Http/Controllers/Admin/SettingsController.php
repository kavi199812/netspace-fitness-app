<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\KeyChecker;
use App\Http\Controllers\Controller;
use App\Services\AppSettings;
use App\Services\KeyCheckFailed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function show(AppSettings $settings): JsonResponse
    {
        return response()->json($this->payload($settings));
    }

    public function update(Request $request, AppSettings $settings): JsonResponse
    {
        $data = $request->validate([
            // Anthropic keys look like sk-ant-api03-XXXX; reject anything else (pasted text, spaces, quotes).
            'anthropic_api_key' => ['sometimes', 'string', 'max:300', 'regex:/^sk-ant-[A-Za-z0-9_\-]{10,}$/D'],
            'remove_key' => ['sometimes', 'boolean'],
            'model' => ['sometimes', Rule::in(array_keys(AppSettings::MODELS))],
            'initial_credits' => ['sometimes', 'integer', 'min:0', 'max:1000'],
            'require_order_id' => ['sometimes', 'boolean'],
        ], [
            'anthropic_api_key.regex' => 'That does not look like an Anthropic API key (it should start with sk-ant-).',
        ]);

        if (isset($data['anthropic_api_key'])) {
            $settings->saveAnthropicKey($data['anthropic_api_key']);
        } elseif ($request->boolean('remove_key')) {
            $settings->removeAnthropicKey();
        }

        if (isset($data['model'])) {
            $settings->saveModel($data['model']);
        }
        if (isset($data['initial_credits'])) {
            $settings->saveInitialCredits((int) $data['initial_credits']);
        }
        if (array_key_exists('require_order_id', $data)) {
            $settings->saveRequireOrderId($request->boolean('require_order_id'));
        }

        return response()->json($this->payload($settings));
    }

    public function testKey(AppSettings $settings, KeyChecker $checker): JsonResponse
    {
        $key = $settings->anthropicKey();

        if (! $key) {
            return response()->json(['message' => 'No API key is set yet.'], 422);
        }

        try {
            $checker->check($key, $settings->model());
        } catch (KeyCheckFailed $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'The key works.']);
    }

    /** Never includes the key itself, only whether one exists, where it came from, and its last 4 characters. */
    private function payload(AppSettings $settings): array
    {
        return [
            'anthropic' => [
                'key_set' => $settings->anthropicKey() !== null,
                'key_source' => $settings->anthropicKeySource(),
                'key_hint' => $settings->anthropicKeyHint(),
                'model' => $settings->model(),
                'models' => AppSettings::MODELS,
            ],
            'initial_credits' => $settings->initialCredits(),
            'require_order_id' => $settings->requireOrderId(),
            'scanner_driver' => config('fitness.scan.driver'),
        ];
    }
}
