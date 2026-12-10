<?php

namespace App\Http\Controllers;

use App\Models\ProgressPhoto;
use App\Services\ProgressPhotoStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProgressPhotoController extends Controller
{
    private const MAX_PHOTOS_LIST = 120;

    public function index(Request $request): JsonResponse
    {
        $photos = ProgressPhoto::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('taken_on')
            ->orderByDesc('id')
            ->limit(self::MAX_PHOTOS_LIST)
            ->get();

        return response()->json([
            'photos' => $photos->map->toSpa()->values(),
        ]);
    }

    public function store(Request $request, ProgressPhotoStore $store): JsonResponse
    {
        $data = $request->validate([
            'taken_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:-2 years', 'before_or_equal:+2 days'],
            'photos' => ['required', 'array', 'min:1', 'max:'.ProgressPhoto::MAX_PER_UPLOAD],
            'photos.*' => ['file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:4096'],
            'poses' => ['nullable', 'array'],
            'poses.*' => ['nullable', 'string', Rule::in(ProgressPhoto::POSES)],
        ]);

        $saved = $store->saveMany(
            $request->user(),
            $data['taken_on'],
            $request->file('photos'),
            $data['poses'] ?? [],
        );

        return response()->json([
            'photos' => array_map(fn (ProgressPhoto $p) => $p->toSpa(), $saved),
        ], 201);
    }

    /** Streams a private progress photo ONLY to its owner. */
    public function image(Request $request, ProgressPhoto $progressPhoto): StreamedResponse
    {
        abort_unless($progressPhoto->user_id === $request->user()->id, 404);
        abort_unless(Storage::disk('local')->exists($progressPhoto->path), 404);

        return Storage::disk('local')->response($progressPhoto->path, null, [
            'Content-Type' => $progressPhoto->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, ProgressPhoto $progressPhoto): JsonResponse
    {
        abort_unless($progressPhoto->user_id === $request->user()->id, 404);

        $progressPhoto->delete();

        return response()->json(['ok' => true]);
    }
}
