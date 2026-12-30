<?php

namespace App\Models;

use App\Support\TrombinoscopeLeger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'club_id',
    'requested_by',
    'trombinoscope',
    'note',
    'statut',
    'decision_motif',
    'decided_by',
    'decided_at',
])]
class ClubBureauRequest extends Model
{
    public const STATUS_PENDING = 'en_attente';

    public const STATUS_APPROVED = 'acceptee';

    public const STATUS_REJECTED = 'refusee';

    protected $table = 'club_bureau_requests';

    public function scopeLeger(Builder $query): Builder
    {
        return $query->select([
            'id', 'created_at', 'updated_at',
            ...array_values(array_diff($this->getFillable(), ['trombinoscope'])),
            TrombinoscopeLeger::colonne(),
        ]);
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query instanceof Builder ? $query->leger() : $this->newQuery()->leger(), $value, $field);
    }

    protected function casts(): array
    {
        return [
            'club_id' => 'integer',
            'trombinoscope' => 'array',
            'decided_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }
}
