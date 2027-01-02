<?php

namespace App\Support;

use App\Models\User;

final class AdminRoles
{
    public const DIRECTEUR = 'directeur';

    public const ADJOINT_VIE_ETUDIANTE = 'adjoint_vie_etudiante';

    public const ADJOINT_FORMATION = 'adjoint_formation';

    public const SECRETAIRE_GENERAL = 'secretaire_general';

    public const CHEF_SERVICE_FINANCIER = 'chef_service_financier';

    public const ADJOINT_PARTENARIAT = 'adjoint_partenariat';

    public const ADJOINT_RECHERCHE = 'adjoint_recherche';

    /** @var array<string, string> */
    public const LABELS = [
        self::DIRECTEUR => 'Directeur de l’ENSET Mohammedia',
        self::ADJOINT_VIE_ETUDIANTE => 'Directrice adjointe — Vie étudiante, entrepreneuriat et insertion',
        self::ADJOINT_FORMATION => 'Directeur adjoint — Formation et affaires estudiantines',
        self::SECRETAIRE_GENERAL => 'Secrétaire générale — Affaires administratives et logistique',
        self::CHEF_SERVICE_FINANCIER => 'Cheffe du service financier',
        self::ADJOINT_PARTENARIAT => 'Directeur adjoint — Formation tout au long de la vie et partenariat',
        self::ADJOINT_RECHERCHE => 'Directeur adjoint — Recherche et coopération',
    ];

    /**
     * Scoped administrative capabilities per official ENSET Mohammedia organigramme role.
     *
     * @var array<string, list<string>>
     */
    public const PERMISSIONS = [
        self::DIRECTEUR => [
            'roster', 'archives', 'users', 'user_profiles', 'clubs', 'club_requests',
            'messages', 'announcement', 'reports', 'audit', 'spaces',
        ],
        self::ADJOINT_VIE_ETUDIANTE => [
            'user_profiles', 'clubs', 'club_requests', 'reports', 'messages', 'audit',
        ],
        self::ADJOINT_FORMATION => [
            'roster', 'archives', 'users', 'messages', 'audit',
        ],
        self::SECRETAIRE_GENERAL => [
            'users', 'archives', 'announcement', 'messages', 'reports', 'audit', 'spaces',
        ],
        self::CHEF_SERVICE_FINANCIER => [
            'reports', 'messages', 'audit',
        ],
        self::ADJOINT_PARTENARIAT => [
            'reports', 'messages', 'audit',
        ],
        self::ADJOINT_RECHERCHE => [
            'reports', 'messages', 'audit',
        ],
    ];

    /**
     * Official ENSET Mohammedia administrative office holders (from enset-media.ac.ma/organigrame).
     *
     * @var list<array{admin_role: string, prenom: string, nom: string, email_local: string}>
     */
    public const OFFICIAL_ACCOUNTS = [
        ['admin_role' => self::DIRECTEUR, 'prenom' => 'Omar', 'nom' => 'Bouattane', 'email_local' => 'directeur'],
        ['admin_role' => self::ADJOINT_VIE_ETUDIANTE, 'prenom' => 'Nezha', 'nom' => 'Benmousa', 'email_local' => 'vie.etudiante'],
        ['admin_role' => self::ADJOINT_FORMATION, 'prenom' => 'Khalifa', 'nom' => 'Mansouri', 'email_local' => 'formation'],
        ['admin_role' => self::SECRETAIRE_GENERAL, 'prenom' => 'Bouchra', 'nom' => 'Himer', 'email_local' => 'secretaire.generale'],
        ['admin_role' => self::CHEF_SERVICE_FINANCIER, 'prenom' => 'Hajar', 'nom' => 'Madinzi', 'email_local' => 'service.financier'],
        ['admin_role' => self::ADJOINT_PARTENARIAT, 'prenom' => 'Mohamed', 'nom' => 'Rafik', 'email_local' => 'partenariat'],
        ['admin_role' => self::ADJOINT_RECHERCHE, 'prenom' => 'Abdelhadi', 'nom' => 'Raihani', 'email_local' => 'recherche'],
    ];

    public static function effectiveRole(User $user): ?string
    {
        if (! $user->isAdministration()) {
            return null;
        }

        $role = $user->admin_role;

        return is_string($role) && array_key_exists($role, self::PERMISSIONS)
            ? $role
            : self::DIRECTEUR;
    }

    public static function label(User $user): ?string
    {
        $role = self::effectiveRole($user);

        return $role !== null ? __(self::LABELS[$role]) : null;
    }

    /**
     * @return list<string>
     */
    public static function permissions(User $user): array
    {
        $role = self::effectiveRole($user);
        if ($role !== null) {
            return self::PERMISSIONS[$role];
        }

        if ($user->role === User::ROLE_RESPONSABLE) {
            return ['club_requests'];
        }

        return [];
    }

    public static function can(User $user, string $permission): bool
    {
        return in_array($permission, self::permissions($user), true);
    }

    /**
     * Editing someone else's name, phone and photo. One's own account goes through the account page (password
     * required), demo accounts are frozen, and only the director may edit an administration account.
     */
    public static function canEditProfile(User $actor, User $target): bool
    {
        return self::can($actor, 'user_profiles')
            && $actor->getKey() !== $target->getKey()
            && ! $target->isDemo()
            && (! $target->isAdministration() || self::effectiveRole($actor) === self::DIRECTEUR);
    }

    public static function canDecideClubRequests(User $user): bool
    {
        return self::can($user, 'club_requests');
    }

    public static function canManageClubs(User $user): bool
    {
        return $user->isAdministration() && self::can($user, 'clubs');
    }

    /**
     * The Responsable Vie Estudiantine, a post held by the deputy director for Student Life.
     */
    public static function isVieEstudiantine(User $user): bool
    {
        return $user->role === User::ROLE_RESPONSABLE || self::effectiveRole($user) === self::ADJOINT_VIE_ETUDIANTE;
    }

    public static function canManageAde(User $user): bool
    {
        return self::canManageClubs($user) || $user->role === User::ROLE_RESPONSABLE;
    }
}
