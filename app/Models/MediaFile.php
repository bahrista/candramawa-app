<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['brand_id', 'name', 'original_name', 'size'])]
class MediaFile extends Model
{
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withTrashed();
    }

    public function url(): string
    {
        return '/content-media/'.$this->name;
    }

    /** True while a content plan still points at this photo. */
    public function inUse(): bool
    {
        return ContentPlanPost::query()
            ->where('media_links', 'like', '%'.$this->name.'%')
            ->orWhere('thread', 'like', '%'.$this->name.'%')
            ->exists();
    }
}
