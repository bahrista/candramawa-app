<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search', ''));

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where('name', 'like', $like)
                    ->orWhere('username', 'like', $like)
                    ->orWhere('email', 'like', $like);
            }))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $u) => $u->only(['id', 'name', 'username', 'email', 'job_title', 'role', 'is_active', 'approval_status']) + ['role_name' => $u->roleName(), 'avatar_url' => $u->avatarUrl()]);

        return Inertia::render('Users/Index', [
            'users' => $users,
            'filters' => ['search' => $search],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Users/Create', ['roles' => $this->roleChoices($request)]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $user = new User($request->safe()->only(['name', 'username', 'email', 'password']));
        // Privileged attributes are set explicitly, never mass assigned.
        $user->role = $data['role'];
        $user->is_active = true;
        $user->must_change_password = true;
        $user->created_by = $request->user()->id;
        $user->save();
        ActivityLog::record('user.created', "Created user {$user->username}", $user);

        return redirect()->route('users.index')->with('success', "User {$user->username} created.");
    }

    public function edit(Request $request, User $user): Response
    {
        $this->guardTarget($request, $user);

        $roles = $this->roleChoices($request);
        // Keep the account's current role in the list even if this person could not hand it out.
        if (! collect($roles)->contains('slug', $user->role)) {
            $roles[] = ['slug' => $user->role, 'name' => $user->roleName()];
        }

        return Inertia::render('Users/Edit', [
            'roles' => $roles,
            'target' => $user->only(['id', 'name', 'username', 'email', 'role', 'is_active']) + ['two_factor' => $user->hasTwoFactor()],
        ]);
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->guardTarget($request, $user);
        $data = $request->validated();

        if ($user->isSuperadmin() && $user->is_active
            && $data['role'] !== User::ROLE_SUPERADMIN
            && User::activeSuperadminCount() <= 1) {
            throw ValidationException::withMessages([
                'role' => 'There must always be at least one active Superadmin.',
            ]);
        }

        $user->fill($request->safe()->only(['name', 'username', 'email']));
        $user->role = $data['role'];
        $user->save();
        ActivityLog::record('user.updated', "Updated user {$user->username}", $user);

        return redirect()->route('users.index')->with('success', 'User updated.');
    }

    /** Set a new temporary password; ends all of the user's sessions. */
    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request, $user);
        $data = $request->validate([
            'password' => ['required', 'string', Password::min(8)],
        ]);

        $user->password = $data['password'];
        $user->must_change_password = true;
        $user->save();
        $user->endAllSessions();
        ActivityLog::record('user.password_set', "Set a temporary password for {$user->username}", $user);

        return back()->with('success', 'Temporary password set. The user must change it at next login.');
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $this->guardTarget($request, $user);
        if ($user->is($request->user())) {
            return back()->withErrors(['user' => 'You cannot deactivate your own account.']);
        }

        if ($user->is_active) {
            if ($user->isSuperadmin() && User::activeSuperadminCount() <= 1) {
                return back()->withErrors(['user' => 'There must always be at least one active Superadmin.']);
            }
            $user->is_active = false;
            $user->save();
            $user->endAllSessions();
            ActivityLog::record('user.deactivated', "Deactivated user {$user->username}", $user);

            return back()->with('success', "{$user->username} deactivated.");
        }

        $user->is_active = true;
        $user->approval_status = User::STATUS_APPROVED;
        $user->save();
        ActivityLog::record('user.activated', "Activated user {$user->username}", $user);

        return back()->with('success', "{$user->username} activated.");
    }

    public function approve(User $user): RedirectResponse
    {
        abort_unless($user->isPending(), 404);

        $user->is_active = true;
        $user->approval_status = User::STATUS_APPROVED;
        $user->save();
        ActivityLog::record('user.approved', "Approved registration of {$user->username}", $user);

        return back()->with('success', "{$user->username} approved.");
    }

    /** Rejecting removes the pending registration (only pending accounts can be rejected). */
    public function reject(User $user): RedirectResponse
    {
        abort_unless($user->isPending(), 404);

        $username = $user->username;
        $user->delete();
        ActivityLog::record('user.rejected', "Rejected registration of {$username}");

        return back()->with('success', "Registration of {$username} rejected.");
    }

    /** @return list<array{slug: string, name: string}> */
    private function roleChoices(Request $request): array
    {
        return Role::assignableBy($request->user())->map(fn (Role $r) => ['slug' => $r->slug, 'name' => $r->name])->all();
    }

    /** Only a Superadmin may touch a Superadmin account. */
    private function guardTarget(Request $request, User $target): void
    {
        abort_if($target->isSuperadmin() && ! $request->user()->isSuperadmin(), 403);
    }
}
