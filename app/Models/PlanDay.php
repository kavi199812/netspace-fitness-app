<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanDay extends Model
{
    public const MAX_EXERCISES = 20;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(PlanDayExercise::class)->orderBy('position');
    }

    public function weekdayName(): string
    {
        return Plan::WEEKDAYS[$this->weekday];
    }
}
