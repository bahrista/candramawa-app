<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Brand;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\Media;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Agencies sit above brands. Only a Superadmin creates them and decides which brands and people belong. */
class AgencyController extends Controller
{
    public function index(): Response
    {
        $agencies = Agency::query()->withCount(['brands', 'members'])->orderBy('name')->get()
            ->map(fn (Agency $a) => $a->only(['id', 'name', 'description', 'brands_count', 'members_count']));

        return Inertia::render('Agencies/Index', ['agencies' => $agencies]);
    }

    public function create(): Response
    {
        return $this->form(new Agency);
    }

    public function edit(Agency $agency): Response
    {
        return $this->form($agency);
    }

    public function store(Request $request): RedirectResponse
    {
        $agency = new Agency($this->validated($request));
        $agency->created_by = $request->user()->id;

        DB::transaction(function () use ($agency, $request) {
            $agency->save();
            $this->sync($agency, $request);
        });
        ActivityLog::record('agency.created', "Created agency {$agency->name}");

        return redirect()->route('agencies.index')->with('success', "Agency {$agency->name} created.");
    }

    public function update(Request $request, Agency $agency): RedirectResponse
    {
        $agency->fill($this->validated($request));

        DB::transaction(function () use ($agency, $request) {
            $agency->save();
            $this->sync($agency, $request);
        });
        ActivityLog::record('agency.updated', "Updated agency {$agency->name}");

        return redirect()->route('agencies.index')->with('success', 'Agency updated.');
    }

    public function show(Request $request, Agency $agency): Response
    {
        abort_unless($agency->canBeViewedBy($request->user()), 403);

        $tab = in_array($request->query('tab'), ['profile', 'settings'], true) ? $request->query('tab') : 'profile';
        $agency->load(['members' => fn ($q) => $q->orderBy('name')])->loadCount('brands');
        $canManage = $request->user()->isSuperadmin();

        return Inertia::render('Agencies/Show', [
            'agency' => [
                'id' => $agency->id,
                'name' => $agency->name,
                'description' => $agency->description,
                'color' => $agency->color ?: Agency::DEFAULT_COLOR,
                'logo_url' => $agency->logoUrl(),
                'brands_count' => $agency->brands_count,
                'members_count' => $agency->members->count(),
            ],
            'tab' => $tab,
            'canManage' => $canManage,
            'members' => $agency->members->map(fn (User $u) => Present::person($u) + ['is_active' => $u->is_active])->values()->all(),
            'users' => $canManage
                ? User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'job_title', 'avatar_path', 'updated_at'])
                    ->map(fn (User $u) => Present::person($u))->all()
                : [],
        ]);
    }

    public function logo(Request $request, Agency $agency): StreamedResponse
    {
        abort_unless($agency->canBeViewedBy($request->user()), 403);
        abort_unless($agency->logo_path && Media::disk()->exists($agency->logo_path), 404);

        return Media::disk()->response($agency->logo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateProfile(Request $request, Agency $agency): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'logo' => [
                'nullable',
                File::image()->types(['jpg', 'jpeg', 'png', 'webp'])->max(Media::maxKb())
                    ->dimensions(Rule::dimensions()->maxWidth(4000)->maxHeight(4000)),
            ],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $agency->fill([
            'name' => trim($data['name']),
            'description' => filled($data['description'] ?? null) ? trim($data['description']) : null,
            'color' => $data['color'] ?? null,
        ]);

        $old = $agency->logo_path;
        if ($request->hasFile('logo')) {
            $agency->logo_path = Media::disk()->putFile('agency-logos', $request->file('logo'));
        } elseif ($request->boolean('remove_logo')) {
            $agency->logo_path = null;
        }

        $agency->save();

        if ($old && $old !== $agency->logo_path && Media::disk()->exists($old)) {
            Media::disk()->delete($old);
        }

        ActivityLog::record('agency.updated', "Updated agency {$agency->name}");

        return redirect()->route('agencies.show', ['agency' => $agency, 'tab' => 'profile'])
            ->with('success', 'Agency profile updated.');
    }

    public function updateMembers(Request $request, Agency $agency): RedirectResponse
    {
        $data = $request->validate([
            'members' => ['present', 'array'],
            'members.*' => ['integer', 'exists:users,id'],
        ]);

        $agency->members()->sync(array_unique(array_map('intval', $data['members'])));
        ActivityLog::record('agency.updated', "Updated team for agency {$agency->name}");

        return back()->with('success', 'Agency team updated.');
    }

    public function attachBrand(Request $request, Agency $agency): RedirectResponse
    {
        $data = $request->validate([
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
        ]);

        $brand = Brand::query()->findOrFail((int) $data['brand_id']);
        $brand->agency_id = $agency->id;
        $brand->save();

        ActivityLog::record('agency.updated', "Added brand {$brand->name} to {$agency->name}");

        return back()->with('success', "Brand {$brand->name} added to {$agency->name}.");
    }

    public function destroy(Agency $agency): RedirectResponse
    {
        // The brands stay; they just no longer belong to an agency (foreign key sets agency_id to null).
        $name = $agency->name;
        $agency->delete();
        ActivityLog::record('agency.deleted', "Deleted agency {$name}");

        return redirect()->route('agencies.index')->with('success', "Agency {$name} deleted. Its brands were kept.");
    }

    private function form(Agency $agency): Response
    {
        $agency->exists && $agency->load('members:id');

        return Inertia::render('Agencies/Form', [
            'agency' => $agency->exists ? $agency->only(['id', 'name', 'description']) + [
                'members' => $agency->members->pluck('id')->all(),
                'brands' => $agency->brands()->pluck('id')->all(),
            ] : null,
            'users' => User::query()->where('is_active', true)->orderBy('name')->get()->map(fn (User $u) => Present::person($u))->all(),
            // A brand belongs to one agency, so those of other agencies are shown with their agency name.
            'brands' => Brand::query()->with('agency:id,name')->orderBy('name')->get()->map(fn (Brand $b) => [
                'id' => $b->id, 'name' => $b->name,
                'other_agency' => $b->agency_id && $b->agency_id !== $agency->id ? $b->agency?->name : null,
            ])->all(),
        ]);
    }

    /** @return array{name: string, description: ?string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'members' => ['present', 'array'],
            'members.*' => ['integer', 'exists:users,id'],
            'brands' => ['present', 'array'],
            'brands.*' => ['integer', 'exists:brands,id'],
        ]);

        return ['name' => trim($data['name']), 'description' => filled($data['description'] ?? null) ? trim($data['description']) : null];
    }

    private function sync(Agency $agency, Request $request): void
    {
        $agency->members()->sync(array_unique(array_map('intval', $request->input('members', []))));

        $brandIds = array_unique(array_map('intval', $request->input('brands', [])));
        Brand::query()->where('agency_id', $agency->id)->whereNotIn('id', $brandIds)->update(['agency_id' => null]);
        Brand::query()->whereIn('id', $brandIds)->update(['agency_id' => $agency->id]);
    }
}
