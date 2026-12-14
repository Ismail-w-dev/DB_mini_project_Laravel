<?php

namespace App\Http\Resources;

use App\Models\User;
use App\Support\EmailChange;
use App\Support\EmailMask;
use App\Support\NameChangeCooldown;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_utilisateur,
            'prenom' => $this->prenom,
            'nom' => $this->nom,
            'email' => $this->email,
            'masked_email' => EmailMask::format($this->email),
            'email_verified' => $this->hasVerifiedEmail(),
            'tel' => $this->tel,
            'role' => $this->role,
            'is_institutional' => $this->isInstitutional(),
            'is_demo' => $this->isDemo(),
            'can_change_email' => ! $this->isInstitutional() && ! $this->isDemo(),
            'name_change_available_at' => NameChangeCooldown::nextAllowedAt($this->resource)?->toIso8601String(),
            'pending_email_change' => EmailChange::pendingFor($this->resource),
            'created_at' => $this->created_at,
            'etudiant' => $this->role === User::ROLE_ETUDIANT
                ? $this->etudiant?->only(['apogee', 'niveau'])
                : null,
        ];
    }
}
