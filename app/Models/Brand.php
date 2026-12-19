<?php

namespace App\Models;

use App\Enums\BrandRole;
use App\Support\Workspace;
use Database\Factories\BrandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

// logo_path, created_by and deleted_by are intentionally NOT mass assignable.
#[Fillable(['name', 'description', 'color'])]
class Brand extends Model
{
    /** @use HasFactory<BrandFactory> */
    use HasFactory;

    use SoftDeletes;

    public const DEFAULT_COLOR = '#2271b1';

    protected $hidden = ['storage', 'previous_storage'];

    protected function casts(): array
    {
        return ['storage' => 'encrypted:array', 'previous_storage' => 'encrypted:array', 'content_media_upload' => 'boolean'];
    }

    /** The brand's own S3 disk definition when it has a complete one; null means the app-wide Media Storage. */
    public function storageDisk(): ?array
    {
        return static::diskFromConfig($this->storage);
    }

    /** The bucket the files came from while a move to new storage is unfinished (kept readable, never deleted). */
    public function previousStorageDisk(): ?array
    {
        return static::diskFromConfig($this->previous_storage);
    }

    public static function diskFromConfig(mixed $s): ?array
    {
        if (! is_array($s) || blank($s['bucket'] ?? null) || blank($s['key'] ?? null) || blank($s['secret'] ?? null)) {
            return null;
        }

        return [
            'driver' => 's3',
            'key' => $s['key'],
            'secret' => $s['secret'],
            'region' => ($s['region'] ?? null) ?: 'auto',
            'bucket' => $s['bucket'],
            'endpoint' => ($s['endpoint'] ?? null) ?: null,
            'use_path_style_endpoint' => (bool) ($s['path_style'] ?? false),
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ];
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function isManagedByAgencyOf(User $user): bool
    {
        return $this->agency_id !== null && $user->agencies()->whereKey($this->agency_id)->exists();
    }

    public function digitalAssets(): HasMany
    {
        return $this->hasMany(BrandDigitalAsset::class)->orderBy('id');
    }

    public function mediaFiles(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    /** Files held by this brand: its logo, product photos and the photos uploaded to its content plans. */
    public function filePaths(): array
    {
        return array_values(array_filter([
            $this->logo_path,
            ...$this->products()->pluck('photo_path')->all(),
            ...$this->mediaFiles()->pluck('name')->map(fn ($n) => 'content-media/'.$n)->all(),
        ]));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(BrandMember::class);
    }

    public function pillars(): HasMany
    {
        return $this->hasMany(BrandContentPillar::class)->orderBy('name');
    }

    public function knowledgeItems(): HasMany
    {
        return $this->hasMany(BrandKnowledgeItem::class)->orderBy('title');
    }

    public function products(): HasMany
    {
        return $this->hasMany(BrandProduct::class)->orderBy('name');
    }

    public function contentPlans(): HasMany
    {
        return $this->hasMany(ContentPlan::class);
    }

    /** Brands a person belongs to (created, or on the team), or all of them for a Superadmin. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isSuperadmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhereIn('id', BrandMember::query()->select('brand_id')->where('user_id', $user->id))
            ->orWhereIn('agency_id', $user->agencies()->select('agencies.id')));
    }

    /** Narrow to the workspace picked in the header (no-op when none). */
    public function scopeInWorkspace(Builder $query): Builder
    {
        $ids = Workspace::brandIds();

        return $ids === null ? $query : $query->whereIn($query->getModel()->getTable().'.id', $ids);
    }

    /** Brands a person may plan content for: their own, or where they are Brand Owner / Content Manager. */
    public function scopeCreatableBy(Builder $query, User $user): Builder
    {
        if ($user->isSuperadmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('created_by', $user->id)
            ->orWhereIn('id', BrandMember::query()->select('brand_id')->where('user_id', $user->id)
                ->whereIn('role', [BrandRole::BrandOwner->value, BrandRole::ContentManager->value]))
            ->orWhereIn('agency_id', $user->agencies()->select('agencies.id')));
    }

    /** @param  BrandRole|list<BrandRole>|null  $roles  null means "any role" */
    public function hasMember(User $user, BrandRole|array|null $roles = null): bool
    {
        $roles = $roles === null ? null : array_map(
            fn (BrandRole $r) => $r->value,
            is_array($roles) ? $roles : [$roles],
        );

        if ($this->relationLoaded('members')) {
            return $this->members->contains(fn (BrandMember $m) => $m->user_id === $user->id
                && ($roles === null || in_array($m->role->value, $roles, true)));
        }

        return $this->members()->where('user_id', $user->id)
            ->when($roles, fn ($q) => $q->whereIn('role', $roles))->exists();
    }

    public function setNameAttribute(string $value): void
    {
        $this->attributes['name'] = trim($value);
    }

    public function setDescriptionAttribute(?string $value): void
    {
        $value = $value === null ? null : trim($value);
        $this->attributes['description'] = $value === '' ? null : $value;
    }

    public function setColorAttribute(?string $value): void
    {
        $this->attributes['color'] = $value ? strtolower($value) : self::DEFAULT_COLOR;
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return route('brands.logo', $this).'?v='.($this->updated_at?->timestamp ?? 0);
    }
}
