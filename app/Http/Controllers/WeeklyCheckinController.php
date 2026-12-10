<?php

namespace App\Http\Controllers;

use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\ProgressPhoto;
use App\Services\NutritionCalculator;
use App\Services\ProgressPhotoStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Weekly progress check-in popup: prompts once every 7 days for updated weight,
 * optional body measurements, and optional progress photos.
 */
class WeeklyCheckinController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $since = $user->last_checkin_at ?? $user->onboarded_at;

        $latestBody = BodyEntry::query()
            ->where('user_id', $user->id)
            ->orderByDesc('measured_on')
            ->first();

        $assistant = AssistantProfile::where('user_id', $user->id)->first();
        $nutrition = $user->nutritionProfile;

        return response()->json([
            'due' => $user->isWeeklyCheckinDue(),
            'days_since' => $since ? (int) $since->diffInDays(now()) : 0,
            'last_weight_kg' => $latestBody?->weight_kg ?? $assistant?->weight_kg ?? $nutrition?->weight_kg,
            'last_measurements' => $latestBody ? [
                'waist_cm' => $latestBody->waist_cm,
                'chest_cm' => $latestBody->chest_cm,
                'hips_cm' => $latestBody->hips_cm,
                'arm_cm' => $latestBody->arm_cm,
                'thigh_cm' => $latestBody->thigh_cm,
            ] : null,
            'has_nutrition_profile' => $nutrition !== null,
        ]);
    }

    public function store(Request $request, ProgressPhotoStore $photoStore): JsonResponse
    {
        $action = $request->input('action', 'update');

        if ($action === 'no_change') {
            $user = $request->user();
            $user->forceFill(['last_checkin_at' => now()])->save();

            return response()->json(['user' => $user->fresh()->toSpa()]);
        }

        $data = $request->validate([
            'action' => ['sometimes', Rule::in(['update', 'no_change'])],
            'measured_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-7 days', 'before_or_equal:+2 days'],
            'weight_kg' => ['required', 'numeric', 'min:20', 'max:400'],
            'waist_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'chest_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'hips_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'arm_cm' => ['nullable', 'numeric', 'min:5', 'max:150'],
            'thigh_cm' => ['nullable', 'numeric', 'min:10', 'max:200'],
            'recalculate_goals' => ['sometimes', 'boolean'],
            'photos' => ['nullable', 'array', 'max:'.ProgressPhoto::MAX_PER_UPLOAD],
            'photos.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
            'poses' => ['nullable', 'array'],
            'poses.*' => ['nullable', 'string', Rule::in(ProgressPhoto::POSES)],
        ]);

        $user = $request->user();
        $weightKg = round((float) $data['weight_kg'], 1);
        $recalc = (bool) ($data['recalculate_goals'] ?? true);

        $entry = DB::transaction(function () use ($user, $data, $weightKg, $recalc) {
            $existing = BodyEntry::query()
                ->where('user_id', $user->id)
                ->where('measured_on', $data['measured_on'])
                ->first();

            $values = ['weight_kg' => $weightKg];
            foreach (BodyEntry::MEASUREMENTS as $field) {
                if (isset($data[$field]) && $data[$field] !== '') {
                    $values[$field] = round((float) $data[$field], 1);
                } elseif ($existing && $existing->$field !== null) {
                    $values[$field] = $existing->$field;
                }
            }

            $entry = BodyEntry::updateOrCreate(
                ['user_id' => $user->id, 'measured_on' => $data['measured_on']],
                $values,
            );

            $assistant = AssistantProfile::where('user_id', $user->id)->first();
            if ($assistant) {
                $assistant->update(['weight_kg' => $weightKg]);
            }

            $nutrition = $user->nutritionProfile;
            if ($nutrition) {
                if ($recalc && $nutrition->sex && $nutrition->age >= NutritionCalculator::MIN_AGE && $nutrition->height_cm && $nutrition->activity && $nutrition->goal) {
                    $suggested = NutritionCalculator::suggest(
                        $nutrition->sex,
                        $nutrition->age,
                        $nutrition->height_cm,
                        $weightKg,
                        $nutrition->activity,
                        $nutrition->goal,
                    );

                    $nutrition->update([
                        'weight_kg' => $weightKg,
                        'calories' => $suggested['calories'],
                        'protein_g' => $suggested['protein_g'],
                        'carbs_g' => $suggested['carbs_g'],
                        'fat_g' => $suggested['fat_g'],
                    ]);
                } else {
                    $nutrition->update(['weight_kg' => $weightKg]);
                }
            }

            $user->forceFill(['last_checkin_at' => now()])->save();

            return $entry;
        });

        $savedPhotos = [];
        if ($request->hasFile('photos')) {
            $savedPhotos = $photoStore->saveMany(
                $user,
                $data['measured_on'],
                $request->file('photos'),
                $data['poses'] ?? [],
            );
        }

        return response()->json([
            'user' => $user->fresh()->toSpa(),
            'entry' => $entry->toSpa(),
            'photos_saved' => count($savedPhotos),
        ], 201);
    }
}
