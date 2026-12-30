<?php

namespace App\Models;

use App\Support\TrombinoscopeLeger;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'applicant_id',
    'nom',
    'categorie',
    'email_club',
    'description',
    'demande_pdf_name',
    'demande_pdf_size',
    'demande_pdf_content',
    'trombinoscope',
    'statut',
    'decision_motif',
    'decided_by',
    'decided_at',
    'sponsor_id',
    'proposed_sponsor_id',
    'sponsor_accepted_at',
    'sponsor_decision_motif',
    'created_club_id',
    'approval_reference',
    'approval_pdf_content',
    'approval_pdf_size',
    'approval_signature_base64',
    'approval_sent_at',
    'approval_sent_by',
])]
class ClubCreationRequest extends Model
{
    public const STATUS_PENDING_SPONSOR = 'en_attente_parrain';

    public const STATUS_REJECTED_SPONSOR = 'refusee_parrain';

    public const STATUS_PENDING = 'en_attente';

    public const STATUS_APPROVED = 'acceptee';

    public const STATUS_REJECTED = 'refusee';

    private const LOURDES = ['demande_pdf_content', 'approval_pdf_content', 'approval_signature_base64'];

    protected $table = 'club_creation_requests';

    public function scopeLeger(Builder $query): Builder
    {
        return $query->select([
            'id', 'created_at', 'updated_at',
            ...array_values(array_diff($this->getFillable(), [...self::LOURDES, 'trombinoscope'])),
            TrombinoscopeLeger::colonne(),
        ]);
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query instanceof Builder ? $query->leger() : $this->newQuery()->leger(), $value, $field);
    }

    public function contenu(string $colonne): ?string
    {
        return static::query()->whereKey($this->getKey())->toBase()->value($colonne);
    }

    protected function casts(): array
    {
        return [
            'trombinoscope' => 'array',
            'demande_pdf_size' => 'integer',
            'approval_pdf_size' => 'integer',
            'created_club_id' => 'integer',
            'sponsor_accepted_at' => 'datetime',
            'decided_at' => 'datetime',
            'approval_sent_at' => 'datetime',
        ];
    }

    public function proposedSponsor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_sponsor_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applicant_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sponsor_id', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approval_sent_by', 'id_utilisateur')->withoutGlobalScope(User::ACTIVE_SCOPE);
    }
}
