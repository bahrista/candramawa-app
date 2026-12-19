<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\MediaFile;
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
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.Media::maxKb()],
        ], [
            'image.max' => 'The photo may not be larger than '.Media::maxMb().' MB.',
            'image.mimes' => 'Use a JPG, PNG or WebP photo. For video, use a Google Drive link.',
        ]);

        $brand = Brand::findOrFail($request->integer('brand_id'));
        $this->authorize('view', $brand);
        abort_unless($brand->content_media_upload, 422, 'This brand only accepts Google Drive links for content media.');

        $file = $request->file('image');
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $name = Str::random(40).'.'.$extension;
        Media::forBrand($brand)->putFileAs('content-media', $file, $name);
        $request->user()->mediaFiles()->create(['brand_id' => $brand->id, 'name' => $name, 'original_name' => Str::limit($file->getClientOriginalName(), 180, ''), 'size' => $file->getSize()]);

        return response()->json(['url' => '/content-media/'.$name]);
    }

    /** The signed-in person's own uploads, newest first (the Media Library tab). */
    public function index(Request $request): JsonResponse
    {
        $brandId = $request->query('brand_id');
        $page = $request->user()->mediaFiles()
            ->when($brandId !== null, fn ($q) => $q->where(fn ($w) => $w->where('brand_id', (int) $brandId)->orWhereNull('brand_id')))
            ->latest('id')->simplePaginate(24);

        return response()->json([
            'items' => $page->getCollection()->map(fn (MediaFile $f) => ['id' => $f->id, 'url' => $f->url(), 'name' => $f->original_name, 'size' => $f->size])->values(),
            'next' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
        ]);
    }

    public function destroy(Request $request, MediaFile $mediaFile): JsonResponse
    {
        abort_unless($mediaFile->user_id === $request->user()->id, 404);

        if ($mediaFile->inUse()) {
            return response()->json(['message' => 'This photo is still used in a content plan. Remove it there first.'], 422);
        }

        $path = 'content-media/'.$mediaFile->name;
        $mediaFile->brand ? Media::forgetBrandFile($mediaFile->brand, $path) : Media::disk()->delete($path);
        $mediaFile->delete();

        return response()->json(['ok' => true]);
    }

    public function show(string $name): StreamedResponse
    {
        abort_unless(preg_match(self::NAME, $name), 404);
        $found = Media::contentFile($name);
        abort_if($found === null, 404);

        return $found[0]->response($found[1], null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
