<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AvatarController extends Controller
{
    /** Avatars live on the private disk and are only served to logged-in users. */
    public function show(User $user): StreamedResponse
    {
        abort_unless($user->avatar_path && Media::disk()->exists($user->avatar_path), 404);

        return Media::response($user->avatar_path, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
