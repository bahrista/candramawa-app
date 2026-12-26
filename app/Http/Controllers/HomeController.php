<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\ActivityLog;
use App\Models\Agency;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Present;
use App\Support\Workspace;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $plans = fn () => ContentPlan::query()->visibleTo($user)->inWorkspace();

        $byStatus = $plans()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        $overdue = $plans()
            ->whereNotNull('deadline_at')->where('deadline_at', '<', now())
            ->whereIn('status', [ContentStatus::Draft->value, ContentStatus::InProduction->value])
            ->count();

        $upcoming = $plans()
            ->whereNotNull('publish_at')->where('publish_at', '>=', now())
            ->with('brand')
            ->orderBy('publish_at')->limit(5)->get()
            ->map(fn (ContentPlan $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'status_label' => $p->status->label(),
                'brand' => Present::brand($p->brand),
                'publish_label' => LocalTime::label($p->publish_at),
            ])->all();

        $workspace = Workspace::current($request);
        $brandOverview = null;
        $agencyOverview = null;

        $activeBrand = null;
        if ($workspace && $workspace['type'] === 'brand') {
            $activeBrand = Brand::query()->with('agency:id,name')->visibleTo($user)->find($workspace['id']);
        } elseif ($workspace === null && ! $user->isSuperadmin()) {
            $visible = Brand::query()->with('agency:id,name')->visibleTo($user)->limit(2)->get();
            if ($visible->count() === 1) {
                $activeBrand = $visible->first();
            }
        }

        if ($activeBrand) {
            $brandOverview = [
                'id' => $activeBrand->id,
                'name' => $activeBrand->name,
                'description' => $activeBrand->description,
                'color' => $activeBrand->color,
                'logo_url' => $activeBrand->logoUrl(),
                'agency' => $activeBrand->agency?->name,
                'team_count' => $activeBrand->members()->distinct('user_id')->count('user_id'),
                'pillars_count' => $activeBrand->pillars()->whereNull('archived_at')->count(),
                'knowledge_count' => $activeBrand->knowledgeItems()->count(),
                'products_count' => $activeBrand->products()->count(),
                'assets_count' => $activeBrand->digitalAssets()->count(),
            ];
        } elseif ($workspace && $workspace['type'] === 'agency') {
            $agency = Agency::managedBy($user)->find($workspace['id']);
            if ($agency) {
                $agencyBrands = Brand::query()->withCount('contentPlans')->visibleTo($user)
                    ->where('agency_id', $agency->id)->orderBy('name')->get();
                $agencyOverview = [
                    'id' => $agency->id,
                    'name' => $agency->name,
                    'description' => $agency->description,
                    'color' => $agency->color ?: Agency::DEFAULT_COLOR,
                    'logo_url' => $agency->logoUrl(),
                    'members_count' => $agency->members()->count(),
                    'brands_count' => $agencyBrands->count(),
                    'brands' => $agencyBrands->map(fn (Brand $b) => [
                        'id' => $b->id,
                        'name' => $b->name,
                        'color' => $b->color,
                        'logo_url' => $b->logoUrl(),
                        'plans_count' => $b->content_plans_count,
                    ])->all(),
                ];
            }
        }

        return Inertia::render('Home', [
            'stats' => [
                'brands' => Brand::query()->visibleTo($user)->inWorkspace()->count(),
                'plans' => (int) $byStatus->sum(),
                'overdue' => $overdue,
                'this_week' => $plans()->whereBetween('publish_at', [now(), now()->addDays(7)])->count(),
                'by_status' => collect(ContentStatus::cases())->map(fn ($s) => [
                    'value' => $s->value, 'label' => $s->label(), 'total' => (int) ($byStatus[$s->value] ?? 0),
                ])->all(),
            ],
            'upcoming' => $upcoming,
            'brandOverview' => $brandOverview,
            'agencyOverview' => $agencyOverview,
            'admin' => $user->hasPermission('users.manage') || $user->hasPermission('activity.view') ? [
                'pending' => $user->hasPermission('users.manage')
                    ? User::query()->where('approval_status', User::STATUS_PENDING)->count() : 0,
                'recent' => $user->hasPermission('activity.view')
                    ? ActivityLog::query()->with('user:id,name')->orderByDesc('id')->limit(5)->get()
                        ->map(fn (ActivityLog $a) => [
                            'id' => $a->id, 'when' => LocalTime::label($a->created_at),
                            'user' => $a->user?->name, 'description' => $a->description,
                        ])->all()
                    : null,
            ] : null,
        ]);
    }
}
