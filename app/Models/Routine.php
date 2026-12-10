<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Routine extends Model
{
    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const PLACES = ['home', 'gym'];

    protected $guarded = [];

    public function exercises(): HasMany
    {
        return $this->hasMany(RoutineExercise::class)->orderBy('position');
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $user->id));
    }

    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'level' => $this->level,
            'place' => $this->place,
            'description' => $this->description,
            'custom' => $this->user_id !== null,
            'exercises' => $this->exercises->map(fn (RoutineExercise $e) => [
                'name' => $e->exercise->name,
                'tracking' => $e->exercise->tracking,
                'target_sets' => $e->target_sets,
                'target_reps' => $e->target_reps,
            ])->values(),
        ];
    }
}
