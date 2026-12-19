<?php

namespace App\Support;

use App\Models\Brand;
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

    /** Where a brand's own files (logo, product photos) go: its own S3 bucket, else the app-wide storage. */
    public static function forBrand(?Brand $brand): Filesystem
    {
        $config = $brand?->storageDisk();

        return $config ? Storage::build($config) : self::disk();
    }

    /** The brand's previous bucket, while files are still being moved out of it. */
    public static function previousForBrand(Brand $brand): ?Filesystem
    {
        $config = $brand->previousStorageDisk();

        return $config ? Storage::build($config) : null;
    }

    /** The disk that currently holds a brand file: the brand's own first, then its previous bucket, then the app-wide one. */
    public static function locate(Brand $brand, string $path): ?Filesystem
    {
        foreach (array_filter([self::forBrand($brand), self::previousForBrand($brand), self::disk()]) as $disk) {
            if ($disk->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    /** The disk and file for an uploaded content photo, found by name (its brand's storage first). */
    public static function contentFile(string $name): ?array
    {
        $path = 'content-media/'.$name;
        $brand = \App\Models\MediaFile::query()->where('name', $name)->first()?->brand;
        $disk = $brand ? self::locate($brand, $path) : (self::disk()->exists($path) ? self::disk() : null);

        return $disk ? [$disk, $path] : null;
    }

    public static function brandResponse(Brand $brand, string $path, array $headers = []): StreamedResponse
    {
        $disk = self::locate($brand, $path);
        abort_if($disk === null, 404);

        return $disk->response($path, null, $headers);
    }

    /** Remove a brand file from wherever it lives (its own bucket and the app-wide storage). */
    public static function forgetBrandFile(Brand $brand, ?string $path): void
    {
        if (! $path) {
            return;
        }

        self::forBrand($brand)->delete($path);
        self::disk()->delete($path);
    }

    /**
     * Copy the brand's files from one disk to another; returns [copied, failed, left].
     * $limit keeps a web request short: the rest stays readable from the old storage until `media:copy --brand=ID`.
     */
    public static function copyBrandFiles(Brand $brand, Filesystem $from, Filesystem $to, ?int $limit = null): array
    {
        $copied = $failed = $left = 0;
        $limit === null && @set_time_limit(0);
        foreach ($brand->filePaths() as $path) {
            if ($limit !== null && $copied + $failed >= $limit) {
                $left++;

                continue;
            }

            try {
                if ($to->exists($path)) {
                    continue;
                }
                $stream = $from->readStream($path);
                if ($stream === null || $stream === false || ! $to->writeStream($path, $stream)) {
                    $failed++;
                } else {
                    $copied++;
                }
                is_resource($stream) && fclose($stream);
            } catch (\Throwable) {
                $failed++;
            }
        }

        return [$copied, $failed, $left];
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
