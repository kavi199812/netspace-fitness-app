<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkoutSet extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'reps' => 'integer',
            'weight_kg' => 'float',
            'duration_sec' => 'integer',
        ];
    }

    public function workoutExercise(): BelongsTo
    {
        return $this->belongsTo(WorkoutExercise::class);
    }

    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'set_number' => $this->set_number,
            'reps' => $this->reps,
            'weight_kg' => $this->weight_kg,
            'duration_sec' => $this->duration_sec,
        ];
    }
}
