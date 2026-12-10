<?php

namespace App\Http\Controllers;

use App\Models\AssistantProfile;
use App\Models\BodyEntry;
use App\Models\NutritionProfile;
use App\Models\User;
use App\Services\NutritionCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Customer's central profile page: personal details, unit system (metric/imperial),
 * latest body measurements, and weekly check-in status.
 */
class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $assistant = AssistantProfile::where('user_id', $user->id)->first();
        $nutrition = $user->nutritionProfile;

        $latestBody = BodyEntry::query()
            ->where('user_id', $user->id)
            ->orderByDesc('measured_on')
            ->first();

        $since = $user->last_checkin_at ?? $user->onboarded_at;
        $daysUntilCheckin = $since
            ? max(0, (int) ceil(now()->diffInHours($since->copy()->addDays(7), false) / 24))
            : 0;

        return response()->json([
            'profile' => [
                'name' => $user->name,
                'email' => $user->email,
                'unit_system' => $user->unit_system ?? 'metric',
                'units' => [
                    'weight' => $user->weight_unit ?? 'kg',
                    'height' => $user->height_unit ?? 'cm',
                    'length' => $user->length_unit ?? 'cm',
                ],
                'sex' => $assistant?->sex ?? $nutrition?->sex,
                'date_of_birth' => $user->date_of_birth?->toDateString(),
                'age' => $user->ageFromBirthday() ?? $assistant?->age ?? $nutrition?->age,
                'height_cm' => $assistant?->height_cm ?? $nutrition?->height_cm,
                'weight_kg' => $latestBody?->weight_kg ?? $assistant?->weight_kg ?? $nutrition?->weight_kg,
                'goal' => $assistant?->goal ?? match ($nutrition?->goal) {
                    'lose' => 'lose',
                    'gain' => 'muscle',
                    default => $nutrition?->goal ? 'fit' : null,
                },
                'activity' => $nutrition?->activity ?? 'moderate',
                'level' => $assistant?->level ?? 'beginner',
                'health_notes' => $assistant?->health_notes,
            ],
            'latest_body' => $latestBody?->toSpa(),
            'checkin' => [
                'due' => $user->isWeeklyCheckinDue(),
                'days_until_next' => $daysUntilCheckin,
                'last_checkin_at' => $since?->toIso8601String(),
            ],
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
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
            'recalculate_goals' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $dob = ! empty($data['date_of_birth']) ? $data['date_of_birth'] : null;
        $age = $dob ? Carbon::parse($dob)->age : (int) $data['age'];
        $heightCm = round((float) $data['height_cm'], 1);
        $weightKg = round((float) $data['weight_kg'], 1);
        $recalc = (bool) ($data['recalculate_goals'] ?? false);

        DB::transaction(function () use ($user, $data, $dob, $age, $heightCm, $weightKg, $recalc) {
            $weightUnit = $data['weight_unit'] ?? $user->weight_unit ?? 'kg';
            $heightUnit = $data['height_unit'] ?? $user->height_unit ?? 'cm';
            $lengthUnit = $data['length_unit'] ?? $user->length_unit ?? 'cm';

            $user->forceFill([
                'name' => trim($data['name']),
                'unit_system' => ($weightUnit === 'lb' && $heightUnit === 'ft_in' && $lengthUnit === 'in') ? 'imperial' : 'metric',
                'weight_unit' => $weightUnit,
                'height_unit' => $heightUnit,
                'length_unit' => $lengthUnit,
                'date_of_birth' => $dob ?? $user->date_of_birth,
                'onboarded_at' => $user->onboarded_at ?? now(),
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

                $existing = $user->nutritionProfile;

                if ($recalc || ! $existing) {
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
                } else {
                    $existing->update([
                        'sex' => $data['sex'],
                        'age' => $age,
                        'height_cm' => $heightCm,
                        'weight_kg' => $weightKg,
                        'activity' => $data['activity'],
                        'goal' => $nutritionGoal,
                    ]);
                }
            }
        });

        return response()->json([
            'user' => $user->fresh()->toSpa(),
        ]);
    }

    /** Fast one-tap unit switcher (supports independent weight/height/length units). */
    public function updateUnits(Request $request): JsonResponse
    {
        $data = $request->validate([
            'weight_unit' => ['sometimes', Rule::in(User::WEIGHT_UNITS)],
            'height_unit' => ['sometimes', Rule::in(User::HEIGHT_UNITS)],
            'length_unit' => ['sometimes', Rule::in(User::LENGTH_UNITS)],
            'unit_system' => ['sometimes', Rule::in(User::UNIT_SYSTEMS)],
        ]);

        $user = $request->user();

        if (isset($data['unit_system']) && ! isset($data['weight_unit'], $data['height_unit'], $data['length_unit'])) {
            $imp = $data['unit_system'] === 'imperial';
            $weightUnit = $data['weight_unit'] ?? ($imp ? 'lb' : 'kg');
            $heightUnit = $data['height_unit'] ?? ($imp ? 'ft_in' : 'cm');
            $lengthUnit = $data['length_unit'] ?? ($imp ? 'in' : 'cm');
        } else {
            $weightUnit = $data['weight_unit'] ?? $user->weight_unit ?? 'kg';
            $heightUnit = $data['height_unit'] ?? $user->height_unit ?? 'cm';
            $lengthUnit = $data['length_unit'] ?? $user->length_unit ?? 'cm';
        }

        $user->forceFill([
            'unit_system' => ($weightUnit === 'lb' && $heightUnit === 'ft_in' && $lengthUnit === 'in') ? 'imperial' : 'metric',
            'weight_unit' => $weightUnit,
            'height_unit' => $heightUnit,
            'length_unit' => $lengthUnit,
        ])->save();

        return response()->json(['user' => $user->fresh()->toSpa()]);
    }

    /** Stream the signed-in user's own profile avatar from private storage. */
    public function avatar(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
        ]);

        $user = $request->user();
        $file = $request->file('avatar');
        $mime = $file->getMimeType() ?: 'image/jpeg';
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $oldPath = $user->avatar_path;
        $path = "avatars/{$user->id}/".Str::uuid()->toString().".{$ext}";
        Storage::disk('local')->put($path, $file->get());

        $user->forceFill(['avatar_path' => $path])->save();

        if ($oldPath && $oldPath !== $path && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return response()->json(['user' => $user->fresh()->toSpa()]);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->avatar_path && Storage::disk('local')->exists($user->avatar_path)) {
            Storage::disk('local')->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => null])->save();

        return response()->json(['user' => $user->fresh()->toSpa()]);
    }

    public function updatePin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'pin' => ['required', 'digits:4'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->forceFill(['pin_hash' => Hash::make($data['pin'])])->save();

        return response()->json(['user' => $user->fresh()->toSpa()]);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->forceFill(['password' => $data['password']])->save();

        return response()->json(['ok' => true]);
    }
}
