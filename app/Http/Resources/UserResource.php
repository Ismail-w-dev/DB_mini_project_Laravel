<?php

namespace App\Http\Resources;

use App\Models\User;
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
            'email_verified' => $this->hasVerifiedEmail(),
            'tel' => $this->tel,
            'role' => $this->role,
            'created_at' => $this->created_at,
            'etudiant' => $this->etudiant?->only(['apogee', 'niveau']),
        ];
    }
}
