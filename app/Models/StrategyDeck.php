<?php

namespace App\Models;

use App\Support\RichText;
use App\Support\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

#[Fillable([
    'brand_id', 'title', 'subtitle', 'status', 'theme_color', 'period_type', 'period_start', 'period_end', 'sections',
])]
class StrategyDeck extends Model
{
    use HasFactory;

    public const STATUSES = [
        'draft' => 'Draft',
        'final' => 'Final',
        'archived' => 'Archived',
    ];

    public const PERIOD_TYPES = [
        'yearly' => 'Yearly',
        'monthly' => 'Monthly',
        'daily' => 'Daily',
        'custom' => 'Custom Date',
    ];

    public const LAYOUTS = ['single', 'two_col', 'three_col'];

    public const CALENDAR_MODES = ['yearly', 'monthly', 'daily', 'custom'];

    public const WIDGET_TYPES = [
        'title',
        'text',
        'table',
        'image',
        'embed',
        'content_idea',
        'knowledge_base',
        'product_service',
        'content_pillar',
        'kpi',
        'calendar_plan',
        'checklist',
        'matrix',
        'allocation',
        'callout',
        'link_card',
        'divider',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('brand_not_deleted', fn (Builder $q) => $q->whereIn($q->qualifyColumn('brand_id'), Brand::query()->select('id')));
    }

    protected function casts(): array
    {
        return [
            'sections' => 'array',
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperadmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhereIn('brand_id', Brand::query()->visibleTo($user)->select('id')));
    }

    public function scopeInWorkspace(Builder $query): Builder
    {
        $ids = Workspace::brandIds();

        return $ids === null ? $query : $query->whereIn($query->getModel()->getTable().'.brand_id', $ids);
    }

    /** Optional starter section templates built strictly from the widget schema. New decks start at 0 sections. */
    public static function starterTemplates(): array
    {
        $w = fn (string $id, string $type, array $data, int $col = 0): array => [
            'id' => $id,
            'type' => $type,
            'col' => $col,
            'data' => $data,
        ];

        return [
            [
                'id' => 'tpl_brand',
                'title' => 'Tentang Brand',
                'subtitle' => 'Profil singkat, karakter, dan nilai utama brand',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_brand_kb', 'knowledge_base', ['knowledge_ids' => [], 'drafts' => []]),
                    $w('w_brand_txt', 'text', ['html' => '']),
                ],
            ],
            [
                'id' => 'tpl_campaign',
                'title' => 'Tentang Campaign',
                'subtitle' => 'Tujuan utama, big idea, dan pesan campaign',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_camp_call', 'callout', ['label' => 'Big Idea / Tagline', 'text' => '', 'tone' => 'accent']),
                    $w('w_camp_txt', 'text', ['html' => '']),
                ],
            ],
            [
                'id' => 'tpl_product',
                'title' => 'Tentang Product',
                'subtitle' => 'Produk atau layanan yang menjadi fokus strategi',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_prod_list', 'product_service', ['product_ids' => [], 'drafts' => []]),
                    $w('w_prod_txt', 'text', ['html' => '']),
                ],
            ],
            [
                'id' => 'tpl_stp',
                'title' => 'Segmenting - Targeting - Positioning',
                'subtitle' => 'Peta audiens, target utama, dan posisi brand',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_stp_mtx', 'matrix', [
                        'preset' => 'stp',
                        'cells' => [
                            ['title' => 'Segmenting', 'body' => ''],
                            ['title' => 'Targeting', 'body' => ''],
                            ['title' => 'Positioning', 'body' => ''],
                        ],
                    ]),
                ],
            ],
            [
                'id' => 'tpl_channel',
                'title' => 'Channel',
                'subtitle' => 'Distribusi platform, format konten, dan frekuensi tayang',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_ch_tbl', 'table', [
                        'headers' => ['Platform', 'Role', 'Format', 'Frekuensi', 'Budget / Share'],
                        'rows' => [['Instagram', 'Awareness', 'Reels & Carousel', '5x / minggu', '50%']],
                    ]),
                    $w('w_ch_alloc', 'allocation', ['title' => 'Porsi Distribusi Channel', 'items' => []]),
                ],
            ],
            [
                'id' => 'tpl_pillar',
                'title' => 'Content Pilar',
                'subtitle' => 'Pilar topik konten dan porsi distribusinya',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_pil_main', 'content_pillar', ['items' => []]),
                ],
            ],
            [
                'id' => 'tpl_idea',
                'title' => 'Creative Idea',
                'subtitle' => 'Konsep kreatif dari bank ide atau ide khusus campaign',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_idea_main', 'content_idea', ['idea_ids' => [], 'content_plan_ids' => [], 'drafts' => []]),
                ],
            ],
            [
                'id' => 'tpl_calendar',
                'title' => 'Calendar Plan',
                'subtitle' => 'Jadwal eksekusi tahunan, bulanan, harian, atau custom date',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_cal_main', 'calendar_plan', ['mode' => 'monthly', 'start_date' => '', 'end_date' => '', 'items' => []]),
                ],
            ],
            [
                'id' => 'tpl_req',
                'title' => 'Requirement',
                'subtitle' => 'Kebutuhan produksi, aset, tools, dan PIC',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_req_main', 'checklist', ['items' => []]),
                ],
            ],
            [
                'id' => 'tpl_kpi',
                'title' => 'KPI',
                'subtitle' => 'Indikator keberhasilan dan target terukur tiap channel',
                'layout' => 'single',
                'enabled' => true,
                'widgets' => [
                    $w('w_kpi_main', 'kpi', ['items' => []]),
                ],
            ],
        ];
    }

    /** @return list<array<string, mixed>> */
    public static function sanitizeSections(array $sections): array
    {
        $clean = [];
        $str = fn (mixed $v, int $max = 500): string => Str::limit(trim(is_scalar($v) ? (string) $v : ''), $max, '');
        $ymd = fn (mixed $v): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($v ?? '')) ? (string) $v : '';

        foreach ($sections as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            if (! isset($raw['widgets']) && isset($raw['type'])) {
                $raw = self::convertLegacySection($raw);
            }

            $id = $str($raw['id'] ?? '', 64) ?: 'sec_'.Str::random(8);
            $title = $str($raw['title'] ?? 'Untitled Section', 150) ?: 'Untitled Section';
            $subtitle = $str($raw['subtitle'] ?? '', 255);
            $layout = in_array($raw['layout'] ?? null, self::LAYOUTS, true) ? $raw['layout'] : 'single';
            $enabled = (bool) ($raw['enabled'] ?? true);

            $widgets = [];
            foreach ((array) ($raw['widgets'] ?? []) as $rawWidget) {
                if (! is_array($rawWidget)) {
                    continue;
                }
                $wType = is_string($rawWidget['type'] ?? null) && in_array($rawWidget['type'], self::WIDGET_TYPES, true)
                    ? $rawWidget['type']
                    : 'text';
                $wId = $str($rawWidget['id'] ?? '', 64) ?: 'w_'.Str::random(8);
                $col = max(0, min(2, (int) ($rawWidget['col'] ?? 0)));
                $d = is_array($rawWidget['data'] ?? null) ? $rawWidget['data'] : [];

                $data = self::sanitizeWidgetData($wType, $d, $str, $ymd);

                $widgets[] = [
                    'id' => $wId,
                    'type' => $wType,
                    'col' => $col,
                    'data' => $data,
                ];
            }

            $clean[] = [
                'id' => $id,
                'title' => $title,
                'subtitle' => $subtitle,
                'layout' => $layout,
                'enabled' => $enabled,
                'widgets' => $widgets,
            ];
        }

        return $clean;
    }

    private static function sanitizeWidgetData(string $type, array $d, callable $str, callable $ymd): array
    {
        $intIds = fn (mixed $arr): array => collect(is_array($arr) ? $arr : [])
            ->filter(fn ($v) => is_numeric($v) && (int) $v > 0)
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->take(50)
            ->values()
            ->all();

        return match ($type) {
            'title' => [
                'level' => in_array($d['level'] ?? null, ['h1', 'h2', 'h3', 'h4', 'h5'], true) ? $d['level'] : 'h2',
                'text' => $str($d['text'] ?? '', 300),
                'align' => in_array($d['align'] ?? null, ['left', 'center', 'right'], true) ? $d['align'] : 'left',
            ],
            'text' => [
                'html' => RichText::clean(is_string($d['html'] ?? null) ? $d['html'] : null) ?? '',
            ],
            'table' => [
                'headers' => collect(is_array($d['headers'] ?? null) ? $d['headers'] : ['Column 1', 'Column 2'])
                    ->take(12)->map(fn ($h) => $str($h, 120))->values()->all(),
                'rows' => collect(is_array($d['rows'] ?? null) ? $d['rows'] : [])
                    ->filter(fn ($r) => is_array($r))
                    ->take(60)
                    ->map(fn (array $row) => collect($row)->take(12)->map(fn ($cell) => $str($cell, 500))->values()->all())
                    ->values()
                    ->all(),
            ],
            'image' => [
                'url' => self::safeImageUrl($str($d['url'] ?? '', 500)),
                'caption' => $str($d['caption'] ?? '', 300),
                'aspect' => in_array($d['aspect'] ?? null, ['auto', 'wide', 'square'], true) ? $d['aspect'] : 'auto',
            ],
            'embed' => [
                'url' => self::safeHttpUrl($str($d['url'] ?? '', 500)),
                'title' => $str($d['title'] ?? '', 200),
                'notes' => $str($d['notes'] ?? '', 500),
            ],
            'callout' => [
                'label' => $str($d['label'] ?? '', 100),
                'text' => $str($d['text'] ?? '', 2000),
                'tone' => in_array($d['tone'] ?? null, ['accent', 'info', 'success', 'warning'], true) ? $d['tone'] : 'accent',
            ],
            'link_card' => [
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(20)
                    ->map(fn (array $i) => [
                        'title' => $str($i['title'] ?? '', 150),
                        'url' => self::safeHttpUrl($str($i['url'] ?? '', 500)),
                        'description' => $str($i['description'] ?? '', 300),
                    ])->values()->all(),
            ],
            'divider' => [
                'style' => in_array($d['style'] ?? null, ['line', 'space'], true) ? $d['style'] : 'line',
            ],
            'content_idea' => [
                'idea_ids' => $intIds($d['idea_ids'] ?? []),
                'content_plan_ids' => $intIds($d['content_plan_ids'] ?? []),
                'drafts' => collect(is_array($d['drafts'] ?? null) ? $d['drafts'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(30)
                    ->map(fn (array $i) => [
                        'title' => $str($i['title'] ?? '', 200),
                        'format' => $str($i['format'] ?? '', 120),
                        'angle' => $str($i['angle'] ?? '', 300),
                        'brief' => RichText::clean(is_string($i['brief'] ?? null) ? $i['brief'] : null) ?? '',
                        'synced_idea_id' => is_numeric($i['synced_idea_id'] ?? null) ? (int) $i['synced_idea_id'] : null,
                    ])->values()->all(),
            ],
            'knowledge_base' => [
                'knowledge_ids' => $intIds($d['knowledge_ids'] ?? []),
                'drafts' => collect(is_array($d['drafts'] ?? null) ? $d['drafts'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(20)
                    ->map(fn (array $i) => [
                        'title' => $str($i['title'] ?? '', 255),
                        'category' => $str($i['category'] ?? '', 100),
                        'content' => RichText::clean(is_string($i['content'] ?? null) ? $i['content'] : null) ?? '',
                        'synced_id' => is_numeric($i['synced_id'] ?? null) ? (int) $i['synced_id'] : null,
                    ])->values()->all(),
            ],
            'product_service' => [
                'product_ids' => $intIds($d['product_ids'] ?? []),
                'drafts' => collect(is_array($d['drafts'] ?? null) ? $d['drafts'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(30)
                    ->map(fn (array $i) => [
                        'name' => $str($i['name'] ?? '', 255),
                        'type' => in_array($i['type'] ?? null, ['product', 'service'], true) ? $i['type'] : 'product',
                        'price' => $str($i['price'] ?? '', 100),
                        'usp' => $str($i['usp'] ?? '', 500),
                        'description' => $str($i['description'] ?? '', 1500),
                        'synced_id' => is_numeric($i['synced_id'] ?? null) ? (int) $i['synced_id'] : null,
                    ])->values()->all(),
            ],
            'content_pillar' => [
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(30)
                    ->map(fn (array $i) => [
                        'pillar_id' => is_numeric($i['pillar_id'] ?? null) ? (int) $i['pillar_id'] : null,
                        'name' => $str($i['name'] ?? '', 100),
                        'percentage' => max(0, min(100, (int) ($i['percentage'] ?? 0))),
                        'description' => $str($i['description'] ?? '', 255),
                        'sample_topics' => $str($i['sample_topics'] ?? '', 1000),
                    ])->values()->all(),
            ],
            'kpi' => [
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(40)
                    ->map(fn (array $i) => [
                        'channel' => $str($i['channel'] ?? '', 120),
                        'metric' => $str($i['metric'] ?? '', 150),
                        'baseline' => $str($i['baseline'] ?? '', 80),
                        'target' => $str($i['target'] ?? '', 80),
                        'unit' => $str($i['unit'] ?? '', 60),
                        'period' => $str($i['period'] ?? '', 80),
                        'notes' => $str($i['notes'] ?? '', 500),
                    ])->values()->all(),
            ],
            'calendar_plan' => [
                'mode' => in_array($d['mode'] ?? null, self::CALENDAR_MODES, true) ? $d['mode'] : 'monthly',
                'start_date' => $ymd($d['start_date'] ?? ''),
                'end_date' => $ymd($d['end_date'] ?? ''),
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(60)
                    ->map(fn (array $i) => [
                        'period_label' => $str($i['period_label'] ?? '', 120),
                        'date_start' => $ymd($i['date_start'] ?? ''),
                        'date_end' => $ymd($i['date_end'] ?? ''),
                        'theme' => $str($i['theme'] ?? '', 200),
                        'pillar' => $str($i['pillar'] ?? '', 120),
                        'channel' => $str($i['channel'] ?? '', 120),
                        'deliverable' => $str($i['deliverable'] ?? '', 250),
                        'notes' => $str($i['notes'] ?? '', 500),
                    ])->values()->all(),
            ],
            'checklist' => [
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(40)
                    ->map(fn (array $i) => [
                        'category' => $str($i['category'] ?? '', 100),
                        'item' => $str($i['item'] ?? '', 250),
                        'pic' => $str($i['pic'] ?? '', 120),
                        'status' => in_array($i['status'] ?? null, ['needed', 'in_progress', 'ready'], true) ? $i['status'] : 'needed',
                        'notes' => $str($i['notes'] ?? '', 500),
                    ])->values()->all(),
            ],
            'matrix' => [
                'preset' => in_array($d['preset'] ?? null, ['stp', 'swot', 'funnel', 'custom'], true) ? $d['preset'] : 'stp',
                'cells' => collect(is_array($d['cells'] ?? null) ? $d['cells'] : [])
                    ->filter(fn ($c) => is_array($c))
                    ->take(8)
                    ->map(fn (array $c) => [
                        'title' => $str($c['title'] ?? '', 120),
                        'body' => $str($c['body'] ?? '', 1500),
                    ])->values()->all(),
            ],
            'allocation' => [
                'title' => $str($d['title'] ?? '', 150),
                'items' => collect(is_array($d['items'] ?? null) ? $d['items'] : [])
                    ->filter(fn ($i) => is_array($i))
                    ->take(20)
                    ->map(fn (array $i) => [
                        'label' => $str($i['label'] ?? '', 120),
                        'percentage' => max(0, min(100, (int) ($i['percentage'] ?? 0))),
                        'notes' => $str($i['notes'] ?? '', 300),
                    ])->values()->all(),
            ],
            default => [],
        };
    }

    private static function safeHttpUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }

        return preg_match('#^https?://#i', $url) ? $url : '';
    }

    private static function safeImageUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, RichText::IMAGE_PREFIX) || preg_match('#^https?://#i', $url)) {
            return $url;
        }

        return '';
    }

    /** Convert legacy pre-widget section format so old records remain readable. */
    private static function convertLegacySection(array $raw): array
    {
        $type = $raw['type'] ?? 'custom';
        $d = is_array($raw['data'] ?? null) ? $raw['data'] : [];
        $widgets = [];
        $id = $raw['id'] ?? ('sec_'.Str::random(8));

        if (! empty($d['summary'])) {
            $widgets[] = ['id' => $id.'_txt', 'type' => 'text', 'col' => 0, 'data' => ['html' => $d['summary']]];
        }
        if ($type === 'pillar' && ! empty($d['items'])) {
            $widgets[] = ['id' => $id.'_pil', 'type' => 'content_pillar', 'col' => 0, 'data' => ['items' => $d['items']]];
        } elseif ($type === 'creative_idea') {
            $widgets[] = ['id' => $id.'_idea', 'type' => 'content_idea', 'col' => 0, 'data' => ['idea_ids' => $d['idea_ids'] ?? [], 'content_plan_ids' => [], 'drafts' => $d['custom_ideas'] ?? []]];
        } elseif ($type === 'calendar_plan') {
            $widgets[] = ['id' => $id.'_cal', 'type' => 'calendar_plan', 'col' => 0, 'data' => $d];
        } elseif ($type === 'requirement' && ! empty($d['items'])) {
            $widgets[] = ['id' => $id.'_req', 'type' => 'checklist', 'col' => 0, 'data' => ['items' => $d['items']]];
        } elseif ($type === 'kpi' && ! empty($d['items'])) {
            $widgets[] = ['id' => $id.'_kpi', 'type' => 'kpi', 'col' => 0, 'data' => ['items' => $d['items']]];
        } elseif ($type === 'custom' && ! empty($d['body'])) {
            $widgets[] = ['id' => $id.'_body', 'type' => 'text', 'col' => 0, 'data' => ['html' => $d['body']]];
        }

        return [
            'id' => $id,
            'title' => $raw['title'] ?? 'Section',
            'subtitle' => $raw['subtitle'] ?? '',
            'layout' => 'single',
            'enabled' => (bool) ($raw['enabled'] ?? true),
            'widgets' => $widgets,
        ];
    }
}
