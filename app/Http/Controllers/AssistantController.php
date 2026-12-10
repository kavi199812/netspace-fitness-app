<?php

namespace App\Http\Controllers;

use App\Contracts\FitnessAssistant;
use App\Models\AssistantMessage;
use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Services\Scanning\ScanFailedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * The fitness assistant chat. Free of credits; a daily message limit keeps the AI cost bounded,
 * and the route throttle stops rapid-fire sending.
 */
class AssistantController extends Controller
{
    /** How many earlier messages the AI sees (it is a chat, not a memory of everything ever said). */
    private const CONTEXT_MESSAGES = 14;

    private const SHOWN_MESSAGES = 60;

    public function index(Request $request): JsonResponse
    {
        $messages = AssistantMessage::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(self::SHOWN_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        $profile = AssistantProfile::where('user_id', $request->user()->id)->first();

        return response()->json([
            'messages' => $messages->map->toSpa(),
            'remaining_today' => $this->remainingToday($request),
            'profile' => $profile?->toSpa(),
            // Before the first save, fill the form with what the app already knows about them.
            'prefill' => $profile ? null : $this->knownDetails($request),
        ]);
    }

    /** The questions asked before the first chat (and editable later). */
    public function saveProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'sex' => ['required', Rule::in(AssistantProfile::SEXES)],
            'age' => ['required', 'integer', 'min:'.AssistantProfile::MIN_AGE, 'max:100'],
            'height_cm' => ['required', 'numeric', 'min:100', 'max:230'],
            'weight_kg' => ['required', 'numeric', 'min:30', 'max:300'],
            'goal' => ['required', Rule::in(array_keys(AssistantProfile::GOALS))],
            'level' => ['required', Rule::in(AssistantProfile::LEVELS)],
            'health_notes' => ['nullable', 'string', 'max:300'],
            // These are personal and health details that get sent to the AI: ask first.
            'consent' => ['accepted'],
        ], [
            'age.min' => 'The assistant is for people aged '.AssistantProfile::MIN_AGE.' and over.',
            'consent.accepted' => 'Please tick the box so the assistant can use these details.',
        ]);

        $profile = AssistantProfile::updateOrCreate(
            ['user_id' => $request->user()->id],
            [
                'sex' => $data['sex'],
                'age' => (int) $data['age'],
                'height_cm' => round((float) $data['height_cm'], 1),
                'weight_kg' => round((float) $data['weight_kg'], 1),
                'goal' => $data['goal'],
                'level' => $data['level'],
                'health_notes' => isset($data['health_notes']) ? (trim($data['health_notes']) ?: null) : null,
            ],
        );
        $profile->touch(); // "details confirmed today", even if nothing changed

        return response()->json(['profile' => $profile->toSpa()]);
    }

    public function store(Request $request, FitnessAssistant $assistant): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $text = trim($data['message']);

        if ($text === '') {
            return response()->json(['message' => 'Type a question first.', 'errors' => ['message' => ['Type a question first.']]], 422);
        }

        $profile = AssistantProfile::where('user_id', $request->user()->id)->first();

        if (! $profile) {
            return response()->json(['message' => 'Please tell the assistant about yourself first.', 'code' => 'profile_required'], 409);
        }

        if ($this->remainingToday($request) <= 0) {
            return response()->json([
                'message' => "You've reached today's chat limit. Come back tomorrow, or use the Food log and Machine guide in the meantime.",
                'code' => 'daily_limit',
            ], 429);
        }

        $user = $request->user();

        // Recent turns for context, oldest first. The conversation must start with the user.
        $history = AssistantMessage::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(self::CONTEXT_MESSAGES)
            ->get()
            ->reverse()
            ->values();

        while ($history->isNotEmpty() && $history->first()->role !== AssistantMessage::USER) {
            $history->shift();
        }

        $messages = $history->map(fn (AssistantMessage $m) => ['role' => $m->role, 'content' => $m->content])->all();
        $messages[] = ['role' => 'user', 'content' => $text];

        set_time_limit(90);

        $about = $profile->describe($this->latestWeighIn($request));

        try {
            $reply = $assistant->reply($messages, $about);
        } catch (ScanFailedException $e) {
            Log::warning('Assistant failed', ['user_id' => $user->id, 'detail' => $e->getMessage()]);

            return response()->json(['message' => $e->userMessage], $e->status);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Something went wrong. Please try again.'], 500);
        }

        // Both sides are saved only after a good answer, so the history never has a question without a reply.
        $asked = AssistantMessage::create(['user_id' => $user->id, 'role' => AssistantMessage::USER, 'content' => $text]);
        $answered = AssistantMessage::create([
            'user_id' => $user->id,
            'role' => AssistantMessage::ASSISTANT,
            'content' => $reply->text,
            'model' => $reply->model,
            'input_tokens' => $reply->inputTokens,
            'output_tokens' => $reply->outputTokens,
        ]);

        return response()->json([
            'messages' => [$asked->toSpa(), $answered->toSpa()],
            'remaining_today' => $this->remainingToday($request),
        ], 201);
    }

    /** Start a fresh conversation. */
    public function destroy(Request $request): JsonResponse
    {
        AssistantMessage::where('user_id', $request->user()->id)->delete();

        return response()->json(['ok' => true]);
    }

    private function latestWeighIn(Request $request): ?BodyEntry
    {
        return BodyEntry::query()
            ->where('user_id', $request->user()->id)
            ->whereNotNull('weight_kg')
            ->orderByDesc('measured_on')
            ->first();
    }

    /** @return array<string, mixed> what the calculator and Body pages already know */
    private function knownDetails(Request $request): array
    {
        $nutrition = $request->user()->nutritionProfile;

        return array_filter([
            'sex' => $nutrition?->sex,
            'age' => $nutrition?->age,
            'height_cm' => $nutrition?->height_cm,
            'weight_kg' => $this->latestWeighIn($request)?->weight_kg ?? $nutrition?->weight_kg,
        ], fn ($v) => $v !== null);
    }

    private function remainingToday(Request $request): int
    {
        $limit = (int) config('fitness.assistant.daily_limit');

        $sent = AssistantMessage::query()
            ->where('user_id', $request->user()->id)
            ->where('role', AssistantMessage::USER)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        return max(0, $limit - $sent);
    }
}
