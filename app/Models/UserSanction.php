<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'created_by', 'type', 'capabilities', 'reason', 'expires_at', 'revoked_at', 'revoked_by', 'revoke_reason'])]
class UserSanction extends Model
{
    public const TYPE_SUSPENSION = 'suspension';

    public const TYPE_RESTRICTION = 'restriction';

    /**
     * Monotonic generation counter bumped whenever any UserSanction is saved or deleted,
     * so request-level memoization on User models never serves stale sanctions.
     */
    public static int $cacheVersion = 0;

    protected static function booted(): void
    {
        static::saved(static function (): void {
            static::$cacheVersion++;
        });

        static::deleted(static function (): void {
            static::$cacheVersion++;
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query
            ->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    protected function casts(): array
    {
        return [
            'capabilities' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
