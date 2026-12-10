<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Exercise extends Model
{
    public const MUSCLES = ['chest', 'back', 'shoulders', 'arms', 'legs', 'core', 'full_body', 'cardio'];

    public const EQUIPMENT = ['bodyweight', 'dumbbell', 'barbell', 'kettlebell', 'machine', 'cable', 'band', 'other'];

    /** weight_reps = kg and reps, reps = reps only (bodyweight), time = seconds (plank, cardio) */
    public const TRACKING = ['weight_reps', 'reps', 'time'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['steps' => 'array', 'tips' => 'array'];
    }

    /** One step per line (numbering and bullets are stripped), max 12 steps of 200 characters. */
    public static function stepsFromText(?string $text): array
    {
        $steps = [];

        foreach (preg_split('/\R/u', (string) $text) as $line) {
            $line = trim(preg_replace('/^\s*(?:\d+[\.\)]|[-*•])\s*/u', '', $line));

            if ($line !== '') {
                $steps[] = mb_substr($line, 0, 200);
            }
        }

        return array_slice($steps, 0, 12);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Built-in exercises plus the customer's own, never anyone else's. */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('user_id')->orWhere('user_id', $user->id));
    }

    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'muscle_group' => $this->muscle_group,
            'equipment' => $this->equipment,
            'tracking' => $this->tracking,
            'custom' => $this->user_id !== null,
        ];
    }

    /** The "how to do it" panel: the list payload plus written steps, tips and a demo video link. */
    public function detail(): array
    {
        return $this->toSpa() + [
            'steps' => $this->steps ?? [],
            'tips' => $this->tips ?? [],
            'video_url' => $this->video_url,
        ];
    }
}
