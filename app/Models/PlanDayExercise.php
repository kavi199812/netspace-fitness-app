<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanDayExercise extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function planDay(): BelongsTo
    {
        return $this->belongsTo(PlanDay::class);
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'exercise' => $this->exercise->toSpa(),
            'target_sets' => $this->target_sets,
            'target_reps' => $this->target_reps,
            'note' => $this->note,
            'video_url' => $this->video_url,
        ];
    }
}
