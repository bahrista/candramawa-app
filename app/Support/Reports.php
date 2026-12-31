<?php

namespace App\Support;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\ContentPlan;
use App\Models\ContentPlanPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Numbers for the Report and Team Performance pages. Everything is built from the content plans the person
 * may see (and, for team performance, only brands they manage), narrowed by brand and publish date.
 * Times are stored in UTC and months are counted in the display time zone.
 */
final class Reports
{
    /** @param array{brand: ?int, agency?: ?int, from: ?string, to: ?string} $filters */
    public static function plans(User $user, array $filters, bool $managedOnly = false): Collection
    {
        return ContentPlan::query()
            ->visibleTo($user)
            ->inWorkspace()
            ->when($managedOnly && ! $user->isSuperadmin(), fn ($q) => $q->whereIn('brand_id', Brand::query()->creatableBy($user)->select('id')))
            ->when($filters['agency'] ?? null, fn ($q, $id) => $q->whereIn('brand_id', Brand::withTrashed()->select('id')->where('agency_id', $id)))
            ->when($filters['brand'], fn ($q, $id) => $q->where('brand_id', $id))
            ->when($filters['from'], fn ($q, $d) => $q->where('publish_at', '>=', LocalTime::startOfDay($d)->utc()))
            ->when($filters['to'], fn ($q, $d) => $q->where('publish_at', '<=', LocalTime::endOfDay($d)->utc()))
            ->withCount('revisions')
            ->get();
    }

    private static function avg(Collection $values, int $decimals = 1): ?float
    {
        return $values->isEmpty() ? null : round($values->avg(), $decimals);
    }

    private static function pct(int $part, int $whole): ?int
    {
        return $whole === 0 ? null : (int) round($part / $whole * 100);
    }

    /** Fraction of days between two moments. */
    private static function days($from, $to): float
    {
        return $from->diffInSeconds($to, false) / 86400;
    }

    /** Reviewed = the plan was sent to review at least once. */
    private static function reviewStats(Collection $plans): array
    {
        $reviewed = $plans->filter(fn (ContentPlan $p) => $p->review_submitted_at !== null);
        $revised = $reviewed->filter(fn (ContentPlan $p) => $p->revisions_count > 0);
        $withDeadline = $reviewed->filter(fn (ContentPlan $p) => $p->deadline_at !== null);
        $onTime = $withDeadline->filter(fn (ContentPlan $p) => $p->review_submitted_at <= $p->deadline_at);

        return [
            'reviewed' => $reviewed->count(),
            'revised' => $revised->count(),
            'revision_rate' => self::pct($revised->count(), $reviewed->count()),
            'on_time_rate' => self::pct($onTime->count(), $withDeadline->count()),
        ];
    }

    /** @return array<string, mixed> */
    public static function content(Collection $plans): array
    {
        $now = CarbonImmutable::now();
        // Approved counts every plan that passed approval, including the ones already published.
        $approved = $plans->filter(fn (ContentPlan $p) => $p->approved_at !== null);
        $published = $plans->filter(fn (ContentPlan $p) => $p->status === ContentStatus::Published);

        $statuses = collect(ContentStatus::cases())->map(fn (ContentStatus $s) => [
            'value' => $s->value, 'label' => $s->label(), 'total' => $plans->where('status', $s)->count(),
        ])->all();

        $cycle = $approved->filter(fn ($p) => $p->production_started_at && $p->approved_at)
            ->map(fn ($p) => self::days($p->production_started_at, $p->approved_at));
        $reviewTime = $approved->filter(fn ($p) => $p->review_submitted_at && $p->approved_at)
            ->map(fn ($p) => self::days($p->review_submitted_at, $p->approved_at) * 24);

        $toPublish = $published->filter(fn ($p) => $p->approved_at && $p->published_at)
            ->map(fn ($p) => self::days($p->approved_at, $p->published_at) * 24);

        $review = self::reviewStats($plans);

        return [
            'kpis' => [
                'total' => $plans->count(),
                'approved' => $approved->count(),
                'published' => $published->count(),
                'publish_rate' => self::pct($published->count(), $approved->count()),
                'avg_publish_hours' => self::avg($toPublish),
                'approval_rate' => self::pct($approved->count(), $plans->count()),
                'avg_cycle_days' => self::avg($cycle),
                'avg_review_hours' => self::avg($reviewTime),
                'revision_rate' => $review['revision_rate'],
                'on_time_rate' => $review['on_time_rate'],
                'next_7_days' => $plans->filter(fn ($p) => $p->publish_at && $p->publish_at >= $now && $p->publish_at <= $now->addDays(7))->count(),
                'overdue' => $plans->filter(fn ($p) => $p->deadline_at && $p->deadline_at < $now && in_array($p->status, [ContentStatus::Draft, ContentStatus::InProduction], true))->count(),
            ],
            'statuses' => $statuses,
            'months' => self::months($plans),
            'pillars' => self::pillars($plans),
            'platforms' => self::platforms($plans),
            'types' => self::types(self::postTypes($plans)),
            'brands' => self::brands($plans),
        ];
    }

    private static function months(Collection $plans): array
    {
        $zone = LocalTime::zone();
        $grouped = $plans->filter(fn ($p) => $p->publish_at)->groupBy(fn ($p) => $p->publish_at->setTimezone($zone)->format('Y-m'))->sortKeys();

        return $grouped->map(function (Collection $items, string $key) {
            $row = ['key' => $key, 'label' => CarbonImmutable::createFromFormat('Y-m-d', $key.'-01')->format('M Y'), 'total' => $items->count()];
            foreach (ContentStatus::cases() as $s) {
                $row[$s->value] = $items->where('status', $s)->count();
            }

            return $row;
        })->values()->take(-12)->all();
    }

    private static function pillars(Collection $plans): array
    {
        if ($plans->isEmpty()) {
            return [];
        }

        $pivotRows = DB::table('content_plan_pillars')
            ->whereIn('content_plan_id', $plans->pluck('id'))
            ->get(['content_plan_id', 'brand_content_pillar_id'])
            ->groupBy('content_plan_id');

        $pillarIds = $pivotRows->flatten(1)->pluck('brand_content_pillar_id')
            ->merge($plans->pluck('content_pillar_id'))
            ->filter()
            ->unique()
            ->values();

        $names = BrandContentPillar::query()->whereIn('id', $pillarIds)->pluck('name', 'id');

        $buckets = [];
        foreach ($plans as $plan) {
            $ids = isset($pivotRows[$plan->id]) && $pivotRows[$plan->id]->isNotEmpty()
                ? $pivotRows[$plan->id]->pluck('brand_content_pillar_id')->unique()->all()
                : ($plan->content_pillar_id ? [$plan->content_pillar_id] : []);

            $labels = $ids !== []
                ? array_values(array_unique(array_map(fn ($id) => $names[$id] ?? 'No pillar', $ids)))
                : ['No pillar'];

            foreach ($labels as $label) {
                $buckets[$label] ??= ['label' => $label, 'total' => 0, 'approved' => 0];
                $buckets[$label]['total']++;
                if ($plan->approved_at !== null) {
                    $buckets[$label]['approved']++;
                }
            }
        }

        return collect($buckets)->sortByDesc('total')->values()->all();
    }

    /** @return Collection<int, list<string>> content type keys per plan id */
    private static function postTypes(Collection $plans): Collection
    {
        return ContentPlanPost::query()->whereIn('content_plan_id', $plans->pluck('id'))->get(['content_plan_id', 'content_type'])
            ->groupBy('content_plan_id')->map(fn (Collection $posts) => $posts->pluck('content_type')->unique()->values()->all());
    }

    /** How many plans include each content type, most used first. @param Collection<int, list<string>> $byPlan */
    private static function types(Collection $byPlan): array
    {
        return $byPlan->flatten()->countBy()->map(fn (int $n, string $key) => ['key' => $key, 'label' => ContentTypes::label($key), 'total' => $n])
            ->sortByDesc('total')->values()->all();
    }

    /** How many plans include each platform (a plan with an Instagram and a Facebook post counts for both). */
    private static function platforms(Collection $plans): array
    {
        $platforms = collect(ContentTypes::all())->pluck('platform_label', 'key');

        return ContentPlanPost::query()->whereIn('content_plan_id', $plans->pluck('id'))->get(['content_plan_id', 'content_type'])
            ->groupBy(fn ($post) => $platforms[$post->content_type] ?? 'Other')
            ->map(fn (Collection $posts, string $label) => ['label' => $label, 'total' => $posts->pluck('content_plan_id')->unique()->count()])
            ->sortByDesc('total')->values()->all();
    }

    private static function brands(Collection $plans): array
    {
        $names = Brand::query()->whereIn('id', $plans->pluck('brand_id')->unique())->pluck('name', 'id');

        return $plans->groupBy('brand_id')->map(fn (Collection $items, $id) => [
            'label' => $names[$id] ?? 'Unknown', 'total' => $items->count(),
            'approved' => $items->filter(fn ($p) => $p->approved_at !== null)->count(),
        ])->sortByDesc('total')->values()->all();
    }

    /** @return array{people: list<array<string, mixed>>, summary: array<string, mixed>} */
    public static function team(Collection $plans): array
    {
        $roles = ['content_manager_id' => 'owner', 'multimedia_creator_id' => 'creator', 'copywriter_id' => 'copy', 'publisher_id' => 'publisher'];
        $ids = collect(array_keys($roles))->flatMap(fn ($col) => $plans->pluck($col))->filter()->unique();
        $users = User::query()->whereIn('id', $ids)->get(['id', 'name', 'username', 'job_title'])->keyBy('id');
        $typesByPlan = self::postTypes($plans);

        $people = $users->map(function (User $u) use ($plans, $roles, $typesByPlan) {
            $mine = $plans->filter(fn (ContentPlan $p) => collect(array_keys($roles))->contains(fn ($col) => $p->{$col} === $u->id));
            $count = fn (string $col) => $plans->where($col, $u->id)->count();
            $responsible = $plans->filter(fn ($p) => $p->content_manager_id === $u->id || $p->multimedia_creator_id === $u->id);
            $review = self::reviewStats($responsible);
            $submit = $plans->where('multimedia_creator_id', $u->id)->filter(fn ($p) => $p->production_started_at && $p->review_submitted_at)
                ->map(fn ($p) => self::days($p->production_started_at, $p->review_submitted_at));
            $approved = $mine->filter(fn ($p) => $p->approved_at !== null)->count();
            $byType = self::types($mine->mapWithKeys(fn ($p) => [$p->id => $typesByPlan[$p->id] ?? []]));

            return [
                'id' => $u->id, 'name' => $u->name, 'job_title' => $u->job_title,
                'owner' => $count('content_manager_id'), 'creator' => $count('multimedia_creator_id'),
                'copy' => $count('copywriter_id'), 'publisher' => $count('publisher_id'),
                'involved' => $mine->count(),
                'approved' => $approved,
                'published' => $plans->where('publisher_id', $u->id)->where('status', ContentStatus::Published)->count(),
                'in_progress' => $mine->filter(fn ($p) => ! in_array($p->status, [ContentStatus::Approved, ContentStatus::Published], true))->count(),
                'by_type' => collect($byType)->pluck('total', 'key')->all(),
                'revision_rate' => $review['revision_rate'],
                'on_time_rate' => $review['on_time_rate'],
                'avg_submit_days' => self::avg($submit),
            ];
        })->sortByDesc('involved')->values();

        $reviewAll = self::reviewStats($plans);
        $types = self::types($typesByPlan);

        return [
            'people' => $people->all(),
            'types' => $types,
            'summary' => [
                'people' => $people->count(),
                'plans' => $plans->count(),
                'avg_per_person' => $people->isEmpty() ? null : round($people->avg('involved'), 1),
                'revision_rate' => $reviewAll['revision_rate'],
                'on_time_rate' => $reviewAll['on_time_rate'],
                'busiest' => $people->sortByDesc('in_progress')->first()['name'] ?? null,
            ],
        ];
    }
}
