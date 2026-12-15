<?php

namespace App\Http\Controllers;

use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos uploaded as content media. They follow the Media Storage setting (this server or S3) and stay private. */
class ContentMediaController extends Controller
{
    private const NAME = '/^[A-Za-z0-9]{40}\.(jpg|png|webp)$/';

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.Media::maxKb()],
        ], [
            'image.max' => 'The photo may not be larger than '.Media::maxMb().' MB.',
            'image.mimes' => 'Use a JPG, PNG or WebP photo. For video, use a Google Drive link.',
        ]);

        $file = $request->file('image');
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $name = Str::random(40).'.'.$extension;
        $file->storeAs('content-media', $name, Media::DISK);

        return response()->json(['url' => '/content-media/'.$name]);
    }

    public function show(string $name): StreamedResponse
    {
        abort_unless(preg_match(self::NAME, $name) && Media::disk()->exists('content-media/'.$name), 404);

        return Media::response('content-media/'.$name, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
