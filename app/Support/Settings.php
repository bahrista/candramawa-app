<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Editable application settings stored in the `settings` table (key/value).
 * Keys listed in SECRET are stored encrypted and never sent to the browser.
 */
class Settings
{
    public const SECRET = ['mail_password', 'media_s3_secret'];

    private const CACHE_KEY = 'app.settings';

    public const DEFAULTS = [
        'allow_registration' => '1',
        'mail_encryption' => 'tls',
        'media_driver' => 'local',
    ];

    private static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, function () {
                if (! Schema::hasTable('settings')) {
                    return [];
                }

                return DB::table('settings')->pluck('value', 'key')->all();
            });
        } catch (\Throwable) {
            return [];
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = self::all()[$key] ?? null;

        if ($value === null || $value === '') {
            return self::DEFAULTS[$key] ?? $default;
        }

        if (in_array($key, self::SECRET, true)) {
            try {
                return decrypt($value);
            } catch (DecryptException) {
                return $default;
            }
        }

        return $value;
    }

    public static function bool(string $key): bool
    {
        return self::get($key) === '1';
    }

    public static function has(string $key): bool
    {
        return (self::all()[$key] ?? '') !== '';
    }

    public static function set(string $key, ?string $value): void
    {
        if ($value !== null && $value !== '' && in_array($key, self::SECRET, true)) {
            $value = encrypt($value);
        }

        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The S3 disk definition when Media Storage is switched to S3 and complete; null keeps the local folder.
     *
     * @return array<string, mixed>|null
     */
    public static function mediaDisk(): ?array
    {
        if (self::get('media_driver') !== 's3' || ! self::get('media_s3_bucket') || ! self::get('media_s3_key') || ! self::get('media_s3_secret')) {
            return null;
        }

        return [
            'driver' => 's3',
            'key' => self::get('media_s3_key'),
            'secret' => self::get('media_s3_secret'),
            'region' => self::get('media_s3_region') ?: 'auto',
            'bucket' => self::get('media_s3_bucket'),
            'endpoint' => self::get('media_s3_endpoint') ?: null,
            'use_path_style_endpoint' => self::bool('media_s3_path_style'),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ];
    }

    /** Copy saved settings onto Laravel's config so the rest of the app uses them. */
    public static function apply(): void
    {
        if ($name = self::get('app_name')) {
            config(['app.name' => $name]);
        }

        // Display timezone only: the app keeps storing times in UTC (config app.timezone).
        if ($tz = self::get('timezone')) {
            config(['content.timezone' => $tz]);
        }

        if (self::get('mail_host')) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => self::get('mail_host'),
                'mail.mailers.smtp.port' => (int) (self::get('mail_port') ?: 587),
                'mail.mailers.smtp.username' => self::get('mail_username'),
                'mail.mailers.smtp.password' => self::get('mail_password'),
                'mail.mailers.smtp.scheme' => self::get('mail_encryption') === 'ssl' ? 'smtps' : 'smtp',
            ]);
        }

        if ($disk = self::mediaDisk()) {
            config(['filesystems.disks.'.Media::DISK => $disk]);
        }

        if ($from = self::get('mail_from_address')) {
            config(['mail.from.address' => $from, 'mail.from.name' => self::get('mail_from_name') ?: config('app.name')]);
        }
    }
}
