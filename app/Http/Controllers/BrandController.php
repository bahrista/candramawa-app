<?php

namespace App\Http\Controllers;

use App\Enums\BrandRole;
use App\Enums\ContentStatus;
use App\Http\Requests\BrandRequest;
use App\Support\ActivityLog;
use App\Models\Agency;
use App\Models\Brand;
use App\Models\BrandDigitalAsset;
use App\Models\BrandMember;
use App\Models\ContentPlan;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Media;
use App\Support\Present;
use App\Support\RichText;
use App\Support\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BrandController extends Controller
{
    private const TABS = ['overview', 'profile', 'team', 'pillars', 'knowledge', 'products', 'assets', 'settings'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $search = trim((string) $request->query('search', ''));

        $brands = Brand::query()
            ->with(['creator:id,name', 'agency:id,name'])
            ->visibleTo($user)
            ->inWorkspace()
            ->when($search !== '', fn ($q) => $q->where(
                'name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'
            ))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString()
            ->through(fn (Brand $b) => $this->present($b) + [
                'creator' => $b->creator?->name,
                'can_update' => $user->can('update', $b),
            ]);

        $workspace = Workspace::current($request);
        $attachableBrands = $workspace && $workspace['type'] === 'agency' && $user->isSuperadmin()
            ? Brand::query()->with('agency:id,name')
                ->where(fn ($q) => $q->whereNull('agency_id')->orWhere('agency_id', '!=', $workspace['id']))
                ->orderBy('name')->get(['id', 'name', 'agency_id'])
                ->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name, 'agency' => $b->agency?->name])->all()
            : [];

        return Inertia::render('Brands/Index', [
            'brands' => $brands,
            'filters' => ['search' => $search],
            'deletedCount' => $this->deletable($user)->count(),
            'attachableBrands' => $attachableBrands,
        ]);
    }

    public function create(Request $request): Response
    {
        $requested = $request->query('agency');
        $workspace = Workspace::current($request);
        $candidateId = $requested !== null && $requested !== ''
            ? (int) $requested
            : ($workspace && $workspace['type'] === 'agency' ? (int) $workspace['id'] : null);
        $agencyId = $candidateId && Agency::query()->whereKey($candidateId)->exists() ? $candidateId : null;

        return Inertia::render('Brands/Create', [
            'defaultColor' => Brand::DEFAULT_COLOR,
            'agencyId' => $agencyId,
            'agencies' => Agency::query()->orderBy('name')->get(['id', 'name'])->all(),
        ]);
    }

    public function store(BrandRequest $request): RedirectResponse
    {
        $brand = new Brand($request->safe()->only(['name', 'description', 'color']));
        $brand->agency_id = $request->validated('agency_id') ?: null;
        $brand->created_by = $request->user()->id;

        if ($request->hasFile('logo')) {
            $brand->logo_path = Media::disk()->putFile('brand-logos', $request->file('logo'));
        }

        DB::transaction(function () use ($brand, $request) {
            $brand->save();

            // The person who creates a brand starts as its Brand Owner; the team can be changed later.
            BrandMember::create(['brand_id' => $brand->id, 'user_id' => $request->user()->id, 'role' => BrandRole::BrandOwner]);
        });

        return redirect()->route('brands.show', ['brand' => $brand, 'tab' => 'team'])
            ->with('success', "Brand {$brand->name} created. Add its team, content pillars and knowledge next.");
    }

    public function show(Request $request, Brand $brand): Response
    {
        $this->authorize('view', $brand);

        $user = $request->user();
        $canUpdate = $user->can('update', $brand);
        $canManageStorage = $user->can('manageStorage', $brand);
        $canDelete = $user->can('delete', $brand);

        $requestedTab = $request->query('tab');
        $tab = in_array($requestedTab, self::TABS, true) ? $requestedTab : 'overview';

        $brand->load([
            'members.user',
            'pillars' => fn ($q) => $q->withCount('contentPlans'),
            'knowledgeItems',
            'products',
            'digitalAssets',
        ]);

        $team = [];
        foreach (BrandRole::cases() as $role) {
            $team[$role->value] = $brand->members
                ->filter(fn (BrandMember $m) => $m->role === $role && $m->user !== null)
                ->map(fn (BrandMember $m) => Present::person($m->user) + ['is_active' => $m->user->is_active])
                ->values()->all();
        }

        $plans = ContentPlan::query()->visibleTo($user)->where('brand_id', $brand->id)
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Brands/Show', [
            'brand' => $this->present($brand) + [
                'created_by' => $brand->creator?->name,
                'created_label' => LocalTime::label($brand->created_at),
            ],
            'tab' => $tab,
            'abilities' => [
                'update' => $canUpdate,
                'manageAssets' => $user->can('manageAssets', $brand),
                'createContent' => $user->can('createContent', $brand),
                'manageStorage' => $canManageStorage,
                'delete' => $canDelete,
            ],
            'storage' => $canManageStorage ? [
                'driver' => $brand->storageDisk() ? 's3' : 'default',
                'key' => $brand->storage['key'] ?? '',
                'bucket' => $brand->storage['bucket'] ?? '',
                'region' => $brand->storage['region'] ?? '',
                'endpoint' => $brand->storage['endpoint'] ?? '',
                'path_style' => (bool) ($brand->storage['path_style'] ?? false),
                'has_secret' => filled($brand->storage['secret'] ?? null),
                'content_media_upload' => (bool) $brand->content_media_upload,
            ] : null,
            'roles' => array_map(fn (BrandRole $r) => ['value' => $r->value, 'label' => $r->label(), 'description' => $r->description()], BrandRole::cases()),
            'team' => $team,
            'users' => $canUpdate
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'job_title', 'avatar_path', 'updated_at'])
                    ->map(fn (User $u) => Present::person($u))->all()
                : [],
            'pillars' => $brand->pillars->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'archived' => $p->isArchived(),
                'plans' => $p->content_plans_count,
            ])->values()->all(),
            'knowledge' => $brand->knowledgeItems->map(fn ($k) => [
                'id' => $k->id,
                'title' => $k->title,
                'category' => $k->category,
                'excerpt' => RichText::excerpt($k->content),
                'links' => count($k->links ?? []),
                'updated_label' => LocalTime::label($k->updated_at),
                'share_url' => $k->shareUrl(),
            ])->values()->all(),
            'products' => $brand->products->map(fn ($p) => [
                'id' => $p->id,
                'type' => $p->type,
                'name' => $p->name,
                'price' => $p->price,
                'excerpt' => RichText::excerpt($p->description),
                'photo_url' => $p->photoUrl(),
                'is_active' => $p->is_active,
                'share_url' => $p->shareUrl(),
            ])->values()->all(),
            'assets' => $brand->digitalAssets->map(fn ($a) => [
                'id' => $a->id, 'platform' => $a->platform, 'username' => $a->username, 'url' => $a->url, 'note' => $a->note,
            ])->values()->all(),
            'platforms' => BrandDigitalAsset::PLATFORMS,
            'stats' => [
                'plans' => (int) $plans->sum(),
                'in_production' => (int) ($plans[ContentStatus::InProduction->value] ?? 0),
                'in_review' => (int) ($plans[ContentStatus::InReview->value] ?? 0),
                'approved' => (int) ($plans[ContentStatus::Approved->value] ?? 0),
                'published' => (int) ($plans[ContentStatus::Published->value] ?? 0),
            ],
        ]);
    }

    public function edit(Brand $brand): Response
    {
        $this->authorize('update', $brand);

        $user = request()->user();
        $storage = $user->can('manageStorage', $brand) ? [
            'driver' => $brand->storageDisk() ? 's3' : 'default',
            'key' => $brand->storage['key'] ?? '',
            'bucket' => $brand->storage['bucket'] ?? '',
            'region' => $brand->storage['region'] ?? '',
            'endpoint' => $brand->storage['endpoint'] ?? '',
            'path_style' => (bool) ($brand->storage['path_style'] ?? false),
            'has_secret' => filled($brand->storage['secret'] ?? null),
            'content_media_upload' => (bool) $brand->content_media_upload,
        ] : null;

        return Inertia::render('Brands/Edit', ['brand' => $this->present($brand), 'canDelete' => $user->can('delete', $brand), 'storage' => $storage]);
    }

    public function update(BrandRequest $request, Brand $brand): RedirectResponse
    {
        $this->authorize('update', $brand);

        $brand->fill($request->safe()->only(['name', 'description', 'color']));
        $old = $brand->logo_path;

        if ($request->hasFile('logo')) {
            $brand->logo_path = Media::forBrand($brand)->putFile('brand-logos', $request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            $brand->logo_path = null;
        }

        $brand->save();

        if ($old && $old !== $brand->logo_path) {
            Media::forgetBrandFile($brand, $old);
        }

        return redirect()->route('brands.show', $brand)->with('success', 'Brand updated.');
    }

    /** Move the brand to "Deleted brands". Its content plans disappear from the lists until it is restored. */
    public function destroy(Request $request, Brand $brand): RedirectResponse
    {
        $this->authorize('delete', $brand);

        $brand->forceFill(['deleted_by' => $request->user()->id])->save();
        $brand->delete();

        return redirect()->route('brands.index')->with('success', "“{$brand->name}” moved to Deleted brands. You can restore it there.");
    }

    public function deleted(Request $request): Response
    {
        $user = $request->user();
        $brands = $this->deletable($user)->with('deleter:id,name')->orderByDesc('deleted_at')->get();
        $plans = ContentPlan::query()->withoutGlobalScope('brand_not_deleted')
            ->whereIn('brand_id', $brands->pluck('id'))->selectRaw('brand_id, count(*) as c')->groupBy('brand_id')->pluck('c', 'brand_id');

        return Inertia::render('Brands/Deleted', [
            'brands' => $brands->map(fn (Brand $b) => $this->present($b) + [
                'deleted_at' => LocalTime::label($b->deleted_at),
                'deleted_by' => $b->deleter?->name,
                'plans' => (int) ($plans[$b->id] ?? 0),
                'can_force_delete' => $user->can('forceDelete', $b),
            ])->values(),
        ]);
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $brand = Brand::onlyTrashed()->findOrFail($id);
        $this->authorize('restore', $brand);

        $brand->forceFill(['deleted_by' => null])->save();
        $brand->restore();

        return redirect()->route('brands.show', $brand)->with('success', 'Brand restored.');
    }

    /** Removes the brand, its content plans and its files for good (Superadmin only). */
    public function forceDelete(Request $request, int $id): RedirectResponse
    {
        $brand = Brand::onlyTrashed()->findOrFail($id);
        $this->authorize('forceDelete', $brand);

        $files = $brand->filePaths();
        $name = $brand->name;

        DB::transaction(function () use ($brand) {
            ContentPlan::query()->withoutGlobalScope('brand_not_deleted')->where('brand_id', $brand->id)->get()->each->delete();
            $brand->mediaFiles()->delete();
            $brand->forceDelete();
        });

        foreach ($files as $file) {
            Media::forgetBrandFile($brand, $file);
        }

        return redirect()->route('brands.deleted')->with('success', "“{$name}” was deleted permanently.");
    }

    /** Deleted brands the person may restore: the ones they could edit before. */
    private function deletable(User $user)
    {
        return Brand::onlyTrashed()->visibleTo($user)->where(fn ($q) => $user->isSuperadmin() ? $q : $q
            ->where('created_by', $user->id)
            ->orWhereIn('id', BrandMember::query()->select('brand_id')->where('user_id', $user->id)->where('role', BrandRole::BrandOwner->value))
            ->orWhereIn('agency_id', $user->agencies()->select('agencies.id')));
    }

    /** Who is on the brand, per role. Only brand managers can change it. */
    public function updateTeam(Request $request, Brand $brand): RedirectResponse
    {
        $this->authorize('update', $brand);

        $data = $request->validate([
            'team' => ['present', 'array'], // the whole team; an empty one is allowed
            'team.*' => ['nullable', 'array'],
            'team.*.*' => ['integer', 'exists:users,id'],
        ]);

        $activeIds = User::query()->where('is_active', true)->pluck('id')->all();
        $current = $brand->members()->get()->groupBy(fn (BrandMember $m) => $m->role->value);

        $wanted = [];
        foreach (BrandRole::values() as $role) {
            $wanted[$role] = array_values(array_unique(array_map('intval', $data['team'][$role] ?? [])));
            $already = $current->get($role, collect())->pluck('user_id')->all();

            // Existing members may stay even if they were deactivated; new members must be active.
            foreach ($wanted[$role] as $id) {
                if (! in_array($id, $activeIds, true) && ! in_array($id, $already, true)) {
                    throw ValidationException::withMessages(["team.$role" => 'Only active users can be added to the team.']);
                }
            }
        }

        DB::transaction(function () use ($brand, $wanted, $current) {
            foreach ($wanted as $role => $ids) {
                $already = $current->get($role, collect())->pluck('user_id')->all();

                $brand->members()->where('role', $role)->whereNotIn('user_id', $ids)->delete();

                foreach (array_diff($ids, $already) as $id) {
                    BrandMember::create(['brand_id' => $brand->id, 'user_id' => $id, 'role' => $role]);
                }
            }
        });

        return back()->with('success', 'Team updated.');
    }

    /** Logos are private: only people who may view the brand can load its logo. */
    public function logo(Brand $brand): StreamedResponse
    {
        $this->authorize('view', $brand);
        abort_unless($brand->logo_path, 404);

        return Media::brandResponse($brand, $brand->logo_path, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Give the brand its own S3 bucket, or send it back to the app-wide Media Storage. */
    public function updateStorage(Request $request, Brand $brand): RedirectResponse
    {
        $this->authorize('manageStorage', $brand);

        $data = $request->validate([
            'driver' => ['required', Rule::in(['default', 's3'])],
            'key' => ['nullable', 'string', 'max:255'],
            'secret' => ['nullable', 'string', 'max:255'],
            'bucket' => ['nullable', 'string', 'max:255'],
            'region' => ['nullable', 'string', 'max:60'],
            'endpoint' => ['nullable', 'url', 'max:255'],
            'path_style' => ['nullable', 'boolean'],
            'content_media_upload' => ['nullable', 'boolean'],
        ]);

        // Drive-only brands never store content photos on a server; the files already uploaded stay where they are.
        $brand->content_media_upload = $request->has('content_media_upload') ? (bool) $data['content_media_upload'] : (bool) $brand->content_media_upload;

        $new = null;
        if ($data['driver'] === 's3') {
            $secret = filled($data['secret'] ?? null) ? $data['secret'] : ($brand->storage['secret'] ?? null);
            $missing = [];
            foreach (['key', 'bucket'] as $field) {
                if (blank($data[$field] ?? null)) {
                    $missing[$field] = 'Required for S3 storage.';
                }
            }
            if (blank($secret)) {
                $missing['secret'] = 'Required for S3 storage.';
            }
            if ($missing) {
                throw ValidationException::withMessages($missing);
            }

            $new = [
                'key' => $data['key'], 'secret' => $secret, 'bucket' => $data['bucket'],
                'region' => $data['region'] ?? null, 'endpoint' => $data['endpoint'] ?? null,
                'path_style' => ! empty($data['path_style']),
            ];
        }

        $from = Media::forBrand($brand);
        // Remember the bucket we are leaving: files not copied yet stay readable from it (and it is never emptied).
        $leaving = $brand->storageDisk() ? $brand->storage : $brand->previous_storage;
        $brand->storage = $new;
        $brand->previous_storage = $leaving;
        $brand->save();
        $to = Media::forBrand($brand);

        $message = $new ? "{$brand->name} now has its own S3 storage." : "{$brand->name} uses the shared Media Storage again.";
        if ($brand->storageDisk() !== null || $new === null) {
            [$copied, $failed] = Media::copyBrandFiles($brand, $from, $to);
            $message .= " {$copied} existing file(s) copied (logo, product photos and content media); the old bucket is left untouched.";
            if ($failed) {
                $message .= " {$failed} file(s) could not be copied yet and stay visible from the old storage: save again to retry, or run php artisan media:copy --brand={$brand->id}.";
            } else {
                $brand->previous_storage = null;
                $brand->save();
            }
        }

        ActivityLog::record('brand.storage', "Changed storage of brand {$brand->name} (".($new ? 's3' : 'shared').')');

        return back()->with('success', $message);
    }

    /** Writes, reads and deletes a small file on the brand's saved storage. */
    public function testStorage(Brand $brand): RedirectResponse
    {
        $this->authorize('manageStorage', $brand);

        $config = $brand->storageDisk();
        if ($config === null) {
            return back()->with('success', 'This brand uses the shared Media Storage: nothing to test here.');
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

    private function present(Brand $brand): array
    {
        return $brand->only(['id', 'name', 'description', 'color']) + ['logo_url' => $brand->logoUrl(), 'agency' => $brand->agency?->name];
    }
}
