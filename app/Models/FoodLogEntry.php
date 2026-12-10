<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodLogEntry extends Model
{
    public const MEAL_TYPES = ['breakfast', 'lunch', 'dinner', 'snack'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'eaten_on' => 'date:Y-m-d',
            'portion_grams' => 'float',
            'calories' => 'integer',
            'protein_g' => 'float',
            'carbs_g' => 'float',
            'fat_g' => 'float',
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
            'meal_type' => $this->meal_type,
            'name' => $this->name,
            'portion_grams' => $this->portion_grams,
            'calories' => $this->calories,
            'protein_g' => $this->protein_g,
            'carbs_g' => $this->carbs_g,
            'fat_g' => $this->fat_g,
            'source' => $this->source,
        ];
    }

    /** @param  iterable<FoodLogEntry>  $entries */
    public static function totals(iterable $entries): array
    {
        $t = ['calories' => 0, 'protein_g' => 0.0, 'carbs_g' => 0.0, 'fat_g' => 0.0];

        foreach ($entries as $e) {
            $t['calories'] += $e->calories;
            $t['protein_g'] += $e->protein_g;
            $t['carbs_g'] += $e->carbs_g;
            $t['fat_g'] += $e->fat_g;
        }

        return [
            'calories' => $t['calories'],
            'protein_g' => round($t['protein_g'], 1),
            'carbs_g' => round($t['carbs_g'], 1),
            'fat_g' => round($t['fat_g'], 1),
        ];
    }
}
