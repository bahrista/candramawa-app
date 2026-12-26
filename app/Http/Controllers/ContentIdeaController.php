<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\Brand;
use App\Models\BrandContentPillar;
use App\Models\BrandKnowledgeItem;
use App\Models\BrandProduct;
use App\Models\ContentIdea;
use App\Models\ContentPlan;
use App\Models\User;
use App\Rules\MediaLink;
use App\Support\ActivityLog;
use App\Support\ContentTypes;
use App\Support\LocalTime;
use App\Support\Media;
use App\Support\Present;
use App\Support\RichText;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ContentIdeaController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $text = fn (string $k) => is_scalar($request->query($k)) ? trim((string) $request->query($k)) : '';

        $filters = [
            'search' => $text('search'),
            'brand' => ctype_digit($text('brand')) ? (int) $text('brand') : null,
            'status' => array_key_exists($text('status'), ContentIdea::STATUSES) ? $text('status') : null,
            'content_type' => ContentTypes::find($text('content_type'))['key'] ?? null,
            'mine' => $request->boolean('mine'),
        ];

        $base = ContentIdea::query()->visibleTo($user)->inWorkspace()
            ->when($filters['search'] !== '', function ($q) use ($filters) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['search']).'%';
                $q->where(fn ($q) => $q->where('title', 'like', $like)
                    ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like)));
            })
            ->when($filters['brand'], fn ($q, $id) => $q->where('brand_id', $id))
            ->when($filters['content_type'], fn ($q, $type) => $q->whereJsonContains('content_types', $type))
            ->when($filters['mine'], fn ($q) => $q->where('created_by', $user->id));

        $counts = (clone $base)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $ideas = (clone $base)
            ->when($filters['status'], fn ($q, $s) => $q->where('status', $s))
            ->with(['brand', 'contentPillar:id,name', 'creator:id,name,avatar_path,updated_at'])
            ->latest('updated_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ContentIdea $idea) => [
                'id' => $idea->id,
                'title' => $idea->title,
                'status' => $idea->status,
                'status_label' => ContentIdea::STATUSES[$idea->status] ?? ucfirst($idea->status),
                'brand' => Present::brand($idea->brand),
                'content_pillar' => $idea->contentPillar?->name,
                'content_types' => $idea->contentTypeKeys(),
                'excerpt' => RichText::excerpt($idea->brief, 130),
                'creator' => Present::person($idea->creator),
                'updated_label' => LocalTime::label($idea->updated_at),
                'converted_content_plan_id' => $idea->converted_content_plan_id,
                'can_edit' => $user->can('update', $idea),
                'can_delete' => $user->can('delete', $idea),
            ]);

        return Inertia::render('Ideas/Index', [
            'ideas' => $ideas,
            'filters' => $filters,
            'counts' => [
                'all' => (int) $counts->sum(),
                ...collect(ContentIdea::STATUSES)->mapWithKeys(fn ($label, $key) => [$key => (int) ($counts[$key] ?? 0)])->all(),
            ],
            'statuses' => collect(ContentIdea::STATUSES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
            'contentTypes' => ContentTypes::tree('social'),
            'brands' => Brand::query()
                ->whereIn('id', ContentIdea::query()->visibleTo($user)->inWorkspace()->select('brand_id'))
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

        return Inertia::render('Ideas/Editor', $this->editorProps($request->user(), null, $prefill));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateIdea($request, $request->user());

        $idea = new ContentIdea;
        $idea->created_by = $request->user()->id;
        $this->fillAndSave($idea, $data);

        ActivityLog::record('content_idea.created', "Created idea “{$idea->title}”", $idea);

        return redirect()->route('ideas.show', $idea)->with('success', 'Idea saved.');
    }

    public function show(Request $request, ContentIdea $contentIdea): Response
    {
        $this->authorize('view', $contentIdea);

        return Inertia::render('Ideas/Editor', $this->editorProps($request->user(), $contentIdea));
    }

    public function update(Request $request, ContentIdea $contentIdea): RedirectResponse
    {
        $this->authorize('update', $contentIdea);

        $data = $this->validateIdea($request, $request->user(), $contentIdea);
        $this->fillAndSave($contentIdea, $data, $contentIdea->status === 'converted');

        ActivityLog::record('content_idea.updated', "Updated idea “{$contentIdea->title}”", $contentIdea);

        return redirect()->route('ideas.show', $contentIdea)->with('success', 'Idea updated.');
    }

    public function convertToContentPlan(Request $request, ContentIdea $contentIdea): RedirectResponse
    {
        $this->authorize('update', $contentIdea);
        abort_unless(Brand::query()->creatableBy($request->user())->whereKey($contentIdea->brand_id)->exists(), 403);

        if ($contentIdea->converted_content_plan_id && ContentPlan::query()->whereKey($contentIdea->converted_content_plan_id)->exists()) {
            return redirect()->route('content-plans.show', $contentIdea->converted_content_plan_id)
                ->with('success', 'Idea was already converted to this Content Plan.');
        }

        $plan = DB::transaction(function () use ($request, $contentIdea) {
            $plan = new ContentPlan;
            $plan->content_manager_id = $request->user()->id;
            $plan->status = ContentStatus::Draft;
            $plan->brand_id = $contentIdea->brand_id;
            $plan->title = $contentIdea->title;
            $plan->content_pillar_id = $contentIdea->content_pillar_id;
            $plan->brief = $contentIdea->brief;
            $plan->brief_references = $contentIdea->brief_references ?? [];
            $plan->deadline_mode = ContentPlan::DEADLINE_AUTO;
            $plan->save();

            $posts = is_array($contentIdea->posts) ? $contentIdea->posts : [];
            foreach ($contentIdea->contentTypeKeys() as $key) {
                $input = $posts[$key] ?? [];
                $type = ContentTypes::find($key);
                $hasText = $type ? $type['has_text'] : true;

                $plan->posts()->create([
                    'content_type' => $key,
                    'media_links' => $input['media_links'] ?? [],
                    'caption' => $hasText ? ($input['caption'] ?? null) : null,
                    'tags' => $hasText ? ($input['tags'] ?? []) : [],
                    'note' => $input['note'] ?? null,
                    'thread' => ($type['thread_max'] ?? 0) > 0 ? ($input['thread'] ?? []) : [],
                    'variants' => $hasText && ($type['variants_max'] ?? 0) > 0 ? ($input['variants'] ?? []) : [],
                ]);
            }

            $contentIdea->status = 'converted';
            $contentIdea->converted_content_plan_id = $plan->id;
            $contentIdea->save();

            return $plan;
        });

        ActivityLog::record('content_idea.converted', "Converted idea “{$contentIdea->title}” to Content Plan", $contentIdea);

        return redirect()->route('content-plans.show', $plan)->with('success', 'Idea converted to draft Content Plan.');
    }

    public function destroy(ContentIdea $contentIdea): RedirectResponse
    {
        $this->authorize('delete', $contentIdea);

        $title = $contentIdea->title;
        $contentIdea->delete();

        return redirect()->route('ideas.index')->with('success', "Idea \"{$title}\" deleted.");
    }

    /** @return array<string, mixed> */
    private function editorProps(User $user, ?ContentIdea $idea, ?int $prefillBrand = null): array
    {
        $brands = Brand::query()->creatableBy($user)->orderBy('name')->get();
        if ($idea !== null && ! $brands->contains('id', $idea->brand_id)) {
            $brands->push($idea->brand);
        }
        $brands->load(['pillars', 'knowledgeItems', 'products']);

        $hasNonSocial = false;
        if ($idea !== null) {
            foreach ($idea->contentTypeKeys() as $key) {
                if ((ContentTypes::find($key)['category'] ?? 'social') !== 'social') {
                    $hasNonSocial = true;
                    break;
                }
            }
        }

        return [
            'idea' => $idea ? $this->present($idea) : null,
            'brands' => $brands->map(fn (Brand $b) => [
                ...Present::brand($b),
                'can_manage' => $user->can('manageAssets', $b),
                'media_upload' => (bool) $b->content_media_upload,
                'pillars' => $b->pillars
                    ->filter(fn ($p) => ! $p->isArchived() || $p->id === $idea?->content_pillar_id)
                    ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'archived' => $p->isArchived()])
                    ->values()->all(),
                'knowledge' => $b->knowledgeItems->map(fn ($k) => ['id' => $k->id, 'title' => $k->title, 'category' => $k->category])->values()->all(),
                'products' => $b->products->where('is_active', true)->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'type' => $p->type])->values()->all(),
            ])->values()->all(),
            'prefillBrandId' => $prefillBrand !== null && $brands->contains('id', $prefillBrand) ? $prefillBrand : null,
            'contentTypes' => $hasNonSocial ? ContentTypes::tree() : ContentTypes::tree('social'),
            'statuses' => [
                ['value' => 'draft', 'label' => 'Draft'],
                ['value' => 'ready', 'label' => 'Ready'],
                ['value' => 'archived', 'label' => 'Archived'],
            ],
            'abilities' => [
                'canEdit' => $idea === null || $user->can('update', $idea),
                'canDelete' => $idea !== null && $user->can('delete', $idea),
                'canConvert' => $idea !== null && $user->can('update', $idea) && Brand::query()->creatableBy($user)->whereKey($idea->brand_id)->exists(),
            ],
            'limits' => ['tags' => config('content.max_tags'), 'references' => config('content.max_references'), 'media_mb' => Media::maxMb()],
            'timezone' => ['name' => config('content.timezone'), 'abbr' => LocalTime::abbreviation()],
        ];
    }

    /** @return array<string, mixed> */
    private function present(ContentIdea $idea): array
    {
        $idea->loadMissing('convertedContentPlan:id,title,status');
        $rawPosts = is_array($idea->posts) ? $idea->posts : [];
        $posts = [];
        foreach ($idea->contentTypeKeys() as $key) {
            $post = $rawPosts[$key] ?? [];
            $posts[$key] = [
                'media_links' => $post['media_links'] ?? [],
                'caption' => $post['caption'] ?? '',
                'tags' => $post['tags'] ?? [],
                'note' => $post['note'] ?? '',
                'thread' => $post['thread'] ?? [],
                'variants' => $post['variants'] ?? [],
            ];
        }

        return [
            'id' => $idea->id,
            'brand_id' => $idea->brand_id,
            'title' => $idea->title,
            'status' => $idea->status,
            'status_label' => ContentIdea::STATUSES[$idea->status] ?? ucfirst($idea->status),
            'content_pillar_id' => $idea->content_pillar_id,
            'content_types' => $idea->contentTypeKeys(),
            'brief' => RichText::toEditable($idea->brief) ?? '',
            'brief_references' => $this->resolveReferences($idea),
            'posts' => (object) $posts,
            'converted_content_plan' => $idea->convertedContentPlan ? [
                'id' => $idea->convertedContentPlan->id,
                'title' => $idea->convertedContentPlan->title,
            ] : null,
            'updated_label' => LocalTime::label($idea->updated_at),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function resolveReferences(ContentIdea $idea): array
    {
        $items = array_map(
            fn ($item) => is_string($item) ? ['kind' => 'link', 'url' => $item] : $item,
            $idea->brief_references ?? [],
        );

        $ids = fn (string $kind) => collect($items)->where('kind', $kind)->pluck('id')->all();
        $sources = [
            'knowledge' => BrandKnowledgeItem::query()->where('brand_id', $idea->brand_id)->whereIn('id', $ids('knowledge'))->get()->keyBy('id'),
            'product' => BrandProduct::query()->where('brand_id', $idea->brand_id)->whereIn('id', $ids('product'))->get()->keyBy('id'),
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

    /** @return array<string, mixed> */
    private function validateIdea(Request $request, User $user, ?ContentIdea $existing = null): array
    {
        $cleanList = fn ($values): array => array_values(array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : '', is_array($values) ? $values : []),
            fn (string $v) => $v !== '',
        ));

        $cleanTags = fn ($tags): array => array_values(array_unique(array_filter(
            array_map(function ($t) {
                $t = is_string($t) ? trim($t) : '';
                if ($t !== '' && ! preg_match('/^[#@]/', $t)) {
                    $t = '#'.$t;
                }

                return $t;
            }, is_array($tags) ? $tags : []),
            fn (string $t) => $t !== '' && $t !== '#' && $t !== '@',
        )));

        $posts = [];
        foreach ((array) $request->input('posts', []) as $key => $post) {
            if (! is_array($post)) {
                continue;
            }
            $thread = [];
            foreach (is_array($post['thread'] ?? null) ? $post['thread'] : [] as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $c = is_string($entry['caption'] ?? null) ? trim($entry['caption']) : '';
                $m = $cleanList($entry['media_links'] ?? []);
                if ($c !== '' || $m !== []) {
                    $thread[] = ['caption' => $c, 'media_links' => $m];
                }
            }
            $posts[$key] = [
                'media_links' => $cleanList($post['media_links'] ?? []),
                'caption' => is_string($post['caption'] ?? null) ? $post['caption'] : null,
                'tags' => $cleanTags($post['tags'] ?? []),
                'note' => is_string($post['note'] ?? null) ? $post['note'] : null,
                'thread' => $thread,
                'variants' => $cleanList($post['variants'] ?? []),
            ];
        }

        $refs = [];
        foreach (is_array($request->input('brief_references')) ? $request->input('brief_references') : [] as $r) {
            if (! is_array($r)) {
                continue;
            }
            $kind = $r['kind'] ?? null;
            if ($kind === 'link' && filled($r['url'] ?? null)) {
                $refs[] = ['kind' => 'link', 'url' => trim((string) $r['url'])];
            } elseif (in_array($kind, ['knowledge', 'product'], true) && is_numeric($r['id'] ?? null)) {
                $refs[] = ['kind' => $kind, 'id' => (int) $r['id']];
            }
        }

        $request->merge([
            'content_types' => $cleanList($request->input('content_types', [])),
            'brief' => RichText::clean(is_string($request->input('brief')) ? $request->input('brief') : null),
            'brief_references' => $refs,
            'posts' => $posts,
        ]);

        $allowedStatuses = $existing?->status === 'converted'
            ? ['draft', 'ready', 'converted', 'archived']
            : ['draft', 'ready', 'archived'];

        $brandId = (int) $request->input('brand_id');
        $selectedTypes = ContentTypes::order($request->input('content_types', []));

        $rules = [
            'brand_id' => ['required', 'integer', function ($attr, $val, $fail) use ($user) {
                if (! Brand::query()->creatableBy($user)->whereKey((int) $val)->exists()) {
                    $fail('Choose one of your brands.');
                }
            }],
            'title' => ['required', 'string', 'max:255'],
            'status' => ['nullable', Rule::in($allowedStatuses)],
            'content_pillar_id' => ['nullable', 'integer', function ($attr, $val, $fail) use ($brandId) {
                if (! BrandContentPillar::query()->where('brand_id', $brandId)->whereKey((int) $val)->exists()) {
                    $fail('Choose one of this brand\'s content pillars.');
                }
            }],
            'content_types' => ['nullable', 'array'],
            'content_types.*' => ['distinct', Rule::in(ContentTypes::keys())],
            'brief' => ['nullable', 'string', 'max:60000', RichText::maxLength(10000)],
            'brief_references' => ['nullable', 'array', 'max:'.config('content.max_references')],
            'brief_references.*.kind' => ['required', Rule::in(['link', 'knowledge', 'product'])],
            'brief_references.*.url' => ['required_if:brief_references.*.kind,link', 'nullable', 'url:http,https', 'max:500'],
            'brief_references.*.id' => ['required_if:brief_references.*.kind,knowledge,product', 'nullable', 'integer'],
            'posts' => ['nullable', 'array'],
        ];

        foreach ($selectedTypes as $key) {
            $type = ContentTypes::find($key);
            $p = "posts.$key";
            $rules["$p.media_links"] = ['nullable', 'array', 'max:'.$type['max_media']];
            $rules["$p.media_links.*"] = ['string', 'max:500', new MediaLink];
            $rules["$p.note"] = ['nullable', 'string', 'max:2000'];

            if ($type['has_text']) {
                $rules["$p.caption"] = ['nullable', 'string', 'max:'.$type['caption_limit']];
                $rules["$p.tags"] = ['nullable', 'array', 'max:'.config('content.max_tags')];
                $rules["$p.tags.*"] = ['string', 'max:100', 'regex:/^[#@][\p{L}\p{N}_.]+$/u'];
                if ($type['thread_max'] > 0) {
                    $rules["$p.thread"] = ['nullable', 'array', 'max:'.($type['thread_max'] - 1)];
                    $rules["$p.thread.*.caption"] = ['nullable', 'string', 'max:'.$type['caption_limit']];
                    $rules["$p.thread.*.media_links"] = ['nullable', 'array', 'max:'.$type['max_media']];
                    $rules["$p.thread.*.media_links.*"] = ['string', 'max:500', new MediaLink];
                }
                if ($type['variants_max'] > 0) {
                    $rules["$p.variants"] = ['nullable', 'array', 'max:'.($type['variants_max'] - 1)];
                    $rules["$p.variants.*"] = ['string', 'max:'.$type['caption_limit']];
                }
            }
        }

        $validated = $request->validate($rules);

        // Verify knowledge & product references belong to the chosen brand.
        $wanted = ['knowledge' => [], 'product' => []];
        foreach ($validated['brief_references'] ?? [] as $i => $ref) {
            if (isset($wanted[$ref['kind'] ?? ''])) {
                $wanted[$ref['kind']][$i] = (int) ($ref['id'] ?? 0);
            }
        }
        $validKnowledge = BrandKnowledgeItem::query()->where('brand_id', $brandId)->whereIn('id', $wanted['knowledge'])->pluck('id')->all();
        $validProduct = BrandProduct::query()->where('brand_id', $brandId)->whereIn('id', $wanted['product'])->pluck('id')->all();
        foreach ($wanted['knowledge'] as $i => $id) {
            if (! in_array($id, $validKnowledge, true)) {
                abort(422, 'Reference does not belong to selected brand.');
            }
        }
        foreach ($wanted['product'] as $i => $id) {
            if (! in_array($id, $validProduct, true)) {
                abort(422, 'Reference does not belong to selected brand.');
            }
        }

        return $validated;
    }

    private function fillAndSave(ContentIdea $idea, array $data, bool $keepConverted = false): void
    {
        $types = ContentTypes::order($data['content_types'] ?? []);
        $posts = [];
        foreach ($types as $key) {
            $input = $data['posts'][$key] ?? [];
            $type = ContentTypes::find($key);
            $hasText = $type ? $type['has_text'] : true;
            $posts[$key] = [
                'media_links' => $input['media_links'] ?? [],
                'caption' => $hasText ? ($input['caption'] ?? '') : '',
                'tags' => $hasText ? ($input['tags'] ?? []) : [],
                'note' => $input['note'] ?? '',
                'thread' => ($type['thread_max'] ?? 0) > 0 ? ($input['thread'] ?? []) : [],
                'variants' => $hasText && ($type['variants_max'] ?? 0) > 0 ? ($input['variants'] ?? []) : [],
            ];
        }

        $idea->brand_id = (int) $data['brand_id'];
        $idea->title = trim((string) $data['title']);
        $idea->status = $keepConverted ? 'converted' : ($data['status'] ?? 'draft');
        $idea->content_pillar_id = filled($data['content_pillar_id'] ?? null) ? (int) $data['content_pillar_id'] : null;
        $idea->brief = $data['brief'] ?? null;
        $idea->brief_references = array_map(
            fn (array $r) => $r['kind'] === 'link'
                ? ['kind' => 'link', 'url' => $r['url']]
                : ['kind' => $r['kind'], 'id' => (int) $r['id']],
            $data['brief_references'] ?? [],
        );
        $idea->content_types = $types;
        $idea->posts = $posts;
        $idea->save();
    }
}
