<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use App\Notifications\NewRegistration;
use App\Support\ActivityLog;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function create(): Response
    {
        abort_unless(Settings::bool('allow_registration'), 404);

        return Inertia::render('Auth/Register');
    }

    /** Self-registration creates an inactive, pending account that a Superadmin must approve. */
    public function store(RegisterRequest $request): RedirectResponse
    {
        abort_unless(Settings::bool('allow_registration'), 404);

        $user = new User($request->safe()->only(['name', 'username', 'email', 'password']));
        // Privileged attributes are set explicitly, never from input.
        $user->role = User::ROLE_USER;
        $user->is_active = false;
        $user->approval_status = User::STATUS_PENDING;
        $user->save();

        ActivityLog::record('registration.received', "New registration: {$user->username}", $user, guest: true);

        // A mail problem must never stop someone from registering.
        try {
            $admins = User::query()->where('role', User::ROLE_SUPERADMIN)->where('is_active', true)->whereNotNull('email')->get();
            Notification::send($admins, new NewRegistration($user));
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('login')
            ->with('success', 'Registration received. You can log in once a Superadmin approves your account.');
    }
}
