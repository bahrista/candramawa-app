<?php

namespace App\Rules;

use App\Support\DriveLink;
use App\Support\Media;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A media entry is either a Google Drive file/folder link or a photo uploaded through the app. */
class MediaLink implements ValidationRule
{
    public const UPLOAD = '#^/content-media/[A-Za-z0-9]{40}\.(jpg|png|webp)$#';

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Upload a photo or use a Google Drive link (https://drive.google.com/...).');

            return;
        }

        if (preg_match(self::UPLOAD, $value)) {
            if (! Media::disk()->exists('content-media/'.basename($value))) {
                $fail('This uploaded photo no longer exists. Upload it again.');
            }

            return;
        }

        if (DriveLink::parse($value) === null) {
            $fail('Upload a photo or use a Google Drive file or folder link (https://drive.google.com/...).');
        }
    }
}
