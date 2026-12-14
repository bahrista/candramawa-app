<?php

namespace App\Support;

use App\Models\ActivityLog as Entry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Throwable;

/**
 * The audit trail. Never put secrets (passwords, tokens, SMTP credentials) in a description.
 * A failure to write the log is reported but never breaks the request that triggered it.
 */
final class ActivityLog
{
    /** Filter choices on the Activity log page: label => action or action prefix. */
    public const TYPES = [
        'login' => 'Login',
        'logout' => 'Logout',
        'registration' => 'Registrations',
        'user' => 'Users',
        'password' => 'Password',
        'brand' => 'Brands',
        'content_plan' => 'Content plans',
        'settings' => 'Settings',
    ];

    public static function record(string $action, string $description, ?Model $subject = null, ?int $userId = null, bool $guest = false): void
    {
        try {
            $entry = new Entry;
            $entry->user_id = $guest ? null : ($userId ?? auth()->id());
            $entry->action = $action;
            $entry->description = Str::limit($description, 250, '…');
            $entry->subject_type = $subject ? class_basename($subject) : null;
            $entry->subject_id = $subject?->getKey();
            $entry->ip_address = request()->ip();
            $entry->created_at = now();
            $entry->save();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
