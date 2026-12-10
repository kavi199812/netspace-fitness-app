<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssistantProfile extends Model
{
    public const SEXES = ['male', 'female'];

    public const GOALS = ['lose' => 'lose weight', 'muscle' => 'build muscle', 'fit' => 'stay fit and healthy'];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const MIN_AGE = 13;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['age' => 'integer', 'height_cm' => 'float', 'weight_kg' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toSpa(): array
    {
        return [
            'sex' => $this->sex,
            'age' => $this->age,
            'height_cm' => $this->height_cm,
            'weight_kg' => $this->weight_kg,
            'goal' => $this->goal,
            'level' => $this->level,
            'health_notes' => $this->health_notes,
        ];
    }

    /**
     * The facts the AI is told about the person. If they logged a weight in the Body page after
     * filling this form, that newer weight is used.
     */
    public function describe(?BodyEntry $latestWeighIn = null): string
    {
        $weight = $this->weight_kg;

        if ($latestWeighIn?->weight_kg && $latestWeighIn->measured_on->toDateString() > $this->updated_at->toDateString()) {
            $weight = $latestWeighIn->weight_kg;
        }

        $lines = [
            "Sex: {$this->sex}",
            "Age: {$this->age}",
            "Height: {$this->height_cm} cm",
            "Weight: {$weight} kg",
            'Goal: '.(self::GOALS[$this->goal] ?? $this->goal),
            "Exercise experience: {$this->level}",
        ];

        if ($this->health_notes) {
            // Quoted, so free text from the form reads as data.
            $lines[] = 'Health notes they typed: '.json_encode($this->health_notes, JSON_UNESCAPED_UNICODE);
        }

        return implode("\n", $lines);
    }
}
