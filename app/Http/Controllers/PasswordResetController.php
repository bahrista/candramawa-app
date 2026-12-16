<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    /** Only approved, active accounts may reset a password. */
    private function eligible(string $email): array
    {
        return ['email' => $email, 'is_active' => true];
    }

    public function forgot(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        Password::sendResetLink($this->eligible($data['email']));

        // Same answer whether or not the email exists, so accounts cannot be probed.
        return back()->with('success', 'If that email belongs to an active account, a reset link has been sent.');
    }

    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset(
            $this->eligible($data['email']) + $request->only('password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                $user->password = $password;
                $user->must_change_password = false;
                $user->setRememberToken(Str::random(60));
                $user->save();
                $user->endAllSessions();
                ActivityLog::record('password.reset', 'Password reset by email', $user, $user->id);

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __($status)])->onlyInput('email');
        }

        return redirect()->route('login')->with('success', 'Password changed. Please log in with your new password.');
    }
}
