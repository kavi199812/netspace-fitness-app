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

// is_admin and scan_credits are deliberately NOT fillable: they are only ever set server-side.
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** New accounts are active (the database default only applies after a reload). */
    protected $attributes = ['is_active' => true];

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

    /** none | pending | approved | rejected */
    public function accessStatus(): string
    {
        return $this->accessRequest?->status ?? 'none';
    }

    public function hasAccess(): bool
    {
        return $this->accessStatus() === AccessRequest::APPROVED;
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
        ];
    }
}
