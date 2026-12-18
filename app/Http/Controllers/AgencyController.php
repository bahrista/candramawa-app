<?php

namespace App\Http\Controllers;

use App\Models\Agency;
use App\Models\Brand;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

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
