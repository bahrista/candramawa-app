<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ActivityLog;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Second step of login for accounts with two-factor authentication. */
class TwoFactorChallengeController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function create(Request $request): Response|RedirectResponse
    {
        return $this->pendingUser($request) ? Inertia::render('Auth/TwoFactorChallenge') : redirect()->route('login');
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login')->withErrors(['username' => 'Your login expired. Please log in again.']);
        }

        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $key = 'two-factor:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.']);
        }

        if (! $this->accepts($user, $data['code'])) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['code' => 'That code is not correct.']);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('two_factor.remember', false);
        $request->session()->forget(['two_factor.id', 'two_factor.expires']);

        Auth::login($user, $remember);
        $request->session()->regenerate();
        ActivityLog::record('login', 'Logged in (two-factor)');

        return redirect()->intended(route('home'));
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('two_factor.id');
        $expires = (int) $request->session()->get('two_factor.expires', 0);

        if (! $id || $expires < time()) {
            $request->session()->forget(['two_factor.id', 'two_factor.expires', 'two_factor.remember']);

            return null;
        }

        $user = User::find($id);

        return $user && $user->is_active && $user->hasTwoFactor() ? $user : null;
    }

    /** An authenticator code, or one of the one-time recovery codes (used up once accepted). */
    private function accepts(User $user, string $input): bool
    {
        if (Totp::verify($user->two_factor_secret, $input)) {
            return true;
        }

        $input = strtolower(trim($input));
        $hashes = json_decode((string) $user->two_factor_recovery_codes, true) ?: [];

        foreach ($hashes as $i => $hash) {
            if (Hash::check($input, $hash)) {
                unset($hashes[$i]);
                $user->two_factor_recovery_codes = json_encode(array_values($hashes));
                $user->save();
                ActivityLog::record('two_factor.recovery_used', 'Used a two-factor recovery code', $user, $user->id);

                return true;
            }
        }

        return false;
    }
}
