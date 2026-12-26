<?php

namespace App\Support;

use App\Models\User;

/**
 * Accent color and font style chosen in Settings > Branding & General. Rendered as CSS variables in the page head:
 * the app's buttons and links use the "indigo" scale (mapped to the accent), and text uses --font-sans / --font-display.
 * Fonts are bundled with the app (no external font service).
 */
final class Appearance
{
    public const DEFAULT_ACCENT = '#111111';

    public const PRESETS = [
        ['name' => 'Black', 'hex' => '#111111'],
        ['name' => 'Indigo', 'hex' => '#4f46e5'],
        ['name' => 'Blue', 'hex' => '#2563eb'],
        ['name' => 'Emerald', 'hex' => '#047857'],
        ['name' => 'Rose', 'hex' => '#be123c'],
        ['name' => 'Orange', 'hex' => '#c2410c'],
    ];

    private const FALLBACK = "ui-sans-serif, system-ui, sans-serif, 'Apple Color Emoji', 'Segoe UI Emoji'";

    public const FONTS = [
        'default' => ['label' => 'Plus Jakarta Sans + Outfit (default)', 'sans' => 'Plus Jakarta Sans', 'display' => 'Outfit'],
        'inter' => ['label' => 'Inter', 'sans' => 'Inter', 'display' => 'Inter'],
        'dm-sans' => ['label' => 'DM Sans', 'sans' => 'DM Sans', 'display' => 'DM Sans'],
        'poppins' => ['label' => 'Poppins', 'sans' => 'Poppins', 'display' => 'Poppins'],
        'elegant' => ['label' => 'Inter + Lora (serif headings)', 'sans' => 'Inter', 'display' => 'Lora'],
    ];

    public static function accent(): string
    {
        $value = (string) Settings::get('accent_color');

        return preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : self::DEFAULT_ACCENT;
    }

    public static function fontKey(): string
    {
        $key = (string) Settings::get('font_style');

        return isset(self::FONTS[$key]) ? $key : 'default';
    }

    /** WCAG relative luminance, 0 (black) to 1 (white). */
    public static function luminance(string $hex): float
    {
        [$r, $g, $b] = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, self::rgb($hex));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{int,int,int} */
    private static function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }

    /** Mix a color toward white (positive) or black (negative) by $amount, 0 to 1. */
    private static function mix(string $hex, string $toward, float $amount): string
    {
        $from = self::rgb($hex);
        $to = self::rgb($toward);

        return sprintf('#%02x%02x%02x', ...array_map(fn ($a, $b) => (int) round($a + ($b - $a) * $amount), $from, $to));
    }

    /** CSS for the page head; empty when everything is still the default. */
    public static function css(?User $user = null): string
    {
        try {
            $userPrefs = $user?->appearanceSettings();
            $userAccent = $userPrefs['accent'] ?? null;
            $accent = $userAccent ?: self::accent();
            $font = self::FONTS[self::fontKey()];
        } catch (\Throwable) {
            return '';
        }

        $css = '';

        if ($userAccent || $accent !== self::DEFAULT_ACCENT) {
            $css .= sprintf(
                '--color-indigo-50:%s;--color-indigo-400:%s;--color-indigo-500:%s;--color-indigo-600:%s;--color-indigo-700:%s;',
                self::mix($accent, '#ffffff', 0.92),
                self::mix($accent, '#ffffff', 0.2),
                $accent,
                self::mix($accent, '#000000', 0.14),
                self::mix($accent, '#000000', 0.25),
            );
        }

        if ($userPrefs) {
            $headerOpacity = $userPrefs['header_opacity'];
            $sidebarOpacity = $userPrefs['sidebar_opacity'];
            $cardOpacity = $userPrefs['card_opacity'];
            $menuOpacity = max($cardOpacity, 78);
            $glass = $userPrefs['glass'];
            $css .= sprintf(
                '--header-opacity:%d%%;--sidebar-opacity:%d%%;--card-opacity:%d%%;--menu-opacity:%d%%;--header-blur:%s;--sidebar-blur:%s;--card-blur:%s;',
                $headerOpacity,
                $sidebarOpacity,
                $cardOpacity,
                $menuOpacity,
                $glass && $headerOpacity < 100 ? '14px' : '0px',
                $glass && $sidebarOpacity < 100 ? '14px' : '0px',
                $glass && $cardOpacity < 100 ? '14px' : '0px',
            );
        }

        if (self::fontKey() !== 'default') {
            $css .= sprintf("--font-sans:'%s',%s;--font-display:'%s',%s;", $font['sans'], self::FALLBACK, $font['display'], self::FALLBACK);
        }

        return $css === '' ? '' : ':root{'.$css.'}';
    }
}
