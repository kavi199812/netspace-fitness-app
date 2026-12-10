<?php

namespace App\Http\Controllers;

use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\NutritionProfile;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Services\NutritionCalculator;
use App\Services\ProgressPhotoStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * First-time setup after a customer registers and gains access.
 * Saves unit preference, AssistantProfile, NutritionProfile (adults), initial BodyEntry,
 * and optional starting progress photos in one smooth request.
 */
class OnboardingController extends Controller
{
    public function store(Request $request, ProgressPhotoStore $photoStore): JsonResponse
    {
        $data = $request->validate([
            'weight_unit' => ['sometimes', Rule::in(User::WEIGHT_UNITS)],
            'height_unit' => ['sometimes', Rule::in(User::HEIGHT_UNITS)],
            'length_unit' => ['sometimes', Rule::in(User::LENGTH_UNITS)],
            'unit_system' => ['sometimes', Rule::in(User::UNIT_SYSTEMS)],
            'sex' => ['required', Rule::in(AssistantProfile::SEXES)],
            'date_of_birth' => [
                'required_without:age',
                'nullable',
                'date_format:Y-m-d',
                'before_or_equal:'.now()->subYears(AssistantProfile::MIN_AGE)->toDateString(),
                'after_or_equal:'.now()->subYears(100)->toDateString(),
            ],
            'age' => ['required_without:date_of_birth', 'nullable', 'integer', 'min:'.AssistantProfile::MIN_AGE, 'max:100'],
            'height_cm' => ['required', 'numeric', 'min:100', 'max:230'],
            'weight_kg' => ['required', 'numeric', 'min:30', 'max:300'],
            'goal' => ['required', Rule::in(array_keys(AssistantProfile::GOALS))],
            'activity' => ['required', Rule::in(array_keys(NutritionCalculator::ACTIVITY))],
            'level' => ['required', Rule::in(AssistantProfile::LEVELS)],
            'health_notes' => ['nullable', 'string', 'max:300'],
            'measured_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-7 days', 'before_or_equal:+2 days'],
            'waist_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'chest_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'hips_cm' => ['nullable', 'numeric', 'min:10', 'max:300'],
            'arm_cm' => ['nullable', 'numeric', 'min:5', 'max:150'],
            'thigh_cm' => ['nullable', 'numeric', 'min:10', 'max:200'],
            'photos' => ['nullable', 'array', 'max:'.ProgressPhoto::MAX_PER_UPLOAD],
            'photos.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
            'poses' => ['nullable', 'array'],
            'poses.*' => ['nullable', 'string', Rule::in(ProgressPhoto::POSES)],
        ]);

        $user = $request->user();
        $dob = ! empty($data['date_of_birth']) ? $data['date_of_birth'] : null;
        $age = $dob ? Carbon::parse($dob)->age : (int) $data['age'];
        $heightCm = round((float) $data['height_cm'], 1);
        $weightKg = round((float) $data['weight_kg'], 1);

        DB::transaction(function () use ($user, $data, $dob, $age, $heightCm, $weightKg) {
            $now = now();

            $isImp = ($data['unit_system'] ?? null) === 'imperial';
            $weightUnit = $data['weight_unit'] ?? ($isImp ? 'lb' : 'kg');
            $heightUnit = $data['height_unit'] ?? ($isImp ? 'ft_in' : 'cm');
            $lengthUnit = $data['length_unit'] ?? ($isImp ? 'in' : 'cm');

            $user->forceFill([
                'unit_system' => ($weightUnit === 'lb' && $heightUnit === 'ft_in' && $lengthUnit === 'in') ? 'imperial' : 'metric',
                'weight_unit' => $weightUnit,
                'height_unit' => $heightUnit,
                'length_unit' => $lengthUnit,
                'date_of_birth' => $dob,
                'onboarded_at' => $user->onboarded_at ?? $now,
                'last_checkin_at' => $now,
            ])->save();

            AssistantProfile::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'sex' => $data['sex'],
                    'age' => $age,
                    'height_cm' => $heightCm,
                    'weight_kg' => $weightKg,
                    'goal' => $data['goal'],
                    'level' => $data['level'],
                    'health_notes' => isset($data['health_notes']) ? (trim($data['health_notes']) ?: null) : null,
                ],
            );

            if ($age >= NutritionCalculator::MIN_AGE) {
                $nutritionGoal = match ($data['goal']) {
                    'lose' => 'lose',
                    'muscle' => 'gain',
                    default => 'maintain',
                };

                $suggested = NutritionCalculator::suggest(
                    $data['sex'],
                    $age,
                    $heightCm,
                    $weightKg,
                    $data['activity'],
                    $nutritionGoal,
                );

                NutritionProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'sex' => $data['sex'],
                        'age' => $age,
                        'height_cm' => $heightCm,
                        'weight_kg' => $weightKg,
                        'activity' => $data['activity'],
                        'goal' => $nutritionGoal,
                        'calories' => $suggested['calories'],
                        'protein_g' => $suggested['protein_g'],
                        'carbs_g' => $suggested['carbs_g'],
                        'fat_g' => $suggested['fat_g'],
                    ],
                );
            }

            $bodyValues = ['weight_kg' => $weightKg];
            foreach (BodyEntry::MEASUREMENTS as $field) {
                if (isset($data[$field]) && $data[$field] !== '') {
                    $bodyValues[$field] = round((float) $data[$field], 1);
                }
            }

            BodyEntry::updateOrCreate(
                ['user_id' => $user->id, 'measured_on' => $data['measured_on']],
                $bodyValues,
            );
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
            'photos_saved' => count($savedPhotos),
        ], 201);
    }
}
