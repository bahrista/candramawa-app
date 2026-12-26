<?php

namespace App\Support;

use Closure;
use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Str;

/**
 * Text written in the editor (brief, knowledge base, product description and benefits) is stored as HTML.
 * Everything that comes in is cleaned here first, so only a short list of tags survives and images can only
 * be the ones uploaded through the editor.
 */
final class RichText
{
    public const IMAGE_PREFIX = '/editor-images/';

    private const TAGS = 'p[style],br,strong,em,u,s,span[style],mark[style],h2[style],h3[style],h4[style],ul,ol,li,blockquote,hr,a[href],img[src|alt],table,thead,tbody,tr,th[colspan|rowspan|style],td[colspan|rowspan|style]';

    private static ?HTMLPurifier $purifier = null;

    /** The cleaned HTML, or null when nothing readable is left (an empty editor sends "<p></p>"). */
    public static function clean(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $clean = trim(self::purifier()->purify($html));

        // Images must be our own uploads: a path under /editor-images/ and nothing else.
        $clean = preg_replace_callback('~<img\b[^>]*>~i', function (array $m): string {
            return preg_match('~\ssrc="'.preg_quote(self::IMAGE_PREFIX, '~').'[A-Za-z0-9._-]+"~', $m[0]) ? $m[0] : '';
        }, $clean) ?? '';

        $hasImage = str_contains($clean, '<img');

        return self::text($clean) === '' && ! $hasImage && ! str_contains($clean, '<hr') && ! str_contains($clean, '<table') ? null : $clean;
    }

    /** HTML for the editor and for showing: old plain-text entries become paragraphs. */
    public static function toEditable(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        if (preg_match('~^\s*<(p|h2|h3|h4|ul|ol|blockquote|hr|img|table)\b~i', $value)) {
            return self::clean($value);
        }

        $paragraphs = preg_split('/\R{2,}/', trim($value)) ?: [];

        return implode('', array_map(fn (string $p) => '<p>'.str_replace(["\r\n", "\n", "\r"], '<br>', e(trim($p))).'</p>', $paragraphs));
    }

    /** The readable text, with a line break between blocks. */
    public static function text(?string $html): string
    {
        if ($html === null) {
            return '';
        }

        $spaced = preg_replace('~</(p|h2|h3|h4|li|blockquote|tr|td|th)>|<br\s*/?>~i', "\n", $html) ?? $html;

        return trim(html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** One line of plain text for lists. */
    public static function excerpt(?string $value, int $limit = 160): string
    {
        $text = self::text(self::toEditable($value));

        return Str::limit(trim((string) preg_replace('/\s+/', ' ', $text)), $limit);
    }

    /** Validation rule: the readable text may not be longer than $max characters. */
    public static function maxLength(int $max): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($max): void {
            if (is_string($value) && mb_strlen(self::text($value)) > $max) {
                $fail("The :attribute may not be longer than {$max} characters.");
            }
        };
    }

    private static function purifier(): HTMLPurifier
    {
        if (self::$purifier === null) {
            $dir = storage_path('framework/cache/purifier');
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            $config = HTMLPurifier_Config::createDefault();
            $config->set('Cache.SerializerPath', $dir);
            $config->set('HTML.Allowed', self::TAGS);
            $config->set('CSS.AllowedProperties', ['text-align', 'color', 'background-color']);
            $config->set('URI.AllowedSchemes', ['http' => true, 'https' => true, 'mailto' => true]);
            $config->set('HTML.TargetBlank', true);
            $config->set('HTML.Nofollow', true);
            $config->set('AutoFormat.RemoveEmpty', false);
            $config->set('HTML.DefinitionID', 'candramawa-richtext');
            $config->set('HTML.DefinitionRev', 2);

            if ($def = $config->maybeGetRawHTMLDefinition()) {
                $def->addElement('mark', 'Inline', 'Inline', 'Common');
            }

            self::$purifier = new HTMLPurifier($config);
        }

        return self::$purifier;
    }
}
