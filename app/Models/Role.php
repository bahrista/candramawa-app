<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A role is a name plus a list of admin permissions. Brand and content access still follows brand
 * membership; roles only gate the administration areas listed in User::PERMISSIONS.
 */
class Role extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean'];
    }

    /** @param array{name: string, description: ?string, permissions: list<string>} $data */
    public function fillFrom(array $data): void
    {
        $this->name = $data['name'];
        $this->description = $data['description'];
        $this->permissions = $data['permissions'];
    }

    public function isSuperadmin(): bool
    {
        return $this->slug === User::ROLE_SUPERADMIN;
    }

    /** @return list<string> */
    public function grants(): array
    {
        return $this->isSuperadmin() ? array_keys(User::PERMISSIONS) : array_values($this->permissions ?? []);
    }

    /** @return list<string> */
    public static function slugs(): array
    {
        return static::query()->pluck('slug')->all();
    }

    /**
     * Roles this person may hand out: never one with more permissions than they have themselves,
     * and Superadmin only by a Superadmin.
     *
     * @return Collection<int, Role>
     */
    public static function assignableBy(User $actor)
    {
        $mine = $actor->permissions();

        return static::query()->orderBy('id')->get()->filter(
            fn (Role $r) => $actor->isSuperadmin() || (! $r->isSuperadmin() && array_diff($r->grants(), $mine) === []),
        )->values();
    }
}
