<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

// role is left out on purpose: it must be set explicitly, never from request input.
#[Fillable(['nom', 'prenom', 'email', 'tel', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    public const ROLE_ETUDIANT = 'etudiant';

    public const ROLE_MARRAIN_PARRAIN = 'marrain_parrain';

    public const ROLE_RESPONSABLE = 'responsable_vie_estudiantine';

    public const ROLE_ADMINISTRATION = 'administration';

    protected $primaryKey = 'id_utilisateur';

    public function etudiant(): HasOne
    {
        return $this->hasOne(Etudiant::class, 'id_utilisateur', 'id_utilisateur');
    }

    public const DEMO_DOMAIN = '@demo.enset.test';

    /**
     * Demo accounts share a password published in the README, so nobody may change them from the site.
     */
    public function isDemo(): bool
    {
        return self::isDemoEmail($this->email);
    }

    public static function isDemoEmail(?string $email): bool
    {
        return $email !== null && Str::endsWith(Str::lower($email), self::DEMO_DOMAIN);
    }

    /**
     * Institutional staff accounts (administration, responsable, sponsors) have fixed directory emails
     * and cannot self-change their email address.
     */
    public function isInstitutional(): bool
    {
        return $this->role !== self::ROLE_ETUDIANT;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
