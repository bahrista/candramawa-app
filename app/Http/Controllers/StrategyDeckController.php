<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandProduct;
use App\Models\ContentIdea;
use App\Models\ContentPlan;
use App\Models\StrategyDeck;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\LocalTime;
use App\Support\Present;
use App\Support\RichText;
use App\Support\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StrategyDeckController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $text = fn (string $k) => is_scalar($request->query($k)) ? trim((string) $request->query($k)) : '';

        $filters = [
            'search' => $text('search'),
            'brand' => ctype_digit($text('brand')) ? (int) $text('brand') : null,
            'status' => array_key_exists($text('status'), StrategyDeck::STATUSES) ? $text('status') : null,
            'period_type' => array_key_exists($text('period_type'), StrategyDeck::PERIOD_TYPES) ? $text('period_type') : null,
        ];

        $base = StrategyDeck::query()->visibleTo($user)->inWorkspace()
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['search']).'%';
                $q->where(fn ($q) => $q->where('title', 'like', $like)
                    ->orWhere('subtitle', 'like', $like)
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)));
            })
            ->when($filters['brand'], fn ($q, $id) => $q->where('brand_id', $id))
            ->when($filters['period_type'], fn ($q, $pt) => $q->where('period_type', $pt));

        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $decks = (clone $base)
            ->when($filters['status'], fn ($q, $s) => $q->where('status', $s))
            ->with(['brand', 'creator:id,name,avatar_path,updated_at'])
            ->latest('updated_at')
            ->latest('id')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (StrategyDeck $deck) => [
                'id' => $deck->id,
                'title' => $deck->title,
                'subtitle' => $deck->subtitle,
                'status' => $deck->status,
                'status_label' => StrategyDeck::STATUSES[$deck->status] ?? ucfirst($deck->status),
                'theme_color' => $deck->theme_color ?: ($deck->brand?->color ?: Brand::DEFAULT_COLOR),
                'period_type' => $deck->period_type,
                'period_type_label' => StrategyDeck::PERIOD_TYPES[$deck->period_type] ?? ucfirst($deck->period_type),
                'period_label' => $this->periodLabel($deck),
                'slides_count' => collect($deck->sections ?? [])->where('enabled', true)->count(),
                'total_sections' => count($deck->sections ?? []),
                'brand' => Present::brand($deck->brand),
                'creator' => Present::person($deck->creator),
                'updated_label' => LocalTime::label($deck->updated_at),
                'can_edit' => $user->can('update', $deck),
                'can_delete' => $user->can('delete', $deck),
            ]);

        return Inertia::render('StrategyDecks/Index', [
            'decks' => $decks,
            'filters' => $filters,
            'counts' => [
                'all' => (int) $counts->sum(),
                ...collect(StrategyDeck::STATUSES)->mapWithKeys(fn ($label, $key) => [$key => (int) ($counts[$key] ?? 0)])->all(),
            ],
            'statuses' => collect(StrategyDeck::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'periodTypes' => collect(StrategyDeck::PERIOD_TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'brands' => Brand::query()
                ->whereIn('id', StrategyDeck::query()->visibleTo($user)->inWorkspace()->select('brand_id'))
                ->orderBy('name')->get(['id', 'name'])->all(),
        ]);
    }

    public function create(Request $request): Response
    {
        $brand = $request->query('brand');
        $prefill = is_scalar($brand) && ctype_digit((string) $brand) ? (int) $brand : null;
        if ($prefill === null) {
            $workspace = Workspace::current($request);
            if ($workspace && $workspace['type'] === 'brand') {
                $prefill = (int) $workspace['id'];
            }
        }

        return Inertia::render('StrategyDecks/Editor', $this->editorProps($request->user(), null, $prefill));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDeck($request, $request->user());

        $deck = new StrategyDeck;
        $deck->created_by = $request->user()->id;
        $this->fillAndSave($deck, $data);

        ActivityLog::record('strategy_deck.created', "Created strategy deck “{$deck->title}”", $deck);

        return redirect()->route('strategy-decks.show', $deck)->with('success', 'Strategy deck saved.');
    }

    public function show(Request $request, StrategyDeck $strategyDeck): Response
    {
        $this->authorize('view', $strategyDeck);

        return Inertia::render('StrategyDecks/Editor', $this->editorProps($request->user(), $strategyDeck));
    }

    public function present(StrategyDeck $strategyDeck): Response
    {
        $this->authorize('view', $strategyDeck);
        $strategyDeck->loadMissing('brand', 'creator:id,name,avatar_path,updated_at');

        $widgets = collect($strategyDeck->sections ?? [])
            ->flatMap(fn ($s) => $s['widgets'] ?? []);

        $collectIds = fn (string $widgetType, string $key) => $widgets
            ->where('type', $widgetType)
            ->flatMap(fn ($w) => $w['data'][$key] ?? [])
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()->values()->all();

        $ideaIds = $collectIds('content_idea', 'idea_ids');
        $planIds = $collectIds('content_idea', 'content_plan_ids');
        $knowledgeIds = $collectIds('knowledge_base', 'knowledge_ids');
        $productIds = $collectIds('product_service', 'product_ids');
        $pillarIds = $widgets->where('type', 'content_pillar')
            ->flatMap(fn ($w) => collect($w['data']['items'] ?? [])->pluck('pillar_id'))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()->values()->all();

        $brandData = [
            'ideas' => $ideaIds !== []
                ? ContentIdea::query()->where('brand_id', $strategyDeck->brand_id)->whereIn('id', $ideaIds)
                    ->with('contentPillar:id,name')->get()
                    ->map(fn (ContentIdea $i) => [
                        'id' => $i->id,
                        'title' => $i->title,
                        'status' => $i->status,
                        'status_label' => ContentIdea::STATUSES[$i->status] ?? ucfirst($i->status),
                        'pillar' => $i->contentPillar?->name,
                        'content_types' => $i->contentTypeKeys(),
                        'excerpt' => RichText::excerpt($i->brief, 160),
                    ])->keyBy('id')->all()
                : [],
            'contentPlans' => $planIds !== []
                ? ContentPlan::query()->where('brand_id', $strategyDeck->brand_id)->whereIn('id', $planIds)
                    ->with(['contentPillar:id,name', 'posts:id,content_plan_id,content_type'])->get()
                    ->map(fn (ContentPlan $p) => [
                        'id' => $p->id,
                        'title' => $p->title,
                        'status' => $p->status->value,
                        'status_label' => $p->status->label(),
                        'pillar' => $p->contentPillar?->name,
                        'content_types' => $p->contentTypeKeys(),
                        'excerpt' => RichText::excerpt($p->brief, 160),
                    ])->keyBy('id')->all()
                : [],
            'knowledge' => $knowledgeIds !== []
                ? BrandKnowledgeItem::query()->where('brand_id', $strategyDeck->brand_id)->whereIn('id', $knowledgeIds)->get()
                    ->map(fn (BrandKnowledgeItem $k) => [
                        'id' => $k->id,
                        'title' => $k->title,
                        'category' => $k->category,
                        'content' => RichText::toEditable($k->content) ?? '',
                        'excerpt' => RichText::excerpt($k->content, 160),
                        'share_url' => $k->shareUrl(),
                    ])->keyBy('id')->all()
                : [],
            'products' => $productIds !== []
                ? BrandProduct::query()->where('brand_id', $strategyDeck->brand_id)->whereIn('id', $productIds)->get()
                    ->map(fn (BrandProduct $p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'type' => $p->type,
                        'price' => $p->price ?? '',
                        'description' => RichText::text($p->description),
                        'key_benefits' => RichText::text($p->key_benefits),
                        'share_url' => $p->shareUrl(),
                    ])->keyBy('id')->all()
                : [],
            'pillars' => $pillarIds !== []
                ? BrandContentPillar::query()->where('brand_id', $strategyDeck->brand_id)->whereIn('id', $pillarIds)->get()
                    ->map(fn (BrandContentPillar $p) => [
                        'id' => $p->id,
                        'name' => $p->name,
                        'description' => $p->description ?? '',
                    ])->keyBy('id')->all()
                : [],
        ];

        return Inertia::render('StrategyDecks/Present', [
            'deck' => $this->presentDeck($strategyDeck),
            'brand' => Present::brand($strategyDeck->brand),
            'creator' => Present::person($strategyDeck->creator),
            'brandData' => $brandData,
            'periodLabel' => $this->periodLabel($strategyDeck),
        ]);
    }

    public function update(Request $request, StrategyDeck $strategyDeck): RedirectResponse
    {
        $this->authorize('update', $strategyDeck);

        $data = $this->validateDeck($request, $request->user());
        $this->fillAndSave($strategyDeck, $data);

        ActivityLog::record('strategy_deck.updated', "Updated strategy deck “{$strategyDeck->title}”", $strategyDeck);

        return redirect()->route('strategy-decks.show', $strategyDeck)->with('success', 'Strategy deck updated.');
    }

    public function duplicate(Request $request, StrategyDeck $strategyDeck): RedirectResponse
    {
        $this->authorize('view', $strategyDeck);
        abort_unless(Brand::query()->creatableBy($request->user())->whereKey($strategyDeck->brand_id)->exists(), 403);

        $copy = $strategyDeck->replicate(['share_token']);
        $copy->title = Str::limit($strategyDeck->title, 240, '').' (Copy)';
        $copy->status = 'draft';
        $copy->created_by = $request->user()->id;
        $copy->share_token = null;
        $copy->save();

        ActivityLog::record('strategy_deck.duplicated', "Duplicated strategy deck “{$strategyDeck->title}”", $copy);

        return redirect()->route('strategy-decks.show', $copy)->with('success', 'Strategy deck duplicated.');
    }

    public function destroy(StrategyDeck $strategyDeck): RedirectResponse
    {
        $this->authorize('delete', $strategyDeck);

        $title = $strategyDeck->title;
        $strategyDeck->delete();

        return redirect()->route('strategy-decks.index')->with('success', "Strategy deck \"{$title}\" deleted.");
    }

    /** Promote an inline widget draft into the corresponding brand menu (Idea, Knowledge, Product, or Pillar). */
    public function promote(Request $request): JsonResponse
    {
        $base = $request->validate([
            'brand_id' => ['required', 'integer'],
            'kind' => ['required', Rule::in(['idea', 'knowledge', 'product', 'pillar'])],
            'payload' => ['required', 'array'],
        ]);

        $user = $request->user();
        $brand = Brand::query()->findOrFail((int) $base['brand_id']);
        $payload = $base['payload'];

        if ($base['kind'] === 'idea') {
            abort_unless(Brand::query()->creatableBy($user)->whereKey($brand->id)->exists(), 403);

            $validated = validator($payload, [
                'title' => ['required', 'string', 'max:255'],
                'brief' => ['nullable', 'string', 'max:60000'],
            ])->validate();

            $idea = new ContentIdea;
            $idea->created_by = $user->id;
            $idea->brand_id = $brand->id;
            $idea->title = trim($validated['title']);
            $idea->status = 'ready';
            $idea->brief = RichText::clean($validated['brief'] ?? null);
            $idea->content_types = [];
            $idea->posts = [];
            $idea->save();

            ActivityLog::record('content_idea.created', "Promoted idea “{$idea->title}” from strategy deck", $idea);

            return response()->json([
                'id' => $idea->id,
                'url' => route('ideas.show', $idea, false),
                'item' => [
                    'id' => $idea->id,
                    'title' => $idea->title,
                    'status' => $idea->status,
                    'status_label' => ContentIdea::STATUSES[$idea->status] ?? ucfirst($idea->status),
                    'pillar' => null,
                    'content_types' => [],
                    'excerpt' => RichText::excerpt($idea->brief, 130),
                ],
            ]);
        }

        $this->authorize('manageAssets', $brand);

        if ($base['kind'] === 'knowledge') {
            $cleanHtml = RichText::clean(is_string($payload['content'] ?? null) ? $payload['content'] : null);
            $validated = validator([...$payload, 'content' => $cleanHtml], [
                'title' => ['required', 'string', 'max:255'],
                'category' => ['nullable', 'string', 'max:100'],
                'content' => ['required', 'string', 'max:60000', RichText::maxLength(20000)],
            ])->validate();

            $item = new BrandKnowledgeItem([
                'title' => trim($validated['title']),
                'category' => filled($validated['category'] ?? null) ? trim($validated['category']) : null,
                'content' => $validated['content'],
            ]);
            $item->brand_id = $brand->id;
            $item->created_by = $user->id;
            $item->save();

            return response()->json([
                'id' => $item->id,
                'url' => $item->shareUrl(),
                'item' => [
                    'id' => $item->id,
                    'title' => $item->title,
                    'category' => $item->category,
                    'content' => RichText::toEditable($item->content) ?? '',
                    'excerpt' => RichText::excerpt($item->content, 130),
                    'share_url' => $item->shareUrl(),
                ],
            ]);
        }

        if ($base['kind'] === 'product') {
            $validated = validator($payload, [
                'name' => ['required', 'string', 'max:255'],
                'type' => ['nullable', Rule::in(BrandProduct::TYPES)],
                'price' => ['nullable', 'string', 'max:100'],
                'usp' => ['nullable', 'string', 'max:5000'],
                'description' => ['nullable', 'string', 'max:5000'],
            ])->validate();

            $item = new BrandProduct([
                'type' => $validated['type'] ?? 'product',
                'name' => trim($validated['name']),
                'price' => filled($validated['price'] ?? null) ? trim($validated['price']) : null,
                'key_benefits' => RichText::clean(is_string($validated['usp'] ?? null) ? nl2br(e($validated['usp'])) : null),
                'description' => RichText::clean(is_string($validated['description'] ?? null) ? nl2br(e($validated['description'])) : null),
                'is_active' => true,
            ]);
            $item->brand_id = $brand->id;
            $item->created_by = $user->id;
            $item->save();

            return response()->json([
                'id' => $item->id,
                'url' => $item->shareUrl(),
                'item' => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'type' => $item->type,
                    'price' => $item->price ?? '',
                    'description' => RichText::text($item->description),
                    'key_benefits' => RichText::text($item->key_benefits),
                    'share_url' => $item->shareUrl(),
                ],
            ]);
        }

        // pillar
        $validated = validator($payload, [
            'name' => ['required', 'string', 'max:100', function ($attr, $value, $fail) use ($brand) {
                $exists = BrandContentPillar::query()->where('brand_id', $brand->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower(trim((string) $value))])
                    ->exists();
                if ($exists) {
                    $fail('This brand already has a pillar with that name.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $pillar = new BrandContentPillar($validated);
        $pillar->brand_id = $brand->id;
        $pillar->save();

        return response()->json([
            'id' => $pillar->id,
            'url' => "/brands/{$brand->id}?tab=pillars",
            'item' => [
                'id' => $pillar->id,
                'name' => $pillar->name,
                'description' => $pillar->description ?? '',
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function editorProps(User $user, ?StrategyDeck $deck, ?int $prefillBrand = null): array
    {
        $brands = Brand::query()->creatableBy($user)->orderBy('name')->get();
        if ($deck !== null && ! $brands->contains('id', $deck->brand_id)) {
            $brands->push($deck->brand);
        }
        $brands->load(['pillars', 'knowledgeItems', 'products']);

        $ideasByBrand = ContentIdea::query()
            ->whereIn('brand_id', $brands->pluck('id'))
            ->with('contentPillar:id,name')
            ->latest('updated_at')
            ->get()
            ->groupBy('brand_id');

        $plansByBrand = ContentPlan::query()
            ->whereIn('brand_id', $brands->pluck('id'))
            ->with(['contentPillar:id,name', 'posts:id,content_plan_id,content_type'])
            ->latest('updated_at')
            ->limit(200)
            ->get()
            ->groupBy('brand_id');

        return [
            'deck' => $deck ? $this->presentDeck($deck) : null,
            'brands' => $brands->map(fn (Brand $b) => [
                ...Present::brand($b),
                'can_manage_assets' => $user->can('manageAssets', $b),
                'description' => $b->description ?? '',
                'knowledge' => $b->knowledgeItems->map(fn ($k) => [
                    'id' => $k->id,
                    'title' => $k->title,
                    'category' => $k->category,
                    'content' => RichText::toEditable($k->content) ?? '',
                    'excerpt' => RichText::excerpt($k->content, 130),
                    'share_url' => $k->shareUrl(),
                ])->values()->all(),
                'products' => $b->products->where('is_active', true)->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'type' => $p->type,
                    'price' => $p->price ?? '',
                    'description' => RichText::text($p->description),
                    'key_benefits' => RichText::text($p->key_benefits),
                    'share_url' => $p->shareUrl(),
                ])->values()->all(),
                'pillars' => $b->pillars->filter(fn ($p) => ! $p->isArchived())->map(fn ($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description ?? '',
                ])->values()->all(),
                'ideas' => ($ideasByBrand[$b->id] ?? collect())->map(fn (ContentIdea $i) => [
                    'id' => $i->id,
                    'title' => $i->title,
                    'status' => $i->status,
                    'status_label' => ContentIdea::STATUSES[$i->status] ?? ucfirst($i->status),
                    'pillar' => $i->contentPillar?->name,
                    'content_types' => $i->contentTypeKeys(),
                    'excerpt' => RichText::excerpt($i->brief, 130),
                ])->values()->all(),
                'content_plans' => ($plansByBrand[$b->id] ?? collect())->take(100)->map(fn (ContentPlan $p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'pillar' => $p->contentPillar?->name,
                    'content_types' => $p->contentTypeKeys(),
                    'excerpt' => RichText::excerpt($p->brief, 130),
                ])->values()->all(),
            ])->values()->all(),
            'prefillBrandId' => $prefillBrand !== null && $brands->contains('id', $prefillBrand) ? $prefillBrand : null,
            'starterTemplates' => StrategyDeck::starterTemplates(),
            'knowledgeCategories' => config('content.knowledge_categories'),
            'statuses' => collect(StrategyDeck::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'periodTypes' => collect(StrategyDeck::PERIOD_TYPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'abilities' => [
                'canEdit' => $deck === null || $user->can('update', $deck),
                'canDelete' => $deck !== null && $user->can('delete', $deck),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function presentDeck(StrategyDeck $deck): array
    {
        return [
            'id' => $deck->id,
            'brand_id' => $deck->brand_id,
            'title' => $deck->title,
            'subtitle' => $deck->subtitle ?? '',
            'status' => $deck->status,
            'status_label' => StrategyDeck::STATUSES[$deck->status] ?? ucfirst($deck->status),
            'theme_color' => $deck->theme_color ?? '',
            'period_type' => $deck->period_type,
            'period_start' => $deck->period_start?->format('Y-m-d') ?? '',
            'period_end' => $deck->period_end?->format('Y-m-d') ?? '',
            'sections' => StrategyDeck::sanitizeSections($deck->sections ?? []),
            'updated_label' => LocalTime::label($deck->updated_at),
        ];
    }

    private function periodLabel(StrategyDeck $deck): string
    {
        $type = StrategyDeck::PERIOD_TYPES[$deck->period_type] ?? ucfirst($deck->period_type);
        if ($deck->period_start && $deck->period_end) {
            return "{$type} · {$deck->period_start->format('d M Y')} – {$deck->period_end->format('d M Y')}";
        }
        if ($deck->period_start) {
            return "{$type} · {$deck->period_start->format('d M Y')}";
        }

        return $type;
    }

    /** @return array<string, mixed> */
    private function validateDeck(Request $request, User $user): array
    {
        $rules = [
            'brand_id' => ['required', 'integer', function ($attr, $val, $fail) use ($user) {
                if (! Brand::query()->creatableBy($user)->whereKey((int) $val)->exists()) {
                    $fail('Choose one of your brands.');
                }
            }],
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'status' => ['required', Rule::in(array_keys(StrategyDeck::STATUSES))],
            'theme_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'period_type' => ['required', Rule::in(array_keys(StrategyDeck::PERIOD_TYPES))],
            'period_start' => ['nullable', 'date_format:Y-m-d'],
            'period_end' => ['nullable', 'date_format:Y-m-d'],
            'sections' => ['present', 'array'],
        ];

        if ($request->filled('period_start') && $request->filled('period_end')) {
            $rules['period_end'][] = 'after_or_equal:period_start';
        }

        return $request->validate($rules);
    }

    private function fillAndSave(StrategyDeck $deck, array $data): void
    {
        $deck->brand_id = (int) $data['brand_id'];
        $deck->title = trim((string) $data['title']);
        $deck->subtitle = filled($data['subtitle'] ?? null) ? trim((string) $data['subtitle']) : null;
        $deck->status = $data['status'];
        $deck->theme_color = filled($data['theme_color'] ?? null) ? strtolower((string) $data['theme_color']) : null;
        $deck->period_type = $data['period_type'];
        $deck->period_start = filled($data['period_start'] ?? null) ? $data['period_start'] : null;
        $deck->period_end = filled($data['period_end'] ?? null) ? $data['period_end'] : null;
        $deck->sections = StrategyDeck::sanitizeSections($data['sections']);
        $deck->save();
    }
}
