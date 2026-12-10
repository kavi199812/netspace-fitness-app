<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Private customer progress photo stored on the local (non-public) disk.
 * Always served through an owner-checked controller route, never from public/.
 */
class ProgressPhoto extends Model
{
    public const POSES = ['front', 'side', 'back', 'other'];

    public const MAX_PER_UPLOAD = 3;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'taken_on' => 'date',
            'size_bytes' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (self $photo): void {
            if ($photo->path && Storage::disk('local')->exists($photo->path)) {
                Storage::disk('local')->delete($photo->path);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return array<string, mixed> */
    public function toSpa(): array
    {
        return [
            'id' => $this->id,
            'taken_on' => $this->taken_on->toDateString(),
            'pose' => $this->pose,
            'url' => "/api/progress-photos/{$this->id}/image",
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
