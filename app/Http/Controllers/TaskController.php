<?php

namespace App\Http\Controllers;

use App\Models\ContentPlan;
use App\Support\LocalTime;
use App\Support\Present;
use App\Support\Tasks;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    private const TITLES = [
        'review' => ['Waiting for your review', 'Approve these or send them back with a comment.'],
        'produce' => ['To produce', 'Add media, captions and tags, then submit to review.'],
        'publish' => ['To publish', 'Approved and ready to go live.'],
        'draft' => ['Your drafts', 'Not submitted yet.'],
    ];

    public function index(Request $request): Response
    {
        $user = $request->user();

        $sections = collect(Tasks::KINDS)->map(function (string $kind) use ($user) {
            $plans = Tasks::query($user, $kind)
                ->with(['brand', 'revisions' => fn ($q) => $q->select('id', 'content_plan_id')])
                ->orderByRaw('(deadline_at IS NULL) asc')->orderBy('deadline_at')->orderBy('publish_at')->orderBy('id')
                ->limit(100)->get();

            return [
                'kind' => $kind,
                'title' => self::TITLES[$kind][0],
                'hint' => self::TITLES[$kind][1],
                'plans' => $plans->map(fn (ContentPlan $p) => [
                    'id' => $p->id,
                    'title' => $p->title,
                    'brand' => Present::brand($p->brand),
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'publish_label' => LocalTime::label($p->publish_at),
                    'deadline_label' => LocalTime::label($p->deadline_at),
                    'is_overdue' => $p->isOverdue(),
                    'needs_revision' => $kind === 'produce' && $p->revisions->isNotEmpty(),
                    'href' => "/content-plans/{$p->id}".match ($kind) {
                        'review' => '?view=approval',
                        'publish' => '?view=publisher',
                        'produce' => $p->revisions->isNotEmpty() ? '?view=comment' : '?view=production',
                        default => '',
                    },
                ])->values()->all(),
            ];
        })->filter(fn (array $s) => $s['plans'])->values()->all();

        return Inertia::render('Tasks/Index', ['sections' => $sections]);
    }
}
