<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /** Self-registration creates an inactive, pending account that a Superadmin must approve. */
    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = new User($request->safe()->only(['name', 'username', 'email', 'password']));
        // Privileged attributes are set explicitly, never from input.
        $user->role = User::ROLE_USER;
        $user->is_active = false;
        $user->approval_status = User::STATUS_PENDING;
        $user->save();

        return redirect()->route('login')
            ->with('success', 'Registration received. You can log in once a Superadmin approves your account.');
    }
}
