<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Role editor. Superadmin only: a role can grant permissions, so this is never delegated. */
class RoleController extends Controller
{
    public function index(): Response
    {
        $counts = User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role');

        return Inertia::render('Settings/Roles', [
            'roles' => Role::query()->orderBy('id')->get()->map(fn (Role $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'is_system' => $r->is_system,
                'permissions' => $r->grants(),
                'users' => (int) ($counts[$r->slug] ?? 0),
            ])->all(),
            'permissions' => collect(User::PERMISSIONS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $slug = Str::slug($data['name'], '_');
        if ($slug === '' || Role::where('slug', $slug)->exists()) {
            $slug = ($slug ?: 'role').'_'.Str::lower(Str::random(4));
        }

        $role = new Role;
        $role->slug = Str::limit($slug, 30, '');
        $role->fillFrom($data);
        $role->is_system = false;
        $role->save();

        ActivityLog::record('role.created', "Created role {$role->name}");

        return back()->with('success', "Role {$role->name} created.");
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403);

        $role->fillFrom($this->validated($request, $role));
        $role->save();

        ActivityLog::record('role.updated', "Updated role {$role->name}");

        return back()->with('success', 'Role updated.');
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if($role->is_system, 403);

        if (User::where('role', $role->slug)->exists()) {
            return back()->withErrors(['role' => 'Move the users with this role to another role first.']);
        }

        $role->delete();
        ActivityLog::record('role.deleted', "Deleted role {$role->name}");

        return back()->with('success', 'Role deleted.');
    }

    /** @return array{name: string, description: ?string, permissions: list<string>} */
    private function validated(Request $request, ?Role $ignore = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->ignore($ignore?->id)],
            'description' => ['nullable', 'string', 'max:200'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_keys(User::PERMISSIONS))],
        ]);

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'permissions' => array_values(array_unique($data['permissions'] ?? []))];
    }
}
