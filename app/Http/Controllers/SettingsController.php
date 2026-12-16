<?php

namespace App\Http\Controllers;

use App\Support\ActivityLog;
use App\Support\Appearance;
use App\Support\Media;
use App\Support\Settings;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
                'require_2fa_superadmin' => Settings::bool('require_2fa_superadmin'),
                'accent_color' => Appearance::accent(),
                'font_style' => Appearance::fontKey(),
            ],
            'accent_presets' => Appearance::PRESETS,
            'fonts' => collect(Appearance::FONTS)->map(fn ($f, $k) => ['key' => $k, 'label' => $f['label'], 'sans' => $f['sans'], 'display' => $f['display']])->values(),
            'timezones' => DateTimeZone::listIdentifiers(),
        ]);
    }

    public function updateGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'timezone' => ['required', Rule::in(DateTimeZone::listIdentifiers())],
            'allow_registration' => ['required', 'boolean'],
            'require_2fa_superadmin' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024'],
            'remove_logo' => ['nullable', 'boolean'],
            'accent_color' => ['sometimes', 'required', 'regex:/^#[0-9a-fA-F]{6}$/', function ($attr, $value, $fail) {
                if (Appearance::luminance($value) > 0.5) {
                    $fail('This color is too light for white button text. Pick a darker one.');
                }
            }],
            'font_style' => ['sometimes', 'required', Rule::in(array_keys(Appearance::FONTS))],
        ]);

        if (isset($data['accent_color'])) {
            Settings::set('accent_color', strtolower($data['accent_color']) === Appearance::DEFAULT_ACCENT ? null : strtolower($data['accent_color']));
        }
        if (isset($data['font_style'])) {
            Settings::set('font_style', $data['font_style'] === 'default' ? null : $data['font_style']);
        }

        if (array_key_exists('require_2fa_superadmin', $data)) {
            // Turning it on while you have no authenticator yourself would lock you out
            if ($data['require_2fa_superadmin'] && ! $request->user()->hasTwoFactor()) {
                return back()->withErrors(['require_2fa_superadmin' => 'Turn on two-factor authentication on your own account first (Profile), then enable this.']);
            }
            Settings::set('require_2fa_superadmin', $data['require_2fa_superadmin'] ? '1' : '0');
        }

        Settings::set('app_name', $data['app_name']);
        Settings::set('timezone', $data['timezone']);
        Settings::set('allow_registration', $data['allow_registration'] ? '1' : '0');

        $old = Settings::get('logo_path');
        if ($request->hasFile('logo')) {
            Settings::set('logo_path', $request->file('logo')->store('branding', Media::DISK));
        } elseif ($request->boolean('remove_logo')) {
            Settings::set('logo_path', null);
        }
        if ($old && $old !== Settings::get('logo_path')) {
            Media::disk()->delete($old);
        }

        ActivityLog::record('settings.updated', 'Updated general settings');

        return back()->with('success', 'General settings saved.');
    }

    /** The logo is shown on the login page too, so this route is public. */
    public function logo(): StreamedResponse
    {
        $path = Settings::get('logo_path');
        abort_unless($path && Media::disk()->exists($path), 404);

        return Media::response($path, ['Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function media(): Response
    {
        return Inertia::render('Settings/Media', [
            'settings' => [
                'media_driver' => Settings::get('media_driver'),
                'media_max_mb' => (string) Media::maxMb(),
                'media_s3_key' => Settings::get('media_s3_key', ''),
                'media_s3_bucket' => Settings::get('media_s3_bucket', ''),
                'media_s3_region' => Settings::get('media_s3_region', ''),
                'media_s3_endpoint' => Settings::get('media_s3_endpoint', ''),
                'media_s3_path_style' => Settings::bool('media_s3_path_style'),
            ],
            'has_secret' => Settings::has('media_s3_secret'),
            'active' => Settings::mediaDisk() ? 's3' : 'local',
        ]);
    }

    public function updateMedia(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'media_driver' => ['required', Rule::in(['local', 's3'])],
            'media_max_mb' => ['required', 'integer', 'between:1,20'],
            'media_s3_key' => ['nullable', 'string', 'max:255'],
            'media_s3_secret' => ['nullable', 'string', 'max:255'],
            'media_s3_bucket' => ['nullable', 'string', 'max:255'],
            'media_s3_region' => ['nullable', 'string', 'max:60'],
            'media_s3_endpoint' => ['nullable', 'url', 'max:255'],
            'media_s3_path_style' => ['nullable', 'boolean'],
        ]);

        if ($data['media_driver'] === 's3') {
            $missing = [];
            foreach (['media_s3_key', 'media_s3_bucket'] as $field) {
                if (blank($data[$field] ?? null)) {
                    $missing[$field] = 'Required for S3 storage.';
                }
            }
            if (blank($data['media_s3_secret'] ?? null) && ! Settings::has('media_s3_secret')) {
                $missing['media_s3_secret'] = 'Required for S3 storage.';
            }
            if ($missing !== []) {
                throw ValidationException::withMessages($missing);
            }
        }

        foreach (['media_driver', 'media_max_mb', 'media_s3_key', 'media_s3_bucket', 'media_s3_region', 'media_s3_endpoint'] as $key) {
            Settings::set($key, isset($data[$key]) ? (string) $data[$key] : null);
        }
        Settings::set('media_s3_path_style', ! empty($data['media_s3_path_style']) ? '1' : '0');
        // A blank secret keeps the saved one.
        if (filled($data['media_s3_secret'] ?? null)) {
            Settings::set('media_s3_secret', $data['media_s3_secret']);
        }

        ActivityLog::record('settings.updated', 'Updated media storage settings ('.$data['media_driver'].')');

        return back()->with('success', 'Media storage settings saved.');
    }

    /** Writes, reads and deletes a small file on the saved storage settings. */
    public function testMedia(): RedirectResponse
    {
        $config = Settings::mediaDisk();
        if ($config === null) {
            return back()->with('success', 'Using the local folder: nothing to test.');
        }

        $path = 'media-test/'.Str::random(12).'.txt';

        try {
            $disk = Storage::build([...$config, 'throw' => true]);
            $disk->put($path, 'ok');
            $found = $disk->exists($path);
            $disk->delete($path);
        } catch (\Throwable $e) {
            return back()->withErrors(['test' => 'Connection failed: '.Str::limit($e->getMessage(), 200)]);
        }

        return $found
            ? back()->with('success', 'Connection works: a test file was written, read and deleted.')
            : back()->withErrors(['test' => 'The file was written but could not be read back.']);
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
