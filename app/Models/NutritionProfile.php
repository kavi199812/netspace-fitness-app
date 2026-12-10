<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NutritionProfile extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'calories' => 'integer',
            'protein_g' => 'integer',
            'carbs_g' => 'integer',
            'fat_g' => 'integer',
            'age' => 'integer',
            'height_cm' => 'float',
            'weight_kg' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function goals(): array
    {
        return [
            'calories' => $this->calories,
            'protein_g' => $this->protein_g,
            'carbs_g' => $this->carbs_g,
            'fat_g' => $this->fat_g,
        ];
    }

    public function details(): array
    {
        return [
            'sex' => $this->sex,
            'age' => $this->age,
            'height_cm' => $this->height_cm,
            'weight_kg' => $this->weight_kg,
            'activity' => $this->activity,
            'goal' => $this->goal,
        ];
    }
}
