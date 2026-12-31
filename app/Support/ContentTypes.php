<?php

namespace App\Support;

/** Reads config/content_types.php: platforms (parents) with their content types (children). */
final class ContentTypes
{
    /** @return array<string, array<string, mixed>> every content type, keyed by its key, in config order */
    public static function all(): array
    {
        $all = [];

        foreach (config('content_types.platforms') as $platformKey => $platform) {
            foreach ($platform['types'] as $key => $type) {
                [$min, $max] = $type['media'];

                $all[$key] = [
                    'key' => $key,
                    'label' => $type['label'],
                    'full_label' => ($platform['prefix'] ?? true) ? $platform['label'].' '.$type['label'] : $type['label'],
                    'platform' => $platformKey,
                    'platform_label' => $platform['label'],
                    'category' => $type['category'] ?? ($platformKey === 'other' ? 'other' : 'social'),
                    'icon' => $type['icon'],
                    'preview' => $type['preview'],
                    'min_media' => $min,
                    'max_media' => $max,
                    'multiple' => $max > 1,
                    'caption_required' => $type['caption']['required'],
                    'caption_limit' => $type['caption']['limit'],
                    'has_text' => (bool) ($type['text'] ?? true),
                    'thread_max' => (int) ($type['thread'] ?? 0),
                    'variants_max' => (int) ($type['variants'] ?? 0),
                ];
            }
        }

        // Types added by a Superadmin (Settings > Content Types) go under "Other".
        foreach (self::custom() as $c) {
            $all[$c->key()] = [
                'key' => $c->key(),
                'label' => $c->label,
                'full_label' => $c->label,
                'platform' => 'other',
                'platform_label' => config('content_types.platforms.other.label', 'Other'),
                'category' => 'other',
                'icon' => $c->has_text ? 'text' : 'flyer',
                'preview' => $c->has_text ? 'text' : 'document',
                'min_media' => 0,
                'max_media' => (int) $c->max_media,
                'multiple' => $c->max_media > 1,
                'caption_required' => false,
                'caption_limit' => 5000,
                'has_text' => (bool) $c->has_text,
                'thread_max' => 0,
                'variants_max' => 0,
            ];
        }

        return $all;
    }

    /** @return \Illuminate\Support\Collection<int, \App\Models\CustomContentType> */
    private static function custom()
    {
        static $cache = null;
        if (app()->runningUnitTests() || $cache === null) {
            try {
                $cache = \Illuminate\Support\Facades\Schema::hasTable('custom_content_types')
                    ? \App\Models\CustomContentType::query()->orderBy('id')->get() : collect();
            } catch (\Throwable) {
                $cache = collect();
            }
        }

        return $cache;
    }

    /** @return list<array{key: string, label: string, types: list<array<string, mixed>>}> */
    public static function tree(?string $category = null): array
    {
        $tree = [];

        foreach (self::all() as $type) {
            if ($category !== null && ($type['category'] ?? 'social') !== $category) {
                continue;
            }

            $groupKey = $category === 'flyer_banner' ? 'flyer_banner' : $type['platform'];
            $groupLabel = $category === 'flyer_banner' ? 'Flyer & Banner' : $type['platform_label'];

            $tree[$groupKey] ??= ['key' => $groupKey, 'label' => $groupLabel, 'types' => []];
            $tree[$groupKey]['types'][] = $type;
        }

        return array_values($tree);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    /** @return array<string, mixed>|null */
    public static function find(?string $key): ?array
    {
        return $key === null ? null : (self::all()[$key] ?? null);
    }

    public static function label(string $key): string
    {
        return self::find($key)['full_label'] ?? $key;
    }

    /** Keeps only known keys, in the order of the config (a stable order for the UI and reports). */
    public static function order(array $keys): array
    {
        return array_values(array_filter(self::keys(), fn ($k) => in_array($k, $keys, true)));
    }
}
