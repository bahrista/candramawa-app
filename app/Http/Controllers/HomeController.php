<?php

namespace App\Http\Controllers;

use App\Enums\ContentStatus;
use App\Models\ActivityLog;
use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;
use App\Support\LocalTime;
use App\Support\Present;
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
