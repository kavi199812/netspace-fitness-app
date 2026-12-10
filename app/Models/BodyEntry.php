<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BodyEntry extends Model
{
    /** The tape-measure numbers (cm), in the order the app shows them. */
    public const MEASUREMENTS = ['waist_cm', 'chest_cm', 'hips_cm', 'arm_cm', 'thigh_cm'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'measured_on' => 'date:Y-m-d',
            'weight_kg' => 'float',
            'waist_cm' => 'float',
            'chest_cm' => 'float',
            'hips_cm' => 'float',
            'arm_cm' => 'float',
            'thigh_cm' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** What the React app is allowed to see. */
    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'measured_on' => $this->measured_on->toDateString(),
            'weight_kg' => $this->weight_kg,
            'waist_cm' => $this->waist_cm,
            'chest_cm' => $this->chest_cm,
            'hips_cm' => $this->hips_cm,
            'arm_cm' => $this->arm_cm,
            'thigh_cm' => $this->thigh_cm,
        ];
    }
}
