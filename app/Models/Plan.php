<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    public const MAX_PER_USER = 10;

    public const WEEKDAYS = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'weeks' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function days(): HasMany
    {
        return $this->hasMany(PlanDay::class)->orderBy('weekday');
    }

    /** The 7 day rows every plan has (empty = rest day until exercises are added). */
    public function createDays(): void
    {
        foreach (array_keys(self::WEEKDAYS) as $weekday) {
            $this->days()->firstOrCreate(['weekday' => $weekday]);
        }
    }
}
