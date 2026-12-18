<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An agency sits above brands: its members manage every brand assigned to it. */
#[Fillable(['name', 'description'])]
class Agency extends Model
{
    public function brands(): HasMany
    {
        return $this->hasMany(Brand::class);
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'agency_user')->withTimestamps();
    }

    /** Agencies a person manages (all of them for a Superadmin). */
    public static function managedBy(User $user)
    {
        return static::query()->when(! $user->isSuperadmin(),
            fn ($q) => $q->whereIn('id', $user->agencies()->select('agencies.id')));
    }
}
