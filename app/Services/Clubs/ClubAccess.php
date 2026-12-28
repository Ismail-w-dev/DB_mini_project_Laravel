<?php

namespace App\Services\Clubs;

use App\Enums\SanctionCapability;
use App\Models\ClubSanction;
use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Who may do what with a club. A club has no account: people act on it from their own.
 *
 * - administration: everything (create/edit/delete clubs, assign sponsors, manage mandates and bureau roles);
 * - responsable vie estudiantine: view clubs and manage ordinary members;
 * - the club's marraine/parrain: view their assigned club(s) and manage ordinary members;
 * - current président(e), vice-président(e), secrétaire général(e): ordinary members;
 * - other members: read only.
 */
class ClubAccess
{
    /** Normalized bureau functions that may add and remove members. */
    private const MEMBER_MANAGERS = [
        'president',
        'presidente',
        'vice-president',
        'vice-presidente',
        'secretaire general',
        'secretaire generale',
    ];

    public function isStaff(User $user): bool
    {
        return in_array($user->role, [User::ROLE_ADMINISTRATION, User::ROLE_RESPONSABLE], true);
    }

    public function canCreate(User $user): bool
    {
        return AdminRoles::canManageClubs($user);
    }

    public function isSponsor(User $user, object $club): bool
    {
        return $user->role === User::ROLE_MARRAIN_PARRAIN && $club->id_utilisateur === $user->id_utilisateur;
    }

    public function isPresident(User $user, object $club): bool
    {
        if ($user->role !== User::ROLE_ETUDIANT) {
            return false;
        }

        return $this->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('b.id_club', $club->id_club)
            ->where('ap.id_utilisateur', $user->id_utilisateur)
            ->pluck('ap.fonction')
            ->contains(fn (?string $fonction): bool => \App\Support\Fonctions::estPresident($fonction));
    }

    /** Restricts a query on "club as c" to the clubs the user may open. */
    public function visibleTo(Builder $query, User $user): Builder
    {
        if ($this->isStaff($user)) {
            return $query;
        }

        $id = $user->id_utilisateur;

        if ($user->role === User::ROLE_MARRAIN_PARRAIN) {
            return $query->where('c.id_utilisateur', $id);
        }

        return $query->where(fn (Builder $q) => $q
            ->whereExists(fn (Builder $s) => $s->from('adherer as ad')->whereColumn('ad.id_club', 'c.id_club')->where('ad.id_utilisateur', $id))
            ->orWhereExists(fn (Builder $s) => $this->currentBureau($s->from('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->whereColumn('b.id_club', 'c.id_club')
                ->where('ap.id_utilisateur', $id)));
    }

    /** A bureau is current while its mandate is 'actif' and today falls inside it (same rule as the dashboard). */
    public function currentBureau(Builder $query): Builder
    {
        return $query
            ->where('b.statut_mandat', 'actif')
            ->whereDate('b.date_debut_mandat', '<=', today())
            ->where(fn (Builder $q) => $q->whereNull('b.date_fin_mandat')->orWhereDate('b.date_fin_mandat', '>=', today()));
    }

    /**
     * What the user may do on this club right now, sanctions included.
     *
     * @return array{edit: bool, assign_sponsor: bool, delete: bool, manage_members: bool, add_members: bool, manage_bureau: bool}
     */
    public function abilities(User $user, object $club): array
    {
        $staff = $this->isStaff($user);
        $sponsor = $this->isSponsor($user, $club);

        $officer = false;
        if (! $staff && ! $sponsor) {
            $functions = $this->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->where('b.id_club', $club->id_club)
                ->where('ap.id_utilisateur', $user->id_utilisateur)
                ->pluck('ap.fonction');

            $officer = $functions->contains(
                fn (?string $fonction) => in_array(
                    Str::lower(Str::ascii(Str::squish((string) $fonction))),
                    self::MEMBER_MANAGERS,
                    true,
                ),
            );
        }

        // The administration's sanctions stop the club's own people, not the staff.
        $sanctions = $staff ? collect() : $this->sanctions((int) $club->id_club);
        $blocked = fn (SanctionCapability $capability) => ! $staff && $sanctions->contains(
            fn (ClubSanction $s) => $s->type === ClubSanction::TYPE_SUSPENSION || in_array($capability->value, $s->capabilities ?? [], true),
        );
        $suspended = ! $staff && $sanctions->contains('type', ClubSanction::TYPE_SUSPENSION);

        $clubAdmin = AdminRoles::canManageClubs($user);
        $manageMembers = ($staff || $sponsor || $officer) && ! $suspended;
        $president = ! $staff && ! $sponsor && $this->isPresident($user, $club);

        return [
            'edit' => $clubAdmin,
            'assign_sponsor' => $clubAdmin,
            'delete' => $clubAdmin,
            'manage_members' => $manageMembers,
            'add_members' => $manageMembers && ! $blocked(SanctionCapability::RecruitMembers),
            'manage_bureau' => $clubAdmin,
            'propose_bureau_change' => $president && ! $suspended,
            'review_bureau_change' => $sponsor || ($clubAdmin && $club->id_utilisateur === null),
        ];
    }

    /** @var array<int, Collection<int, ClubSanction>> */
    private array $sanctions = [];

    /**
     * @return Collection<int, ClubSanction>
     */
    public function sanctions(int $clubId): Collection
    {
        return $this->sanctions[$clubId] ??= ClubSanction::active()->where('club_id', $clubId)->get();
    }
}
