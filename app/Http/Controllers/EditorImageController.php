<?php

namespace App\Http\Controllers;

use App\Support\Media;
use App\Support\RichText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pictures inserted in the text editor. They are private: only logged-in people can load them. */
class EditorImageController extends Controller
{
    private const NAME = '/^[A-Za-z0-9]{40}\.(jpg|png|webp|gif)$/';

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:'.Media::maxKb()],
        ], [
            'image.max' => 'The picture may not be larger than '.Media::maxMb().' MB.',
            'image.mimes' => 'Use a JPG, PNG, WebP or GIF picture.',
        ]);

        $file = $request->file('image');
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $name = Str::random(40).'.'.$extension;
        $file->storeAs('editor-images', $name, Media::DISK);

        return response()->json(['url' => RichText::IMAGE_PREFIX.$name]);
    }

    public function show(string $name): StreamedResponse
    {
        abort_unless(preg_match(self::NAME, $name) && Media::disk()->exists('editor-images/'.$name), 404);

        return Media::response('editor-images/'.$name, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
