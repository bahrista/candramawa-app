<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'appName' => config('app.name'),
            'logoUrl' => Settings::has('logo_path') ? route('branding.logo').'?v='.md5((string) Settings::get('logo_path')) : null,
            'pendingRegistrations' => fn () => $user?->isSuperadmin()
                ? User::query()->where('approval_status', User::STATUS_PENDING)->count()
                : 0,
            'allowRegistration' => Settings::bool('allow_registration'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'job_title' => $user->job_title,
                    'avatar_url' => $user->avatarUrl(),
                    'must_change_password' => $user->must_change_password,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
            ],
        ];
    }
}
