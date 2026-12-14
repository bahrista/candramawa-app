<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use App\Support\Settings;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SettingsController extends Controller
{
    /** /settings opens the first tab this person is allowed to use. */
    public function index(Request $request): RedirectResponse
    {
        $user = $request->user();

        $target = match (true) {
            $user->hasPermission('settings.manage') => '/settings/general',
            $user->hasPermission('users.manage') => '/users',
            $user->hasPermission('activity.view') => '/settings/activity',
            $user->isSuperadmin() => '/settings/roles',
            default => abort(403),
        };

        return redirect($target);
    }

    public function general(): Response
    {
        return Inertia::render('Settings/General', [
            'settings' => [
                'app_name' => Settings::get('app_name', config('app.name')),
                'timezone' => Settings::get('timezone', config('content.timezone')),
                'allow_registration' => Settings::bool('allow_registration'),
            ],
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'allow_registration' => ['required', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        Settings::set('app_name', $data['app_name']);
        Settings::set('timezone', $data['timezone']);
        Settings::set('allow_registration', $data['allow_registration'] ? '1' : '0');

        $old = Settings::get('logo_path');
        if ($request->hasFile('logo')) {
            Settings::set('logo_path', $request->file('logo')->store('branding', 'local'));
        } elseif ($request->boolean('remove_logo')) {
            Settings::set('logo_path', null);
        }
        if ($old && $old !== Settings::get('logo_path')) {
            Storage::disk('local')->delete($old);
        }

        ActivityLog::record('settings.updated', 'Updated general settings');

        return back()->with('success', 'General settings saved.');
    }

    /** The logo is shown on the login page too, so this route is public. */
    public function logo(): BinaryFileResponse
    {
        $path = Settings::get('logo_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=86400']);
    }

    public function email(): Response
    {
        return Inertia::render('Settings/Email', [
            'settings' => [
                'mail_host' => Settings::get('mail_host', ''),
                'mail_port' => Settings::get('mail_port', '587'),
                'mail_username' => Settings::get('mail_username', ''),
                'mail_encryption' => Settings::get('mail_encryption'),
                'mail_from_address' => Settings::get('mail_from_address', ''),
                'mail_from_name' => Settings::get('mail_from_name', ''),
            ],
            'has_password' => Settings::has('mail_password'),
        ]);
    }

    public function updateEmail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_host' => ['nullable', 'string', 'max:255'],
            'mail_port' => ['nullable', 'integer', 'between:1,65535'],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ]);

        foreach (['mail_host', 'mail_port', 'mail_username', 'mail_encryption', 'mail_from_address', 'mail_from_name'] as $key) {
            Settings::set($key, isset($data[$key]) ? (string) $data[$key] : null);
        }
        // A blank password keeps the saved one.
        if (filled($data['mail_password'] ?? null)) {
            Settings::set('mail_password', $data['mail_password']);
        }

        ActivityLog::record('settings.updated', 'Updated email settings');

        return back()->with('success', 'Email settings saved.');
    }

    public function testEmail(Request $request): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', 'email']]);

        try {
            Mail::raw('This is a test email from '.config('app.name').'. Your email settings work.', function ($m) use ($data) {
                $m->to($data['to'])->subject('Test email from '.config('app.name'));
            });
        } catch (\Throwable $e) {
            return back()->withErrors(['to' => 'Could not send: '.$e->getMessage()]);
        }

        return back()->with('success', "Test email sent to {$data['to']}.");
    }
}
