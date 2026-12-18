<?php

namespace App\Support;

use App\Models\Agency;
use App\Models\Brand;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * The workspace picked in the header: everything (null), one agency, or one brand. Kept in the session and
 * only narrows the lists, dashboard and reports. Direct links to a brand the person may open still work.
 */
final class Workspace
{
    /** @return array{type: string, id: int, name: string}|null */
    public static function current(?Request $request = null): ?array
    {
        $request ??= request();
        $user = $request->user();
        if (! $user || ! $request->hasSession()) {
            return null;
        }
        if ($request->attributes->has('workspace')) {
            return $request->attributes->get('workspace');
        }

        $chosen = $request->session()->get('workspace');
        $found = null;
        if (is_array($chosen) && isset($chosen['type'], $chosen['id'])) {
            $found = match ($chosen['type']) {
                'agency' => ($a = Agency::managedBy($user)->find($chosen['id'])) ? ['type' => 'agency', 'id' => $a->id, 'name' => $a->name] : null,
                'brand' => ($b = Brand::query()->visibleTo($user)->find($chosen['id'])) ? ['type' => 'brand', 'id' => $b->id, 'name' => $b->name] : null,
                default => null,
            };
        }
        $request->attributes->set('workspace', $found);

        return $found;
    }

    /** Brand ids inside the workspace, or null when no workspace is picked (everything). @return list<int>|null */
    public static function brandIds(?User $user = null): ?array
    {
        $w = self::current();
        if (! $w) {
            return null;
        }
        if ($w['type'] === 'brand') {
            return [$w['id']];
        }

        $query = Brand::query()->where('agency_id', $w['id']);
        $user ??= request()->user();

        return $user ? $query->visibleTo($user)->pluck('id')->all() : [];
    }
}
