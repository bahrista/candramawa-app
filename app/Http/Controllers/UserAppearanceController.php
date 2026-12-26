<?php

namespace App\Http\Controllers;

use App\Support\Appearance;
use App\Support\Media;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserAppearanceController extends Controller
{
    public const BG_PRESETS = ['aurora', 'sunset', 'ocean', 'emerald', 'midnight', 'mesh'];

    public function show(Request $request): Response
    {
        return Inertia::render('Profile/Appearance', [
            'appearance' => $request->user()->appearanceSettings(),
            'appAccent' => Appearance::accent(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(['dark', 'light', 'system'])],
            'accent' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bg_type' => ['required', Rule::in(['none', 'preset', 'image'])],
            'bg_preset' => ['nullable', Rule::in(self::BG_PRESETS)],
            'bg_overlay' => ['required', 'integer', 'min:0', 'max:90'],
            'bg_blur' => ['required', 'integer', 'min:0', 'max:20'],
            'glass' => ['boolean'],
            'header_opacity' => ['nullable', 'integer', 'min:10', 'max:100'],
            'sidebar_opacity' => ['nullable', 'integer', 'min:10', 'max:100'],
            'card_opacity' => ['nullable', 'integer', 'min:10', 'max:100'],
        ]);

        $user = $request->user();
        $bgType = $data['bg_type'];
        if ($bgType === 'image' && ! $user->background_path) {
            $bgType = 'none';
        }
        $bgPreset = $data['bg_preset'] ?? null;
        if ($bgType === 'preset' && ! $bgPreset) {
            $bgPreset = 'aurora';
        }

        $user->appearance = [
            'theme' => $data['theme'],
            'accent' => filled($data['accent'] ?? null) ? strtolower($data['accent']) : null,
            'bg_type' => $bgType,
            'bg_preset' => $bgPreset,
            'bg_overlay' => (int) $data['bg_overlay'],
            'bg_blur' => (int) $data['bg_blur'],
            'glass' => (bool) ($data['glass'] ?? false),
            'header_opacity' => (int) ($data['header_opacity'] ?? 100),
            'sidebar_opacity' => (int) ($data['sidebar_opacity'] ?? 100),
            'card_opacity' => (int) ($data['card_opacity'] ?? 100),
        ];
        $user->save();

        return back()->with('success', 'Appearance updated.');
    }

    public function storeBackground(Request $request): RedirectResponse
    {
        $request->validate([
            'background' => [
                'required',
                File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(5120)
                    ->dimensions(Rule::dimensions()->maxWidth(6000)->maxHeight(6000)),
            ],
        ], [
            'background.max' => 'The background image may not be larger than 5 MB.',
        ]);

        $user = $request->user();
        $old = $user->background_path;

        $path = $request->file('background')->store('user-backgrounds', Media::DISK);
        $user->background_path = $path;
        $user->appearance = array_merge($user->appearance ?? [], ['bg_type' => 'image']);
        $user->save();

        if ($old && $old !== $path && Media::disk()->exists($old)) {
            Media::disk()->delete($old);
        }

        return back()->with('success', 'Background image updated.');
    }

    public function destroyBackground(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->background_path) {
            if (Media::disk()->exists($user->background_path)) {
                Media::disk()->delete($user->background_path);
            }
            $user->background_path = null;
        }

        $appearance = is_array($user->appearance) ? $user->appearance : [];
        if (($appearance['bg_type'] ?? null) === 'image') {
            $appearance['bg_type'] = 'none';
            $user->appearance = $appearance;
        }
        $user->save();

        return back()->with('success', 'Background image removed.');
    }

    public function reset(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->background_path && Media::disk()->exists($user->background_path)) {
            Media::disk()->delete($user->background_path);
        }

        $user->background_path = null;
        $user->appearance = null;
        $user->save();

        return back()->with('success', 'Appearance reset to default.');
    }

    public function background(Request $request): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->background_path && Media::disk()->exists($user->background_path), 404);

        return Media::response($user->background_path, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
