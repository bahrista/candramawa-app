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
                ? Brand::query()->with('agency:id,name')->withCount('contentPlans')->visibleTo($user)->orderBy('name')->limit(100)
                    ->get(['id', 'name', 'agency_id', 'color', 'logo_path', 'updated_at'])
                    ->map(fn (Brand $b) => [
                        'id' => $b->id,
                        'name' => $b->name,
                        'agency' => $b->agency?->name,
                        'color' => $b->color,
                        'logo_url' => $b->logoUrl(),
                        'plans_count' => $b->content_plans_count,
                    ])
                : [],
            'workspace' => fn () => $user && ! $user->must_change_password ? Workspace::current($request) : null,
            'activeBrand' => function () use ($request, $user) {
                if (! $user || $user->must_change_password) {
                    return null;
                }

                $workspace = Workspace::current($request);
                $brand = null;

                if ($workspace && $workspace['type'] === 'brand') {
                    $brand = Brand::query()->with('agency:id,name')->visibleTo($user)->find($workspace['id']);
                } elseif ($workspace === null && ! $user->isSuperadmin()) {
                    $visible = Brand::query()->with('agency:id,name')->visibleTo($user)->limit(2)->get();
                    if ($visible->count() === 1) {
                        $brand = $visible->first();
                    }
                }

                if (! $brand) {
                    return null;
                }

                return [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'color' => $brand->color,
                    'logo_url' => $brand->logoUrl(),
                    'agency' => $brand->agency?->name,
                    'can_update' => $user->can('update', $brand),
                    'can_manage_storage' => $user->can('manageStorage', $brand),
                ];
            },
            'activeAgency' => function () use ($request, $user) {
                if (! $user || $user->must_change_password) {
                    return null;
                }

                $workspace = Workspace::current($request);
                if (! $workspace || $workspace['type'] !== 'agency') {
                    return null;
                }

                $agency = Agency::managedBy($user)->find($workspace['id']);
                if (! $agency) {
                    return null;
                }

                return [
                    'id' => $agency->id,
                    'name' => $agency->name,
                    'color' => $agency->color ?: Agency::DEFAULT_COLOR,
                    'logo_url' => $agency->logoUrl(),
                    'can_manage' => $user->isSuperadmin(),
                ];
            },
            'navAgencies' => fn () => $user && ! $user->must_change_password
                ? Agency::managedBy($user)->withCount('brands')->orderBy('name')->limit(100)
                    ->get(['id', 'name', 'color', 'logo_path', 'updated_at'])
                    ->map(fn (Agency $a) => [
                        'id' => $a->id,
                        'name' => $a->name,
                        'color' => $a->color ?: Agency::DEFAULT_COLOR,
                        'logo_url' => $a->logoUrl(),
                        'brands_count' => $a->brands_count,
                    ])
                : [],
            'allowRegistration' => Settings::bool('allow_registration'),
            'userAppearance' => fn () => $user ? $user->appearanceSettings() : null,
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
