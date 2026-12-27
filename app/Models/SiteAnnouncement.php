<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['created_by', 'title', 'body', 'level', 'is_active', 'expires_at'])]
class SiteAnnouncement extends Model
{
    public const LEVELS = ['info', 'warning', 'urgent'];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function scopeCurrent(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
        ];
    }
}
