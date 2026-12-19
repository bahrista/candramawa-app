<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** A content type added by a Superadmin; it shows under "Other" in the content type picker (key custom_{id}). */
#[Fillable(['label', 'has_text', 'max_media'])]
class CustomContentType extends Model
{
    protected function casts(): array
    {
        return ['has_text' => 'boolean'];
    }

    public function key(): string
    {
        return 'custom_'.$this->id;
    }

    public function inUse(): bool
    {
        return ContentPlanPost::query()->where('content_type', $this->key())->exists();
    }
}
