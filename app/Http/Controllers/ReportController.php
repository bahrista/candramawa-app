<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Support\Reports;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Content Report (everything the person can see) and Team Performance (brands the person manages). */
class ReportController extends Controller
{
    public function index(): RedirectResponse
    {
        return redirect()->route('reports.content');
    }

    public function content(Request $request): Response
    {
        $filters = $this->filters($request);
        $plans = Reports::plans($request->user(), $filters);

        return Inertia::render('Reports/Content', [
            'filters' => $filters,
            'brands' => $this->brands($request, false),
            'report' => Reports::content($plans),
        ]);
    }

    public function team(Request $request): Response
    {
        $filters = $this->filters($request);
        $plans = Reports::plans($request->user(), $filters, managedOnly: true);

        return Inertia::render('Reports/Team', [
            'filters' => $filters,
            'brands' => $this->brands($request, true),
            'report' => Reports::team($plans),
        ]);
    }

    /** @return array{brand: ?int, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $data = $request->validate([
            'brand' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return ['brand' => isset($data['brand']) ? (int) $data['brand'] : null, 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null];
    }

    private function brands(Request $request, bool $managed): array
    {
        $query = $managed ? Brand::query()->creatableBy($request->user()) : Brand::query()->visibleTo($request->user());

        return $query->orderBy('name')->get(['id', 'name'])->map(fn (Brand $b) => ['id' => $b->id, 'name' => $b->name])->all();
    }
}
