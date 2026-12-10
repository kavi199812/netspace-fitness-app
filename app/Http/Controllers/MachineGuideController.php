<?php

namespace App\Http\Controllers;

use App\Contracts\MachineAnalyzer;
use App\Models\Exercise;
use App\Models\MachineGuide;
use App\Models\User;
use App\Services\CreditLedger;
use App\Services\Scanning\ScanFailedException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** "What is this machine?": photos in, a plain-English guide out (muscles, steps, exercises, video searches). */
class MachineGuideController extends Controller
{
    /** Newest guides, so a customer can open a machine again without paying for another scan. */
    public function index(Request $request): JsonResponse
    {
        $guides = MachineGuide::query()
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(20)
            ->get(['id', 'result', 'created_at']);

        return response()->json([
            'guides' => $guides->map(fn (MachineGuide $g) => [
                'id' => $g->id,
                'machine_name' => $g->result['machine_name'] ?? 'Machine',
                'primary_muscles' => array_slice($g->result['primary_muscles'] ?? [], 0, 3),
                'created_at' => $g->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function show(Request $request, MachineGuide $machineGuide): JsonResponse
    {
        abort_unless($machineGuide->user_id === $request->user()->id, 404);

        return response()->json(['guide' => $this->present($machineGuide, $request->user())]);
    }

    public function store(Request $request, MachineAnalyzer $analyzer, CreditLedger $ledger): JsonResponse
    {
        $user = $request->user();

        // Validate before spending anything: a bad upload must never cost a credit.
        $request->validate([
            'images' => ['required', 'array', 'min:1', 'max:3'],
            'images.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ]);

        $images = array_map(fn ($file) => [
            'bytes' => $file->get(),
            'mediaType' => $file->getMimeType(), // sniffed from the bytes, not the client's claim
        ], $request->file('images'));

        $cost = (int) config('fitness.scan.cost');
        $free = $user->is_admin;

        if (! $free && ! $ledger->spend($user, $cost, 'machine_guide')) {
            return response()->json(['message' => 'You have no scan credits left.', 'code' => 'no_credits'], 402);
        }

        set_time_limit(120);

        try {
            $report = $analyzer->analyze($images, Exercise::whereNull('user_id')->orderBy('name')->pluck('name')->all());

            if (! $report->result['is_gym_equipment']) {
                throw new ScanFailedException(
                    "We couldn't find a gym machine in these photos. No credit was used. Try a clearer photo of the whole machine.",
                    422,
                    'Photos contained no gym equipment.',
                );
            }
        } catch (Throwable $e) {
            if (! $free) {
                $ledger->grant($user, $cost, 'machine_guide_refund', ['reason' => mb_substr($e->getMessage(), 0, 200)]);
            }

            if ($e instanceof ScanFailedException) {
                Log::warning('Machine guide failed', ['user_id' => $user->id, 'detail' => $e->getMessage()]);

                return response()->json(['message' => $e->userMessage], $e->status);
            }

            report($e);

            return response()->json(['message' => 'Something went wrong while analyzing. No credit was used.'], 500);
        }

        $guide = MachineGuide::create([
            'user_id' => $user->id,
            'model' => $report->model,
            'input_tokens' => $report->inputTokens,
            'output_tokens' => $report->outputTokens,
            'result' => $report->result,
        ]);

        return response()->json(['guide' => $this->present($guide, $user), 'scan_credits' => $user->fresh()->scan_credits], 201);
    }

    /** The saved result, with each suggested exercise linked to the app's own guide when there is one. */
    private function present(MachineGuide $guide, User $user): array
    {
        $result = $guide->result;
        $library = Exercise::query()->visibleTo($user)->get()->keyBy(fn (Exercise $e) => mb_strtolower($e->name));

        $result['exercises'] = array_map(function (array $exercise) use ($library) {
            $match = $library->get(mb_strtolower($exercise['name']));

            return $exercise + ['library' => $match?->toSpa()];
        }, $result['exercises'] ?? []);

        return ['id' => $guide->id, 'created_at' => $guide->created_at->toIso8601String()] + $result;
    }
}
