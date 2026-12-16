<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Where uploaded files (avatars, brand logos, the app logo) live. The "media" disk is the app's private
 * storage folder until a Superadmin switches it to an S3-compatible bucket in Settings > Media Storage.
 */
final class Media
{
    public const DISK = 'media';

    public const DEFAULT_MAX_MB = 2;

    /** Folders that hold uploads, copied by `php artisan media:copy`. */
    public const FOLDERS = ['avatars', 'brand-logos', 'branding', 'editor-images', 'product-photos', 'content-media'];

    public static function disk(): Filesystem
    {
        return Storage::disk(self::DISK);
    }

    public static function maxKb(): int
    {
        return max(1, (int) (Settings::get('media_max_mb') ?: self::DEFAULT_MAX_MB)) * 1024;
    }

    public static function maxMb(): int
    {
        return intdiv(self::maxKb(), 1024);
    }

    /** Stream a stored file to the browser (works for the local folder and for S3). */
    public static function response(string $path, array $headers = []): StreamedResponse
    {
        return self::disk()->response($path, null, $headers);
    }
}
