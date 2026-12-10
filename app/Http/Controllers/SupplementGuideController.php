<?php

namespace App\Http\Controllers;

use App\Contracts\FitnessAssistant;
use App\Contracts\SupplementAdvisor;
use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\SupplementGuide;
use App\Services\Scanning\ScanFailedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Personalized AI Supplement Guide. Free of credits; bounded by a daily limit per user.
 */
class SupplementGuideController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $guides = SupplementGuide::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'inputs', 'result', 'created_at']);

        return response()->json([
            'guides' => $guides->map(fn (SupplementGuide $g) => [
                'id' => $g->id,
                'title' => $g->result['title'] ?? 'Supplement guide',
                'goal' => $g->inputs['goal'] ?? null,
                'supplement_count' => count($g->result['supplements'] ?? []),
                'created_at' => $g->created_at->toIso8601String(),
            ])->values(),
            'remaining_today' => $this->remainingToday($request),
            'prefill' => $this->prefillDetails($request, $guides->first()),
        ]);
    }

    public function show(Request $request, SupplementGuide $supplementGuide): JsonResponse
    {
        abort_unless($supplementGuide->user_id === $request->user()->id, 404);

        return response()->json(['guide' => $this->present($supplementGuide)]);
    }

    public function store(Request $request, SupplementAdvisor $advisor): JsonResponse
    {
        // Pull saved onboarding/profile details automatically so customers never have to re-type them.
        $saved = $this->savedProfileDefaults($request);
        $merged = array_merge($saved, array_filter($request->all(), fn ($v) => $v !== null && $v !== ''));
        $request->replace($merged);

        $data = $request->validate([
            'sex' => ['required', Rule::in(SupplementGuide::SEXES)],
            'age' => ['required', 'integer', 'min:'.SupplementGuide::MIN_AGE, 'max:100'],
            'height_cm' => ['required', 'numeric', 'min:100', 'max:230'],
            'weight_kg' => ['required', 'numeric', 'min:30', 'max:300'],
            'goals' => ['sometimes', 'array', 'min:1', 'max:5'],
            'goals.*' => ['string', Rule::in(array_keys(SupplementGuide::GOALS))],
            'goal' => ['required_without:goals', Rule::in(array_keys(SupplementGuide::GOALS))],
            'level' => ['required', Rule::in(SupplementGuide::LEVELS)],
            'training_days' => ['required', 'integer', 'min:0', 'max:7'],
            'diet' => ['required', Rule::in(array_keys(SupplementGuide::DIETS))],
            'budget' => ['required', Rule::in(array_keys(SupplementGuide::BUDGETS))],
            'caffeine' => ['required', Rule::in(array_keys(SupplementGuide::CAFFEINE))],
            'allergies' => ['nullable', 'string', 'max:250'],
            'health_notes' => ['nullable', 'string', 'max:300'],
            'consent' => ['accepted'],
        ], [
            'age.min' => 'The supplement guide is for people aged '.SupplementGuide::MIN_AGE.' and over.',
            'consent.accepted' => 'Please tick the box so the AI can use these details.',
        ]);

        if ($this->remainingToday($request) <= 0) {
            return response()->json([
                'message' => 'You have reached today\'s supplement guide limit. Please try again tomorrow.',
                'code' => 'daily_limit',
            ], 429);
        }

        $goals = ! empty($data['goals'])
            ? array_values(array_unique($data['goals']))
            : [$data['goal']];

        $inputs = [
            'sex' => $data['sex'],
            'age' => (int) $data['age'],
            'height_cm' => round((float) $data['height_cm'], 1),
            'weight_kg' => round((float) $data['weight_kg'], 1),
            'goal' => $goals[0],
            'goals' => $goals,
            'level' => $data['level'],
            'training_days' => (int) $data['training_days'],
            'diet' => $data['diet'],
            'budget' => $data['budget'],
            'caffeine' => $data['caffeine'],
            'allergies' => isset($data['allergies']) ? (trim($data['allergies']) ?: null) : null,
            'health_notes' => isset($data['health_notes']) ? (trim($data['health_notes']) ?: null) : null,
        ];

        set_time_limit(90);

        try {
            $report = $advisor->recommend($inputs);
        } catch (Throwable $e) {
            if ($e instanceof ScanFailedException) {
                Log::warning('Supplement guide failed', ['user_id' => $request->user()->id, 'detail' => $e->getMessage()]);

                return response()->json(['message' => $e->userMessage], $e->status);
            }

            report($e);

            return response()->json(['message' => 'Something went wrong while building your guide. Please try again.'], 500);
        }

        $guide = SupplementGuide::create([
            'user_id' => $request->user()->id,
            'model' => $report->model,
            'input_tokens' => $report->inputTokens,
            'output_tokens' => $report->outputTokens,
            'inputs' => $inputs,
            'result' => $report->result,
        ]);

        return response()->json([
            'guide' => $this->present($guide),
            'remaining_today' => $this->remainingToday($request),
        ], 201);
    }

    public function destroy(Request $request, SupplementGuide $supplementGuide): JsonResponse
    {
        abort_unless($supplementGuide->user_id === $request->user()->id, 404);

        $supplementGuide->delete();

        return response()->json(['ok' => true]);
    }

    /** Follow-up question about a specific generated supplement guide. */
    public function ask(Request $request, SupplementGuide $supplementGuide, FitnessAssistant $assistant): JsonResponse
    {
        abort_unless($supplementGuide->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'question' => ['required', 'string', 'min:2', 'max:500'],
            'history' => ['nullable', 'array', 'max:8'],
            'history.*.role' => ['required_with:history', Rule::in(['user', 'assistant'])],
            'history.*.content' => ['required_with:history', 'string', 'max:1500'],
        ]);

        $messages = [];
        foreach ($data['history'] ?? [] as $item) {
            $messages[] = ['role' => $item['role'], 'content' => trim($item['content'])];
        }
        $messages[] = ['role' => 'user', 'content' => trim($data['question'])];

        $inputs = $supplementGuide->inputs ?? [];
        $result = $supplementGuide->result ?? [];
        $stackNames = array_map(
            fn ($s) => ($s['name'] ?? '').' ('.($s['dosage'] ?? '').', '.($s['timing'] ?? '').')',
            $result['supplements'] ?? [],
        );

        $context = implode("\n", array_filter([
            'Context: The user is asking a follow-up question about their generated Supplement Guide inside the app.',
            'Stack title: '.($result['title'] ?? 'Supplement Guide'),
            'Recommended supplements: '.implode('; ', $stackNames),
            isset($inputs['sex'], $inputs['age']) ? "User: {$inputs['sex']}, age {$inputs['age']}, {$inputs['weight_kg']} kg, {$inputs['height_cm']} cm" : null,
            ! empty($inputs['diet']) ? 'Diet: '.$inputs['diet'] : null,
            ! empty($inputs['budget']) ? 'Budget: '.$inputs['budget'] : null,
            ! empty($inputs['caffeine']) ? 'Caffeine tolerance: '.$inputs['caffeine'] : null,
            ! empty($inputs['allergies']) ? 'Allergies: '.json_encode($inputs['allergies'], JSON_UNESCAPED_UNICODE) : null,
            ! empty($inputs['health_notes']) ? 'Health notes: '.json_encode($inputs['health_notes'], JSON_UNESCAPED_UNICODE) : null,
        ]));

        set_time_limit(60);

        try {
            $reply = $assistant->reply($messages, $context);
        } catch (Throwable $e) {
            if ($e instanceof ScanFailedException) {
                Log::warning('Supplement guide Q&A failed', ['user_id' => $request->user()->id, 'detail' => $e->getMessage()]);

                return response()->json(['message' => $e->userMessage], $e->status);
            }

            report($e);

            return response()->json(['message' => 'Could not answer right now. Please try again.'], 500);
        }

        return response()->json(['answer' => $reply->text]);
    }

    /** @return array<string, mixed> */
    private function present(SupplementGuide $guide): array
    {
        return [
            'id' => $guide->id,
            'created_at' => $guide->created_at->toIso8601String(),
            'inputs' => $guide->inputs,
        ] + $guide->result;
    }

    /**
     * Core profile details already collected during onboarding / My Profile.
     *
     * @return array<string, mixed>
     */
    private function savedProfileDefaults(Request $request): array
    {
        $user = $request->user();
        $assistant = AssistantProfile::where('user_id', $user->id)->first();
        $nutrition = $user->nutritionProfile;
        $latestWeighIn = BodyEntry::query()
            ->where('user_id', $user->id)
            ->whereNotNull('weight_kg')
            ->orderByDesc('measured_on')
            ->first();

        return array_filter([
            'sex' => $assistant?->sex ?? $nutrition?->sex,
            'age' => $user->ageFromBirthday() ?? $assistant?->age ?? $nutrition?->age,
            'height_cm' => $assistant?->height_cm ?? $nutrition?->height_cm,
            'weight_kg' => $latestWeighIn?->weight_kg ?? $assistant?->weight_kg ?? $nutrition?->weight_kg,
            'goal' => $assistant?->goal,
            'level' => $assistant?->level,
            'health_notes' => $assistant?->health_notes,
        ], fn ($v) => $v !== null);
    }

    /**
     * Pre-fill the form from what the app already knows: saved profile + previous supplement preferences.
     *
     * @return array<string, mixed>
     */
    private function prefillDetails(Request $request, ?SupplementGuide $latestGuide): array
    {
        $saved = $this->savedProfileDefaults($request);
        $prev = $latestGuide?->inputs ?? [];

        return array_filter([
            'sex' => $saved['sex'] ?? $prev['sex'] ?? null,
            'age' => $saved['age'] ?? $prev['age'] ?? null,
            'height_cm' => $saved['height_cm'] ?? $prev['height_cm'] ?? null,
            'weight_kg' => $saved['weight_kg'] ?? $prev['weight_kg'] ?? null,
            'goal' => $saved['goal'] ?? $prev['goal'] ?? null,
            'goals' => $prev['goals'] ?? (($saved['goal'] ?? $prev['goal'] ?? null) ? [$saved['goal'] ?? $prev['goal']] : null),
            'level' => $saved['level'] ?? $prev['level'] ?? null,
            'training_days' => $prev['training_days'] ?? 3,
            'diet' => $prev['diet'] ?? 'omnivore',
            'budget' => $prev['budget'] ?? 'moderate',
            'caffeine' => $prev['caffeine'] ?? 'normal',
            'allergies' => $prev['allergies'] ?? null,
            'health_notes' => $saved['health_notes'] ?? $prev['health_notes'] ?? null,
        ], fn ($v) => $v !== null);
    }

    private function remainingToday(Request $request): int
    {
        $limit = (int) config('fitness.supplements.daily_limit');

        $created = SupplementGuide::query()
            ->where('user_id', $request->user()->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        return max(0, $limit - $created);
    }
}
