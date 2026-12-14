<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $username = mb_strtolower(trim($data['username']));

        // Only failed attempts count, and per username: a whole office behind one IP address
        // must not lock each other out. A correct password resets the count.
        $key = Str::transliterate($username.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'username' => 'Too many login attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $credentials = ['username' => $username, 'password' => $data['password'], 'is_active' => true];

        $pending = User::where('username', $credentials['username'])->first();
        if ($pending?->isPending() && Hash::check($data['password'], $pending->password)) {
            return back()->withErrors(['username' => 'Your registration is still waiting for approval by a Superadmin.'])
                ->onlyInput('username');
        }

        // Accounts with two-factor authentication prove the password first, then answer a code challenge.
        if ($pending && $pending->is_active && $pending->hasTwoFactor() && Hash::check($data['password'], $pending->password)) {
            RateLimiter::clear($key);
            $request->session()->put([
                'two_factor.id' => $pending->id,
                'two_factor.remember' => $request->boolean('remember'),
                'two_factor.expires' => time() + 600,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return back()->withErrors(['username' => 'Invalid username or password, or the account is inactive.'])
                ->onlyInput('username');
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        ActivityLog::record('login', 'Logged in');

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        ActivityLog::record('logout', 'Logged out');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
