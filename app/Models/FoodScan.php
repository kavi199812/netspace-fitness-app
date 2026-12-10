<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FoodScan extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'final_items' => 'array',
            'saved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
