<?php

namespace App\Http\Middleware;

use App\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** When the setting is on, a Superadmin without two-factor authentication may only open Profile (to set it up) and log out. */
class RequireTwoFactorForSuperadmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isSuperadmin() && ! $user->hasTwoFactor() && Settings::bool('require_2fa_superadmin')
            && ! $request->routeIs('profile.*', 'logout', 'avatars.show', 'branding.logo')) {
            return redirect()->route('profile.show')
                ->with('error', 'Two-factor authentication is required for Superadmins. Turn it on below to continue.');
        }

        return $next($request);
    }
}
