<?php

namespace App\Http\Controllers;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Http\Requests\ContentPlanRequest;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandProduct;
use App\Models\ContentPlan;
use App\Models\ContentPlanComment;
use App\Models\User;
use App\Notifications\PlanCommented;
use App\Notifications\PlanSubmitted;
use App\Notifications\RevisionRequested;
use App\Support\ActivityLog;
use App\Support\ContentTypes;
use App\Support\LocalTime;
use App\Support\Media;
use App\Support\Present;
use App\Support\RichText;
use App\Support\Tasks;
use App\Support\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ContentPlanController extends Controller
{
    private const SORTS = [
        'publish' => 'publish_at',
        'deadline' => 'deadline_at',
        'title' => 'title',
    ];

    /** Share links open the plan on the tab that suits whoever it was shared with. */
    private const VIEWS = ['production', 'approval', 'publisher', 'comment'];

    /** Everything a row of the list or a chip of the calendar needs. */
    private const ROW_RELATIONS = [
        'brand',
        'contentPillar:id,name',
        'contentPillars:id,name',
        'posts:id,content_plan_id,content_type',
        'contentManager:id,name,avatar_path,updated_at',
        'multimediaCreator:id,name,avatar_path,updated_at',
        'copywriter:id,name,avatar_path,updated_at',
        'publisher:id,name,avatar_path,updated_at',
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $filters = $this->filters($request);

        $visiblePlans = ContentPlan::query()->visibleTo($user)->inWorkspace();
        $base = (clone $visiblePlans);
        $this->applyFilters($base, $filters, $user);

        // Counts for the "All | Draft | In Production | In Review" links ignore the status filter.
        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $column = self::SORTS[$filters['sort']];

        $listed = (clone $base)
            ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
            ->withCount('revisions')
            ->with(self::ROW_RELATIONS);

        $calendar = null;
        $plans = null;

        if ($filters['view'] === 'calendar') {
            $calendar = $this->calendar($listed, $filters['month'], $user);
        } else {
            $plans = (clone $listed)
                ->orderByRaw("($column IS NULL) asc") // empty dates always last
                ->orderBy($column, $filters['dir'])
                ->orderByDesc('id')
                ->paginate(15)
                ->withQueryString()
                ->through(fn (ContentPlan $p) => $this->row($p, $user));
        }

        $brands = Brand::query()
            ->whereIn('id', (clone $visiblePlans)->select('brand_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        $pillars = BrandContentPillar::query()
            ->with('brand:id,name')
            ->whereIn('brand_id', $brands->pluck('id'))
            ->where(function ($q) use ($visiblePlans) {
                $q->whereNull('archived_at')
                    ->orWhereIn('id', DB::table('content_plan_pillars')
                        ->whereIn('content_plan_id', (clone $visiblePlans)->select('id'))
                        ->select('brand_content_pillar_id'));
            })
            ->orderByRaw('CASE WHEN archived_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('name')
            ->get(['id', 'brand_id', 'name', 'archived_at'])
            ->map(fn (BrandContentPillar $p) => [
                'id' => $p->id,
                'brand_id' => $p->brand_id,
                'brand_name' => $p->brand?->name,
                'name' => $p->name,
                'archived' => $p->isArchived(),
            ])
            ->values()
            ->all();

        return Inertia::render('ContentPlans/Index', [
            'plans' => $plans,
            'calendar' => $calendar,
            'filters' => $filters,
            'counts' => [
                'all' => (int) $counts->sum(),
                ...collect(ContentStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) ($counts[$s->value] ?? 0)])->all(),
            ],
            'statuses' => collect(ContentStatus::cases())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()])->all(),
            'contentTypes' => ContentTypes::tree(),
            'brands' => $brands->all(),
            'pillars' => $pillars,
        ]);
    }

    public function create(Request $request): Response
    {
        $brand = $request->query('brand');
        $prefillBrand = is_scalar($brand) && ctype_digit((string) $brand) ? (int) $brand : null;

        if ($prefillBrand === null) {
            $workspace = Workspace::current($request);
            if ($workspace && $workspace['type'] === 'brand') {
                $prefillBrand = (int) $workspace['id'];
            }
        }

        $category = $request->query('category') === 'flyer_banner' ? 'flyer_banner' : 'social';

        return Inertia::render('ContentPlans/Editor', $this->editorProps(
            $request->user(), null, null, $prefillBrand, $category,
        ));
    }

    public function store(ContentPlanRequest $request): RedirectResponse
    {
        $plan = new ContentPlan;
        $plan->content_manager_id = $request->user()->id;
        $plan->status = ContentStatus::Draft;

        $this->persist($request, $plan);

        $action = $request->planAction();
        $this->notifySubmitted($plan, $action, null, $request->user());

        return $action === 'save'
            ? redirect()->route('content-plans.show', $plan)->with('success', 'Draft saved.')
            : redirect()->route('content-plans.index')->with('success', $this->submitted($action));
    }

    public function show(Request $request, ContentPlan $contentPlan): Response
    {
        $this->authorize('view', $contentPlan);

        $view = $request->query('view');

        return Inertia::render('ContentPlans/Editor', $this->editorProps(
            $request->user(), $contentPlan, is_string($view) && in_array($view, self::VIEWS, true) ? $view : null,
        ));
    }

    public function update(ContentPlanRequest $request, ContentPlan $contentPlan): RedirectResponse
    {
        $before = $contentPlan->status;
        $this->persist($request, $contentPlan);

        $action = $request->planAction();
        $this->notifySubmitted($contentPlan, $action, $before, $request->user());

        return $action === 'save' && $request->user()->can('view', $contentPlan->fresh())
            ? redirect()->route('content-plans.show', $contentPlan)->with('success', 'Changes saved.')
            : redirect()->route('content-plans.index')->with('success', $this->submitted($action));
    }

    /** Approval view: the reviewer accepts the plan as it is. */
    public function approve(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('approve', $contentPlan);

        $outcome = DB::transaction(function () use ($request, $contentPlan) {
            $fresh = ContentPlan::query()->lockForUpdate()->findOrFail($contentPlan->id);

            if (! $request->user()->can('approve', $fresh)) {
                return false; // already decided by someone else
            }

            $fresh->approve($request->user());
            $fresh->save();

            return true;
        });

        return redirect()
            ->route('content-plans.show', ['contentPlan' => $contentPlan, 'view' => 'approval'])
            ->with($outcome ? 'success' : 'error', $outcome ? 'Plan approved.' : 'This plan is no longer waiting for approval.');
    }

    /** The Publisher confirms the content is live. */
    public function publish(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('publish', $contentPlan);

        $outcome = DB::transaction(function () use ($request, $contentPlan) {
            $fresh = ContentPlan::query()->lockForUpdate()->findOrFail($contentPlan->id);

            if (! $request->user()->can('publish', $fresh)) {
                return false;
            }

            $fresh->markPublished($request->user());
            $fresh->save();

            return true;
        });

        return back()->with($outcome ? 'success' : 'error', $outcome ? 'Marked as Published.' : 'This plan can no longer be marked as Published.');
    }

    /** The publisher saves the links to the live posts, one per content type. */
    public function publishedLinks(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('publishLinks', $contentPlan);

        $data = $request->validate([
            'links' => ['present', 'array'],
            'links.*' => ['nullable', 'url:https', 'max:500'],
        ], [], ['links.*' => 'link']);

        DB::transaction(function () use ($request, $contentPlan, $data) {
            $fresh = ContentPlan::query()->lockForUpdate()->findOrFail($contentPlan->id);
            abort_unless($request->user()->can('publishLinks', $fresh), 403);

            foreach ($fresh->posts()->get() as $post) {
                if (array_key_exists($post->content_type, $data['links'])) {
                    $post->published_url = filled($data['links'][$post->content_type]) ? trim($data['links'][$post->content_type]) : null;
                    $post->save();
                }
            }

            ActivityLog::record('content_plan.published_links', "Saved the published links of plan “{$fresh->title}”", $fresh);
        });

        return back()->with('success', 'Published links saved.');
    }

    /** Undo a Published mark made by mistake. */
    public function unpublish(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('unpublish', $contentPlan);

        $outcome = DB::transaction(function () use ($request, $contentPlan) {
            $fresh = ContentPlan::query()->lockForUpdate()->findOrFail($contentPlan->id);

            if (! $request->user()->can('unpublish', $fresh)) {
                return false;
            }

            $fresh->unpublish();
            $fresh->save();

            return true;
        });

        return back()->with($outcome ? 'success' : 'error', $outcome ? 'Back to Approved.' : 'This plan is not marked as Published anymore.');
    }

    /** Approval view: send the plan back to production with a comment saying what to change. */
    public function requestRevision(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('perform', [$contentPlan, 'revise']);

        $data = $request->validate([
            'comment' => ['required', 'string', 'max:2000'],
        ], [
            'comment.required' => 'Tell the team what needs to change.',
        ]);

        $outcome = DB::transaction(function () use ($request, $contentPlan, $data) {
            $fresh = ContentPlan::query()->lockForUpdate()->findOrFail($contentPlan->id);

            if (! $request->user()->can('perform', [$fresh, 'revise'])) {
                return false;
            }

            $fresh->revisions()->create(['user_id' => $request->user()->id, 'comment' => trim($data['comment'])]);
            $fresh->applyAction('revise');
            $fresh->save();

            return true;
        });

        if ($outcome) {
            $contentPlan->loadMissing('multimediaCreator', 'copywriter');
            collect([$contentPlan->multimediaCreator, $contentPlan->copywriter])
                ->filter(fn (?User $u) => $u !== null && $u->is_active && $u->id !== $request->user()->id)
                ->unique('id')
                ->each(fn (User $u) => $u->notify(new RevisionRequested($contentPlan, $request->user(), trim($data['comment']))));

            ActivityLog::record('content_plan.revision', "Requested a revision on plan “{$contentPlan->title}”", $contentPlan);
        }

        return redirect()
            ->route('content-plans.show', ['contentPlan' => $contentPlan, 'view' => 'approval'])
            ->with($outcome ? 'success' : 'error', $outcome ? 'Sent back to production with your comment.' : 'This plan can no longer be sent back.');
    }

    /** Anyone who can see the plan may leave a comment; the rest of the team is told. */
    public function comment(Request $request, ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('view', $contentPlan);

        $data = $request->validate(['body' => ['required', 'string', 'max:2000']], ['body.required' => 'Write a comment first.']);
        $body = trim($data['body']);
        abort_if($body === '', 422);

        ContentPlanComment::create(['content_plan_id' => $contentPlan->id, 'user_id' => $request->user()->id, 'body' => $body]);

        $contentPlan->loadMissing('contentManager', 'multimediaCreator', 'copywriter', 'publisher');
        collect([$contentPlan->contentManager, $contentPlan->multimediaCreator, $contentPlan->copywriter, $contentPlan->publisher])
            ->filter(fn (?User $u) => $u !== null && $u->is_active && $u->id !== $request->user()->id)
            ->unique('id')
            ->each(fn (User $u) => $u->notify(new PlanCommented($contentPlan, $request->user(), $body)));

        return back()->with('success', 'Comment added.');
    }

    public function destroy(ContentPlan $contentPlan): RedirectResponse
    {
        $this->authorize('delete', $contentPlan);

        $title = $contentPlan->title;
        $contentPlan->delete();

        return redirect()->route('content-plans.index')->with('success', "Draft \"{$title}\" deleted.");
    }

    private function persist(ContentPlanRequest $request, ContentPlan $plan): void
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $plan, $data) {
            $pillarIds = [];
            if ($request->canEditBrief()) {
                $plan->fill(collect($data)->only([
                    'brand_id', 'title', 'brief', 'deadline_mode',
                    'multimedia_creator_id', 'copywriter_id', 'publisher_id',
                ])->all());
                if ($request->canChangeContentManager() && filled($data['content_manager_id'] ?? null)) {
                    $plan->content_manager_id = (int) $data['content_manager_id'];
                }
                $pillarIds = array_values(array_unique(array_map('intval', $data['content_pillar_ids'] ?? [])));
                $plan->content_pillar_id = $pillarIds[0] ?? null;
                $plan->brief_references = array_map(
                    fn (array $r) => $r['kind'] === 'link'
                        ? ['kind' => 'link', 'url' => $r['url']]
                        : ['kind' => $r['kind'], 'id' => (int) $r['id']],
                    $data['brief_references'] ?? [],
                );
                $plan->publish_at = LocalTime::fromInput($data['publish_at'] ?? null);
                $plan->deadline_at = $data['deadline_mode'] === ContentPlan::DEADLINE_AUTO
                    ? $plan->publish_at?->subHours(config('content.deadline_hours'))
                    : LocalTime::fromInput($data['deadline_at'] ?? null);
            }

            $plan->applyAction($request->planAction());
            $plan->save();

            if ($request->canEditBrief()) {
                $plan->contentPillars()->sync($pillarIds);
            }

            $types = $request->canEditBrief()
                ? ContentTypes::order($data['content_types'] ?? [])
                : $plan->contentTypeKeys();

            $plan->posts()->whereNotIn('content_type', $types)->delete();

            foreach ($types as $key) {
                $post = $plan->posts()->firstOrNew(['content_type' => $key]);

                if ($request->canEditPosts()) {
                    $input = $data['posts'][$key] ?? [];
                    $post->media_links = $input['media_links'] ?? [];
                    $hasText = ContentTypes::find($key)['has_text'];
                    $post->caption = $hasText ? ($input['caption'] ?? null) : null;
                    $post->tags = $hasText ? ($input['tags'] ?? []) : [];
                    $post->note = $input['note'] ?? null;
                    $post->thread = ContentTypes::find($key)['thread_max'] > 0 ? ($input['thread'] ?? []) : [];
                    $post->variants = $hasText && ContentTypes::find($key)['variants_max'] > 0 ? ($input['variants'] ?? []) : [];
                }

                $post->save();
            }
        });
    }

    /** Tell the production team (to production) or the reviewers (to review) that it is their turn. */
    private function notifySubmitted(ContentPlan $plan, string $action, ?ContentStatus $before, User $by): void
    {
        $stage = match ($action) {
            'production' => ContentStatus::InProduction,
            'review' => ContentStatus::InReview,
            default => null,
        };

        if ($stage === null || $before === $stage) {
            return;
        }

        $plan->loadMissing('multimediaCreator', 'copywriter');
        $people = $stage === ContentStatus::InReview
            ? Tasks::reviewers($plan)
            : collect([$plan->multimediaCreator, $plan->copywriter]);

        $people->filter(fn (?User $u) => $u !== null && $u->is_active && $u->id !== $by->id)
            ->unique('id')
            ->each(fn (User $u) => $u->notify(new PlanSubmitted($plan, $by, $stage === ContentStatus::InReview ? 'review' : 'production')));
    }

    private function submitted(string $action): string
    {
        return match ($action) {
            'production' => 'Submitted to production.',
            'review' => 'Submitted to review.',
            'revise' => 'Returned to production.',
            default => 'Saved.',
        };
    }

    // ---- list page -------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function filters(Request $request): array
    {
        $text = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';

        $sort = $text('sort');
        $dir = $text('dir');

        return [
            'search' => $text('search'),
            'brand' => ctype_digit($text('brand')) ? (int) $text('brand') : null,
            'pillar' => ctype_digit($text('pillar')) ? (int) $text('pillar') : null,
            'status' => ContentStatus::tryFrom($text('status'))?->value,
            'content_type' => $this->typeFilter($text('content_type')),
            'from' => $this->ymd($text('from')),
            'to' => $this->ymd($text('to')),
            'mine' => $request->boolean('mine'),
            'sort' => array_key_exists($sort, self::SORTS) ? $sort : 'publish',
            'dir' => $dir === 'asc' ? 'asc' : 'desc',
            'view' => $text('view') === 'calendar' ? 'calendar' : 'list',
            'month' => preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $text('month')) ? $text('month') : CarbonImmutable::now(LocalTime::zone())->format('Y-m'),
        ];
    }

    /**
     * One month of the calendar (in the content time zone) plus the plans that have no publish date yet.
     *
     * @return array<string, mixed>
     */
    private function calendar(BuilderContract $query, string $month, User $user): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, LocalTime::zone());
        $end = $start->addMonth();

        $inMonth = (clone $query)
            ->where('publish_at', '>=', $start->setTimezone(config('app.timezone')))
            ->where('publish_at', '<', $end->setTimezone(config('app.timezone')))
            ->orderBy('publish_at')->orderBy('id')
            ->get()
            ->map(fn (ContentPlan $p) => $this->row($p, $user))
            ->values()
            ->all();

        $undated = (clone $query)->whereNull('publish_at')->orderByDesc('id')->limit(30)
            ->get()
            ->map(fn (ContentPlan $p) => $this->row($p, $user))
            ->values()
            ->all();

        return [
            'month' => $month,
            'label' => $start->format('F Y'),
            'prev' => $start->subMonth()->format('Y-m'),
            'next' => $end->format('Y-m'),
            'current' => CarbonImmutable::now(LocalTime::zone())->format('Y-m'),
            'today' => CarbonImmutable::now(LocalTime::zone())->format('Y-m-d'),
            'plans' => $inMonth,
            'undated' => $undated,
        ];
    }

    /** A content type key, or "platform:instagram" for every type of that platform. */
    private function typeFilter(string $value): ?string
    {
        if (str_starts_with($value, 'platform:')) {
            return array_key_exists(substr($value, 9), config('content_types.platforms')) ? $value : null;
        }

        return ContentTypes::find($value)['key'] ?? null;
    }

    /** @return list<string> */
    private function typeKeys(string $filter): array
    {
        return str_starts_with($filter, 'platform:')
            ? array_keys(config('content_types.platforms.'.substr($filter, 9).'.types'))
            : [$filter];
    }

    private function ymd(string $value): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }

    private function applyFilters(BuilderContract $query, array $f, User $user): void
    {
        $query
            ->when($f['search'] !== '', function ($q) use ($f) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['search']).'%';
                $q->where(fn ($q) => $q->where('title', 'like', $like)
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)));
            })
            ->when($f['brand'], fn ($q, $id) => $q->where('brand_id', $id))
            ->when($f['pillar'], fn ($q, $id) => $q->whereHas('contentPillars', fn ($p) => $p->where('brand_content_pillars.id', $id)))
            ->when($f['content_type'], fn ($q, $type) => $q->whereHas('posts', fn ($p) => $p->whereIn('content_type', $this->typeKeys($type))))
            ->when($f['from'], fn ($q, $day) => $q->where('publish_at', '>=', LocalTime::startOfDay($day)))
            ->when($f['to'], fn ($q, $day) => $q->where('publish_at', '<=', LocalTime::endOfDay($day)))
            ->when($f['mine'], fn ($q) => $q->involving($user));
    }

    /** @return array<string, mixed> */
    private function row(ContentPlan $plan, User $user): array
    {
        $pillars = $plan->contentPillarNames();

        return [
            'id' => $plan->id,
            'title' => $plan->title,
            'content_pillar' => $pillars !== [] ? implode(', ', $pillars) : null,
            'content_pillars' => $pillars,
            'status' => $plan->status->value,
            'status_label' => $plan->status->label(),
            'brand' => Present::brand($plan->brand),
            'content_types' => $plan->contentTypeKeys(),
            'publish_label' => LocalTime::label($plan->publish_at),
            'publish_date' => $plan->publish_at?->copy()->setTimezone(LocalTime::zone())->format('Y-m-d'),
            'publish_time' => $plan->publish_at?->copy()->setTimezone(LocalTime::zone())->format('H:i'),
            'deadline_label' => LocalTime::label($plan->deadline_at),
            'is_overdue' => $plan->isOverdue(),
            // Sent back by the reviewer and not yet resubmitted
            'needs_revision' => $plan->status === ContentStatus::InProduction && ($plan->revisions_count ?? 0) > 0,
            'team' => array_filter([
                'Content Manager' => Present::person($plan->contentManager),
                'Multimedia Creator' => Present::person($plan->multimediaCreator),
                'Copy Writer' => Present::person($plan->copywriter),
                'Publisher' => Present::person($plan->publisher),
            ]),
            'can_delete' => $user->can('delete', $plan),
        ];
    }

    // ---- editor page -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function editorProps(User $user, ?ContentPlan $plan, ?string $view = null, ?int $prefillBrand = null, ?string $category = null): array
    {
        $brands = Brand::query()->creatableBy($user)->orderBy('name')->get();

        // Keep the plan's own brand selectable even if the viewer cannot plan content for it
        // (for example someone who is only the multimedia creator).
        if ($plan !== null && ! $brands->contains('id', $plan->brand_id)) {
            $brands->push($plan->brand);
        }

        $brands->load(['creator', 'pillars', 'members.user', 'knowledgeItems', 'products']);

        if ($plan !== null && $category === null) {
            $categories = collect($plan->contentTypeKeys())
                ->map(fn ($k) => ContentTypes::find($k)['category'] ?? 'social')
                ->unique()
                ->values();

            if ($categories->count() === 1 && $categories->first() === 'flyer_banner') {
                $category = 'flyer_banner';
            } elseif ($categories->isEmpty() || ($categories->count() === 1 && $categories->first() === 'social')) {
                $category = 'social';
            }
        }

        $showPillar = $category !== 'flyer_banner' || ($plan !== null && $plan->contentPillarIds() !== []);

        $abilities = $plan === null
            ? [
                'editBrief' => true,
                'editPosts' => true,
                'editContentManager' => $user->isSuperadmin() || $brands->contains(fn (Brand $b) => $b->created_by === $user->id || $b->hasMember($user, BrandRole::BrandOwner)),
                'actions' => ['save', 'production', 'review'],
                'canDelete' => false,
            ]
            : [
                'editBrief' => $user->can('editBrief', $plan),
                'editPosts' => $user->can('editPosts', $plan),
                'editContentManager' => $user->can('changeContentManager', $plan),
                'actions' => array_values(array_filter(ContentPlan::ACTIONS, fn ($a) => $user->can('perform', [$plan, $a]))),
                'canDelete' => $user->can('delete', $plan),
                'canApprove' => $user->can('approve', $plan),
                'canRequestRevision' => $user->can('perform', [$plan, 'revise']),
                'canPublish' => $user->can('publish', $plan),
                'canUnpublish' => $user->can('unpublish', $plan),
                'canPublishLinks' => $user->can('publishLinks', $plan),
            ];

        return [
            'plan' => $plan ? $this->present($plan) : null,
            'brands' => $brands->map(fn (Brand $b) => $this->editorBrand($b, $plan, $user))->values()->all(),
            'prefillBrandId' => $prefillBrand !== null && $brands->contains('id', $prefillBrand) ? $prefillBrand : null,
            'category' => $category,
            'showPillar' => $showPillar,
            'contentManager' => Present::person($plan?->contentManager ?? $user),
            'contentTypes' => ContentTypes::tree($category),
            'abilities' => $abilities,
            'view' => $view,
            'limits' => ['tags' => config('content.max_tags'), 'references' => config('content.max_references'), 'media_mb' => Media::maxMb()],
            'timezone' => ['name' => config('content.timezone'), 'abbr' => LocalTime::abbreviation()],
            'deadlineHours' => config('content.deadline_hours'),
        ];
    }

    /** A brand with everything the form needs to offer: pillars, team and reference material. */
    private function editorBrand(Brand $brand, ?ContentPlan $plan, User $user): array
    {
        $team = fn (BrandRole $role) => $brand->members
            ->filter(fn ($m) => $m->role === $role && $m->user?->is_active)
            ->unique('user_id')
            ->map(fn ($m) => Present::person($m->user))
            ->values()->all();

        $selectedPillarIds = $plan?->contentPillarIds() ?? [];

        $managers = $brand->members
            ->filter(fn ($m) => in_array($m->role, [BrandRole::ContentManager, BrandRole::BrandOwner], true) && $m->user?->is_active)
            ->map(fn ($m) => $m->user);
        if ($brand->creator?->is_active) {
            $managers->push($brand->creator);
        }
        if ($user->isSuperadmin() && $user->is_active) {
            $managers->push($user);
        }

        return Present::brand($brand) + [
            'can_manage' => $user->can('manageAssets', $brand),
            'can_assign_manager' => $user->isSuperadmin() || $brand->created_by === $user->id || $brand->hasMember($user, BrandRole::BrandOwner),
            'media_upload' => (bool) $brand->content_media_upload,
            'pillars' => $brand->pillars
                ->filter(fn ($p) => ! $p->isArchived() || in_array($p->id, $selectedPillarIds, true))
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'archived' => $p->isArchived()])
                ->values()->all(),
            'team' => [
                'content_manager' => $managers->unique('id')->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->map(fn (User $u) => Present::person($u))->values()->all(),
                'multimedia_creator' => $team(BrandRole::MultimediaCreator),
                'copywriter' => $team(BrandRole::Copywriter),
                'publisher' => $team(BrandRole::Publisher),
            ],
            'knowledge' => $brand->knowledgeItems->map(fn ($k) => ['id' => $k->id, 'title' => $k->title, 'category' => $k->category])->values()->all(),
            'products' => $brand->products->where('is_active', true)->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'type' => $p->type])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(ContentPlan $plan): array
    {
        $plan->loadMissing('posts', 'contentPillars', 'contentManager', 'multimediaCreator', 'copywriter', 'publisher', 'approvedBy', 'publishedBy', 'revisions.user', 'comments.user');

        $posts = [];
        foreach ($plan->posts as $post) {
            $posts[$post->content_type] = [
                'media_links' => $post->media_links ?? [],
                'caption' => $post->caption ?? '',
                'tags' => $post->tags ?? [],
                'note' => $post->note ?? '',
                'thread' => $post->thread ?? [],
                'variants' => $post->variants ?? [],
                'published_url' => $post->published_url ?? '',
            ];
        }

        return [
            'id' => $plan->id,
            'brand_id' => $plan->brand_id,
            'title' => $plan->title,
            'content_pillar_id' => $plan->content_pillar_id,
            'content_pillar_ids' => $plan->contentPillarIds(),
            'content_types' => $plan->contentTypeKeys(),
            'publish_at' => LocalTime::toInput($plan->publish_at) ?? '',
            'publish_label' => LocalTime::label($plan->publish_at),
            'deadline_mode' => $plan->deadline_mode,
            'deadline_at' => LocalTime::toInput($plan->deadline_at) ?? '',
            'deadline_label' => LocalTime::label($plan->deadline_at),
            'content_manager_id' => $plan->content_manager_id,
            'multimedia_creator_id' => $plan->multimedia_creator_id,
            'copywriter_id' => $plan->copywriter_id,
            'publisher_id' => $plan->publisher_id,
            // Whoever is assigned now, so the form can still show them if they left the brand team.
            'assignees' => [
                'content_manager_id' => Present::person($plan->contentManager),
                'multimedia_creator_id' => Present::person($plan->multimediaCreator),
                'copywriter_id' => Present::person($plan->copywriter),
                'publisher_id' => Present::person($plan->publisher),
            ],
            'brief' => RichText::toEditable($plan->brief) ?? '',
            'brief_references' => $this->resolveReferences($plan),
            'status' => $plan->status->value,
            'status_label' => $plan->status->label(),
            'production_started_label' => LocalTime::label($plan->production_started_at),
            'review_submitted_label' => LocalTime::label($plan->review_submitted_at),
            'approved_label' => LocalTime::label($plan->approved_at),
            'approved_by' => Present::person($plan->approvedBy),
            'published_label' => LocalTime::label($plan->published_at),
            'published_by' => Present::person($plan->publishedBy),
            'revisions' => $plan->revisions->take(10)->map(fn ($r) => [
                'id' => $r->id,
                'comment' => $r->comment,
                'by' => Present::person($r->user),
                'at_label' => LocalTime::label($r->created_at),
            ])->values()->all(),
            // Comments and revision requests as one conversation, oldest first
            'comments' => $plan->comments->map(fn ($c) => [
                'key' => "c{$c->id}", 'kind' => 'comment', 'text' => $c->body, 'by' => Present::person($c->user),
                'at_label' => LocalTime::label($c->created_at), 'at' => $c->created_at->timestamp,
            ])->concat($plan->revisions->map(fn ($r) => [
                'key' => "r{$r->id}", 'kind' => 'revision', 'text' => $r->comment, 'by' => Present::person($r->user),
                'at_label' => LocalTime::label($r->created_at), 'at' => $r->created_at->timestamp,
            ]))->sortBy('at')->values()->all(),
            'public_url' => $plan->share_token ? url('/s/'.$plan->share_token) : null,
            'posts' => (object) $posts,
        ];
    }

    /**
     * Links stay as typed. Knowledge base entries and products are stored by id and shown with
     * their current title and share link, so renaming an entry updates every brief that uses it.
     *
     * @return list<array<string, mixed>>
     */
    private function resolveReferences(ContentPlan $plan): array
    {
        $items = array_map(
            fn ($item) => is_string($item) ? ['kind' => 'link', 'url' => $item] : $item,
            $plan->brief_references ?? [],
        );

        $ids = fn (string $kind) => collect($items)->where('kind', $kind)->pluck('id')->all();

        $sources = [
            'knowledge' => BrandKnowledgeItem::query()->where('brand_id', $plan->brand_id)->whereIn('id', $ids('knowledge'))->get()->keyBy('id'),
            'product' => BrandProduct::query()->where('brand_id', $plan->brand_id)->whereIn('id', $ids('product'))->get()->keyBy('id'),
        ];

        return array_map(function (array $item) use ($sources) {
            if (($item['kind'] ?? 'link') === 'link') {
                return ['kind' => 'link', 'url' => $item['url'], 'label' => null];
            }

            $model = $sources[$item['kind']][$item['id']] ?? null;

            return [
                'kind' => $item['kind'],
                'id' => $item['id'],
                'label' => $model ? ($item['kind'] === 'knowledge' ? $model->title : $model->name) : 'Removed entry',
                'url' => $model?->shareUrl(),
                'missing' => $model === null,
            ];
        }, $items);
    }
}
