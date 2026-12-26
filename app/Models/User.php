<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

// role, is_active, approval_status, must_change_password, created_by and avatar_path are intentionally NOT
// mass assignable. They must be set explicitly by authorised code.
#[Fillable(['name', 'username', 'email', 'password', 'job_title', 'whatsapp'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_SUPERADMIN = 'superadmin';

    public const ROLE_USER = 'user';

    /** Admin permissions a role can grant. */
    public const PERMISSIONS = [
        'users.manage' => 'Manage users (create, edit, approve, deactivate)',
        'settings.manage' => 'Change general and email settings',
        'activity.view' => 'View the activity log',
    ];

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PENDING = 'pending';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_confirmed_at' => 'datetime',
            'appearance' => 'array',
        ];
    }

    public function mediaFiles(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by');
    }

    public function agencies(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Agency::class, 'agency_user')->withTimestamps();
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isPending(): bool
    {
        return $this->approval_status === self::STATUS_PENDING;
    }

    private ?Role $roleModel = null;

    public function roleRecord(): ?Role
    {
        return $this->roleModel ??= Role::query()->where('slug', $this->role)->first();
    }

    public function roleName(): string
    {
        return $this->roleRecord()?->name ?? ucfirst((string) $this->role);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        if ($this->isSuperadmin()) {
            return array_keys(self::PERMISSIONS);
        }

        return $this->roleRecord()?->grants() ?? [];
    }

    public function hasPermission(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** Superadmins plus anyone whose role grants the permission. */
    public function scopeWithPermission(Builder $query, string $permission): Builder
    {
        return $query->where(fn ($q) => $q->where('role', self::ROLE_SUPERADMIN)
            ->orWhereIn('role', Role::query()->whereJsonContains('permissions', $permission)->select('slug')));
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN;
    }

    /** Usernames are always stored lowercase. */
    public function setUsernameAttribute(string $value): void
    {
        $this->attributes['username'] = mb_strtolower(trim($value));
    }

    /** Empty email is stored as NULL so the unique index allows many blanks. */
    public function setEmailAttribute(?string $value): void
    {
        $value = $value === null ? null : trim($value);
        $this->attributes['email'] = $value === '' ? null : $value;
    }

    /** Empty job title is stored as NULL. */
    public function setJobTitleAttribute(?string $value): void
    {
        $value = $value === null ? null : trim($value);
        $this->attributes['job_title'] = $value === '' ? null : $value;
    }

    /** URL of the avatar image (served by an authenticated route), or null. */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return route('avatars.show', $this).'?v='.($this->updated_at?->timestamp ?? 0);
    }

    public function backgroundUrl(): ?string
    {
        if (! $this->background_path) {
            return null;
        }

        return route('profile.appearance.background.show').'?v='.($this->updated_at?->timestamp ?? 0);
    }

    /**
     * Personal theme, accent color and background settings (scoped strictly to this user).
     *
     * @return array{theme: string, accent: ?string, bg_type: string, bg_preset: ?string, bg_overlay: int, bg_blur: int, glass: bool, header_opacity: int, sidebar_opacity: int, card_opacity: int, background_url: ?string}
     */
    public function appearanceSettings(): array
    {
        $raw = is_array($this->appearance) ? $this->appearance : [];
        $bgType = in_array($raw['bg_type'] ?? null, ['none', 'preset', 'image'], true) ? $raw['bg_type'] : 'none';
        if ($bgType === 'image' && ! $this->background_path) {
            $bgType = 'none';
        }
        $glass = (bool) ($raw['glass'] ?? false);
        $defaultOpacity = $glass ? 80 : 100;

        return [
            'theme' => in_array($raw['theme'] ?? null, ['dark', 'light', 'system'], true) ? $raw['theme'] : 'dark',
            'accent' => is_string($raw['accent'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', $raw['accent']) ? strtolower($raw['accent']) : null,
            'bg_type' => $bgType,
            'bg_preset' => is_string($raw['bg_preset'] ?? null) ? $raw['bg_preset'] : null,
            'bg_overlay' => max(0, min(90, (int) ($raw['bg_overlay'] ?? 65))),
            'bg_blur' => max(0, min(20, (int) ($raw['bg_blur'] ?? 0))),
            'glass' => $glass,
            'header_opacity' => max(10, min(100, (int) ($raw['header_opacity'] ?? $defaultOpacity))),
            'sidebar_opacity' => max(10, min(100, (int) ($raw['sidebar_opacity'] ?? $defaultOpacity))),
            'card_opacity' => max(10, min(100, (int) ($raw['card_opacity'] ?? $defaultOpacity))),
            'background_url' => $this->backgroundUrl(),
        ];
    }

    /**
     * Normalise a WhatsApp number to international format (+62...).
     * "0812-3456-789" and "62812..." both become "+62812...". Returns null for blank.
     */
    public static function normaliseWhatsapp(?string $value): ?string
    {
        $value = preg_replace('/[\s\-().]/', '', (string) $value);

        if ($value === '') {
            return null;
        }
        if (str_starts_with($value, '+')) {
            return $value;
        }
        if (str_starts_with($value, '00')) {
            return '+'.substr($value, 2);
        }
        if (str_starts_with($value, '0')) {
            return '+62'.substr($value, 1);
        }
        if (str_starts_with($value, '62')) {
            return '+'.$value;
        }

        return $value;
    }

    /** Log this user out everywhere by deleting all their sessions. */
    public function endAllSessions(): void
    {
        DB::table('sessions')->where('user_id', $this->id)->delete();
    }

    public static function activeSuperadminCount(): int
    {
        return static::where('role', self::ROLE_SUPERADMIN)->where('is_active', true)->count();
    }
}
