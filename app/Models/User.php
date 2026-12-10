<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

// is_admin and scan_credits are deliberately NOT fillable: they are only ever set server-side.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'pin_hash', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** New accounts are active (the database default only applies after a reload). */
    protected $attributes = [
        'is_active' => true,
        'unit_system' => 'metric',
        'weight_unit' => 'kg',
        'height_unit' => 'cm',
        'length_unit' => 'cm',
    ];

    public const UNIT_SYSTEMS = ['metric', 'imperial'];

    public const WEIGHT_UNITS = ['kg', 'lb'];

    public const HEIGHT_UNITS = ['cm', 'ft_in'];

    public const LENGTH_UNITS = ['cm', 'in'];

    protected static function booted(): void
    {
        static::deleting(function (self $user): void {
            Storage::disk('local')->deleteDirectory("progress-photos/{$user->id}");
            Storage::disk('local')->deleteDirectory("avatars/{$user->id}");
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'scan_credits' => 'integer',
            'last_login_at' => 'datetime',
            'date_of_birth' => 'date',
            'onboarded_at' => 'datetime',
            'last_checkin_at' => 'datetime',
        ];
    }

    public function accessRequest(): HasOne
    {
        return $this->hasOne(AccessRequest::class);
    }

    public function foodScans(): HasMany
    {
        return $this->hasMany(FoodScan::class);
    }

    public function nutritionProfile(): HasOne
    {
        return $this->hasOne(NutritionProfile::class);
    }

    public function creditTransactions(): HasMany
    {
        return $this->hasMany(CreditTransaction::class);
    }

    public function progressPhotos(): HasMany
    {
        return $this->hasMany(ProgressPhoto::class);
    }

    /** none | pending | approved | rejected */
    public function accessStatus(): string
    {
        return $this->accessRequest?->status ?? 'none';
    }

    public function ageFromBirthday(): ?int
    {
        return $this->date_of_birth?->age;
    }

    public function hasAccess(): bool
    {
        return $this->accessStatus() === AccessRequest::APPROVED;
    }

    public function needsOnboarding(): bool
    {
        return ! $this->is_admin && $this->hasAccess() && $this->onboarded_at === null;
    }

    public function isWeeklyCheckinDue(): bool
    {
        if ($this->is_admin || ! $this->hasAccess() || $this->onboarded_at === null) {
            return false;
        }

        $since = $this->last_checkin_at ?? $this->onboarded_at;

        return $since->copy()->addDays(7)->lessThanOrEqualTo(now());
    }

    /** What the React app is allowed to know about the signed-in user. */
    public function toSpa(): array
    {
        $request = $this->accessRequest;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_admin' => $this->is_admin,
            'is_active' => $this->is_active,
            'scan_credits' => $this->scan_credits,
            'access_status' => $request?->status ?? 'none',
            'access_note' => $request?->status === AccessRequest::REJECTED ? $request->admin_note : null,
            'avatar_url' => $this->avatar_path ? '/api/profile/avatar?v='.($this->updated_at?->timestamp ?? 1) : null,
            'has_pin' => $this->pin_hash !== null,
            'unit_system' => in_array($this->unit_system, self::UNIT_SYSTEMS, true) ? $this->unit_system : 'metric',
            'units' => [
                'weight' => in_array($this->weight_unit, self::WEIGHT_UNITS, true) ? $this->weight_unit : 'kg',
                'height' => in_array($this->height_unit, self::HEIGHT_UNITS, true) ? $this->height_unit : 'cm',
                'length' => in_array($this->length_unit, self::LENGTH_UNITS, true) ? $this->length_unit : 'cm',
            ],
            'needs_onboarding' => $this->needsOnboarding(),
            'checkin_due' => $this->isWeeklyCheckinDue(),
        ];
    }
}
