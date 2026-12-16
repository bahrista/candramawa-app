<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\ActivityLog;
use App\Support\Settings;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Turning two-factor authentication on and off for your own account (Profile page). */
class TwoFactorController extends Controller
{
    /** Start: make a secret and show it as a QR code. It only counts once a code from the app confirms it. */
    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_if($user->hasTwoFactor(), 403);

        $user->two_factor_secret = Totp::generateSecret();
        $user->two_factor_confirmed_at = null;
        $user->save();

        return back();
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['code' => ['required', 'string']]);

        if ($user->hasTwoFactor() || ! $user->two_factor_secret || ! Totp::verify($user->two_factor_secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not correct. Check the clock on your phone and try again.']);
        }

        $codes = $this->newRecoveryCodes($user);
        $user->two_factor_confirmed_at = now();
        $user->save();

        ActivityLog::record('two_factor.enabled', 'Turned on two-factor authentication', $user);

        return back()->with('recovery_codes', $codes)->with('success', 'Two-factor authentication is on. Save your recovery codes now.');
    }

    public function regenerate(Request $request): RedirectResponse
    {
        $user = $this->confirmedPassword($request);
        abort_unless($user->hasTwoFactor(), 403);

        $codes = $this->newRecoveryCodes($user);
        $user->save();
        ActivityLog::record('two_factor.codes', 'Made new two-factor recovery codes', $user);

        return back()->with('recovery_codes', $codes)->with('success', 'New recovery codes made. The old ones no longer work.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $this->confirmedPassword($request);

        if ($user->isSuperadmin() && Settings::bool('require_2fa_superadmin')) {
            return back()->with('error', 'Two-factor authentication is required for Superadmins. Turn off the requirement in Settings first.');
        }

        $this->clear($user);
        ActivityLog::record('two_factor.disabled', 'Turned off two-factor authentication', $user);

        return back()->with('success', 'Two-factor authentication is off.');
    }

    /** Superadmin: a person lost their phone and recovery codes. */
    public function reset(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isSuperadmin() && ! $request->user()->isSuperadmin(), 403);

        $this->clear($user);
        ActivityLog::record('two_factor.reset', "Turned off two-factor authentication for {$user->username}", $user);

        return back()->with('success', "Two-factor authentication turned off for {$user->username}.");
    }

    public static function clear(User $user): void
    {
        $user->two_factor_secret = null;
        $user->two_factor_recovery_codes = null;
        $user->two_factor_confirmed_at = null;
        $user->save();
    }

    private function confirmedPassword(Request $request): User
    {
        $data = $request->validate(['current_password' => ['required', 'string']]);
        $user = $request->user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'That password is not correct.']);
        }

        return $user;
    }

    /** @return list<string> the plain codes, shown once; only hashes are stored */
    private function newRecoveryCodes(User $user): array
    {
        $codes = collect(range(1, 8))->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))->all();
        $user->two_factor_recovery_codes = json_encode(array_map(fn ($c) => Hash::make($c), $codes));

        return $codes;
    }
}
