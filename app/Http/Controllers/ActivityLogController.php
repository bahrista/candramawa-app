<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Support\ActivityLog as Log;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request): Response
    {
        $type = $request->query('type');
        $type = is_string($type) && array_key_exists($type, Log::TYPES) ? $type : null;

        $entries = ActivityLog::query()
            ->with('user:id,name,username')
            ->when($type, fn ($q) => $q->where(fn ($q) => $q->where('action', $type)->orWhere('action', 'like', $type.'.%')))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ActivityLog $a) => [
                'id' => $a->id,
                'when' => LocalTime::label($a->created_at),
                'user' => $a->user?->name,
                'action' => $a->action,
                'description' => $a->description,
                'ip' => $a->ip_address,
            ]);

        return Inertia::render('Settings/Activity', [
            'entries' => $entries,
            'type' => $type,
            'types' => Log::TYPES,
        ]);
    }
}
