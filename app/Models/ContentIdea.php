<?php

namespace App\Models;

use App\Support\ContentTypes;
use App\Support\Workspace;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'brand_id', 'title', 'content_pillar_id', 'status', 'brief', 'brief_references', 'content_types', 'posts',
])]
class ContentIdea extends Model
{
    use HasFactory;

    public const STATUSES = [
        'draft' => 'Draft',
        'ready' => 'Ready',
        'converted' => 'Converted',
        'archived' => 'Archived',
    ];

    protected static function booted(): void
    {
        static::addGlobalScope('brand_not_deleted', fn (Builder $q) => $q->whereIn($q->qualifyColumn('brand_id'), Brand::query()->select('id')));
    }

    protected function casts(): array
    {
        return [
            'brief_references' => 'array',
            'content_types' => 'array',
            'posts' => 'array',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function contentPillar(): BelongsTo
    {
        return $this->belongsTo(BrandContentPillar::class, 'content_pillar_id');
    }

    public function convertedContentPlan(): BelongsTo
    {
        return $this->belongsTo(ContentPlan::class, 'converted_content_plan_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperadmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhereIn('brand_id', Brand::query()->visibleTo($user)->select('id')));
    }

    public function scopeInWorkspace(Builder $query): Builder
    {
        $ids = Workspace::brandIds();

        return $ids === null ? $query : $query->whereIn($query->getModel()->getTable().'.brand_id', $ids);
    }

    /** @return list<string> */
    public function contentTypeKeys(): array
    {
        return ContentTypes::order($this->content_types ?? []);
    }
}
