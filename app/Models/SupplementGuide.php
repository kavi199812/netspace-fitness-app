<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplementGuide extends Model
{
    public const SEXES = ['male', 'female'];

    public const GOALS = [
        'lose' => 'Lose weight & fat loss',
        'muscle' => 'Build muscle & strength',
        'endurance' => 'Endurance & stamina',
        'recovery' => 'Recovery & joint health',
        'fit' => 'General health & energy',
    ];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const DIETS = [
        'omnivore' => 'Omnivore',
        'vegetarian' => 'Vegetarian',
        'vegan' => 'Vegan / plant-based',
        'pescatarian' => 'Pescatarian',
        'halal' => 'Halal',
        'keto' => 'Low-carb / Keto',
    ];

    public const BUDGETS = [
        'budget' => 'Budget-friendly (essentials only)',
        'moderate' => 'Moderate',
        'premium' => 'Premium / best quality',
    ];

    public const CAFFEINE = [
        'none' => 'No caffeine',
        'low' => 'Low caffeine',
        'normal' => 'Normal tolerance',
    ];

    public const MIN_AGE = 13;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'result' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
