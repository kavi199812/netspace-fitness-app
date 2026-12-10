<?php

namespace App\Services;

use App\Models\ProgressPhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stores customer progress photos privately on the local (non-public) disk.
 * Never writes to public/ so unauthenticated URL guessing is impossible.
 */
class ProgressPhotoStore
{
    private const MIME_EXT = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $poses
     * @return list<ProgressPhoto>
     */
    public function saveMany(User $user, string $takenOn, array $files, array $poses = []): array
    {
        $saved = [];

        foreach ($files as $index => $file) {
            $mime = $file->getMimeType() ?: 'image/jpeg';
            $ext = self::MIME_EXT[$mime] ?? 'jpg';
            $pose = isset($poses[$index]) && in_array($poses[$index], ProgressPhoto::POSES, true)
                ? $poses[$index]
                : (ProgressPhoto::POSES[$index] ?? 'other');

            $dir = "progress-photos/{$user->id}";
            $filename = Str::uuid()->toString().".{$ext}";
            $path = "{$dir}/{$filename}";

            Storage::disk('local')->put($path, $file->get());

            $saved[] = ProgressPhoto::create([
                'user_id' => $user->id,
                'taken_on' => $takenOn,
                'pose' => $pose,
                'path' => $path,
                'mime_type' => $mime,
                'size_bytes' => $file->getSize() ?: 0,
            ]);
        }

        return $saved;
    }
}
