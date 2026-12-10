<?php

namespace App\Http\Controllers;

use App\Models\BodyEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Daily weight and body measurements. One entry per day: saving the same day again replaces it. */
class BodyEntryController extends Controller
{
    private const MAX_ENTRIES = 400;

    public function index(Request $request): JsonResponse
    {
        $entries = BodyEntry::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('measured_on')
            ->limit(self::MAX_ENTRIES)
            ->get();

        return response()->json(['entries' => $entries->map->toSpa()->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            // The customer's own calendar date (their phone knows their timezone, we don't).
            'measured_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-2 years', 'before_or_equal:+2 days'],
            'weight_kg' => ['nullable', 'numeric', 'min:20', 'max:400'],
            'waist_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'chest_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'hips_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'arm_cm' => ['nullable', 'numeric', 'min:5', 'max:150'],
            'thigh_cm' => ['nullable', 'numeric', 'min:10', 'max:200'],
        ]);

        $values = [];
        foreach (['weight_kg', ...BodyEntry::MEASUREMENTS] as $field) {
            $values[$field] = isset($data[$field]) ? round((float) $data[$field], 1) : null;
        }

        if (count(array_filter($values, fn ($v) => $v !== null)) === 0) {
            throw ValidationException::withMessages(['weight_kg' => 'Enter your weight or at least one measurement.']);
        }

        $entry = BodyEntry::updateOrCreate(
            ['user_id' => $request->user()->id, 'measured_on' => $data['measured_on']],
            $values,
        );

        return response()->json(['entry' => $entry->toSpa()], $entry->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, BodyEntry $bodyEntry): JsonResponse
    {
        abort_unless($bodyEntry->user_id === $request->user()->id, 404);

        $bodyEntry->delete();

        return response()->json(['ok' => true]);
    }
}
