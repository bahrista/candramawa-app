<?php

namespace App\Http\Middleware;

use App\Models\Agency;
use App\Models\Brand;
use App\Models\User;
use App\Support\Settings;
use App\Support\Workspace;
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
            'appVersion' => config('app.version'),
            'logoUrl' => Settings::has('logo_path') ? route('branding.logo').'?v='.md5((string) Settings::get('logo_path')) : null,
            'pendingRegistrations' => fn () => $user?->hasPermission('users.manage')
                ? User::query()->where('approval_status', User::STATUS_PENDING)->count()
                : 0,
            'taskCount' => fn () => $user && ! $user->must_change_password ? \App\Support\Tasks::count($user) : 0,
            'notifications' => fn () => $user ? [
                'unread' => $user->unreadNotifications()->count(),
                'items' => $user->notifications()->limit(10)->get()->map(fn ($n) => [
                    'id' => $n->id,
                    'text' => $n->data['text'] ?? '',
                    'comment' => $n->data['comment'] ?? null,
                    'read' => $n->read_at !== null,
                    'ago' => $n->created_at?->diffForHumans(),
                ])->all(),
            ] : ['unread' => 0, 'items' => []],
            // Daftar brand untuk pemilih brand di header (hanya yang boleh dilihat pengguna).
            'navBrands' => fn () => $user && ! $user->must_change_password
                ? Brand::query()->with('agency:id,name')->visibleTo($user)->orderBy('name')->limit(100)->get(['id', 'name', 'agency_id'])->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'agency' => $b->agency?->name])
                : [],
            'workspace' => fn () => $user && ! $user->must_change_password ? Workspace::current($request) : null,
            'navAgencies' => fn () => $user && ! $user->must_change_password
                ? Agency::managedBy($user)->orderBy('name')->limit(100)->get(['id', 'name'])
                : [],
            'allowRegistration' => Settings::bool('allow_registration'),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'role_name' => $user->roleName(),
                    'permissions' => $user->permissions(),
                    'is_superadmin' => $user->isSuperadmin(),
                    'job_title' => $user->job_title,
                    'avatar_url' => $user->avatarUrl(),
                    'must_change_password' => $user->must_change_password,
                ] : null,
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'recovery_codes' => fn () => $request->session()->get('recovery_codes'),
            ],
        ];
    }
}
