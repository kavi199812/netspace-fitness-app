<?php

namespace App\Http\Controllers;

use App\Contracts\PlateScanner;
use App\Models\FoodLogEntry;
use App\Models\FoodScan;
use App\Services\CreditLedger;
use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class ScanController extends Controller
{
    public function store(Request $request, PlateScanner $scanner, CreditLedger $ledger): JsonResponse
    {
        $user = $request->user();

        if (! $user->is_admin && ! $user->hasAccess()) {
            return response()->json(['message' => 'Your account is not unlocked yet.'], 403);
        }

        // Validate before spending anything: a bad upload must never cost a credit.
        $request->validate([
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ]);

        $file = $request->file('image');
        $bytes = $file->get();
        $mediaType = $file->getMimeType(); // sniffed from the bytes, not the client's claim

        $cost = (int) config('fitness.scan.cost');
        $free = $user->is_admin; // the shop owner can test without burning credits

        if (! $free && ! $ledger->spend($user, $cost, 'scan')) {
            return response()->json(['message' => 'You have no scan credits left.', 'code' => 'no_credits'], 402);
        }

        set_time_limit(90);

        try {
            $report = $scanner->scan($bytes, $mediaType);

            if (! $report->result['is_food']) {
                throw new ScanFailedException(
                    "We couldn't find any food in this photo. No credit was used.",
                    422,
                    'Photo contained no food.',
                );
            }
        } catch (Throwable $e) {
            // Whatever went wrong, the customer doesn't pay for a scan that gave no result.
            if (! $free) {
                $ledger->grant($user, $cost, 'scan_refund', ['reason' => mb_substr($e->getMessage(), 0, 200)]);
            }

            if ($e instanceof ScanFailedException) {
                Log::warning('Plate scan failed', ['user_id' => $user->id, 'detail' => $e->getMessage()]);

                return response()->json(['message' => $e->userMessage], $e->status);
            }

            report($e);

            return response()->json(['message' => 'Something went wrong while scanning. No credit was used.'], 500);
        }

        $scan = FoodScan::create([
            'user_id' => $user->id,
            'model' => $report->model,
            'input_tokens' => $report->inputTokens,
            'output_tokens' => $report->outputTokens,
            'result' => $report->result,
        ]);

        return response()->json([
            'scan' => ['id' => $scan->id, 'result' => $scan->result],
            'scan_credits' => $user->fresh()->scan_credits,
        ], 201);
    }

    /** Customer confirms (and possibly edits) what they actually ate. */
    public function update(Request $request, FoodScan $foodScan): JsonResponse
    {
        abort_unless($foodScan->user_id === $request->user()->id, 404);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.ScanResult::MAX_ITEMS],
            'items.*.name' => ['required', 'string', 'max:80'],
            'items.*.portion_grams' => ['required', 'numeric', 'min:0', 'max:5000'],
            'items.*.calories' => ['required', 'numeric', 'min:0', 'max:5000'],
            'items.*.protein_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            'items.*.carbs_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            'items.*.fat_g' => ['required', 'numeric', 'min:0', 'max:1000'],
            // The customer's own calendar date (their phone knows their timezone, we don't).
            'eaten_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-1 year', 'before_or_equal:+2 days'],
            'meal_type' => ['required', Rule::in(FoodLogEntry::MEAL_TYPES)],
        ]);

        // Rebuild from known keys only, so nothing extra is stored.
        $items = array_map(fn (array $i) => [
            'name' => trim($i['name']),
            'portion_grams' => round((float) $i['portion_grams'], 1),
            'calories' => (int) round((float) $i['calories']),
            'protein_g' => round((float) $i['protein_g'], 1),
            'carbs_g' => round((float) $i['carbs_g'], 1),
            'fat_g' => round((float) $i['fat_g'], 1),
        ], $data['items']);

        DB::transaction(function () use ($foodScan, $items, $data, $request) {
            $foodScan->update(['final_items' => $items, 'saved_at' => now()]);

            // Saving the same scan again replaces what it added before, so nothing is counted twice.
            FoodLogEntry::where('food_scan_id', $foodScan->id)->delete();

            foreach ($items as $item) {
                FoodLogEntry::create($item + [
                    'user_id' => $request->user()->id,
                    'eaten_on' => $data['eaten_on'],
                    'meal_type' => $data['meal_type'],
                    'source' => $foodScan->kind === 'text' ? 'ai' : 'scan',
                    'food_scan_id' => $foodScan->id,
                ]);
            }
        });

        return response()->json([
            'scan' => ['id' => $foodScan->id, 'final_items' => $items, 'totals' => ScanResult::totals($items)],
        ]);
    }
}
