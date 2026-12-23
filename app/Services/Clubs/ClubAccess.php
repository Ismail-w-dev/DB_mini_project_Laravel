<?php

namespace App\Services\Clubs;

use App\Enums\SanctionCapability;
use App\Models\ClubSanction;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what with a club. A club has no account: people act on it from their own.
 *
 * - administration, responsable vie estudiantine: everything;
 * - the club's marraine/parrain: information, members, bureau and mandates;
 * - current président, vice-président, secrétaire général: members;
 * - other members: read only.
 */
class ClubAccess
{
    /** Bureau functions that may add and remove members. */
    private const MEMBER_MANAGERS = ['Président', 'Vice-président', 'Secrétaire général'];

    public function isStaff(User $user): bool
    {
        return in_array($user->role, [User::ROLE_ADMINISTRATION, User::ROLE_RESPONSABLE], true);
    }

    public function canCreate(User $user): bool
    {
        return $this->isStaff($user) || $user->role === User::ROLE_MARRAIN_PARRAIN;
    }

    public function isSponsor(User $user, object $club): bool
    {
        return $user->role === User::ROLE_MARRAIN_PARRAIN && $club->id_utilisateur === $user->id_utilisateur;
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
        $officer = ! $staff && ! $sponsor && $this->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('b.id_club', $club->id_club)
            ->where('ap.id_utilisateur', $user->id_utilisateur)
            ->whereIn('ap.fonction', self::MEMBER_MANAGERS)
            ->exists();

        // The administration's sanctions stop the club's own people, not the staff.
        $blocked = fn (SanctionCapability $capability) => ! $staff && $this->sanctions((int) $club->id_club)->contains(
            fn (ClubSanction $s) => $s->type === ClubSanction::TYPE_SUSPENSION || in_array($capability->value, $s->capabilities ?? [], true),
        );
        $suspended = ! $staff && $this->sanctions((int) $club->id_club)->contains('type', ClubSanction::TYPE_SUSPENSION);

        $manageMembers = ($staff || $sponsor || $officer) && ! $suspended;

        return [
            'edit' => ($staff || $sponsor) && ! $suspended,
            'assign_sponsor' => $staff,
            'delete' => $staff,
            'manage_members' => $manageMembers,
            'add_members' => $manageMembers && ! $blocked(SanctionCapability::RecruitMembers),
            'manage_bureau' => ($staff || $sponsor) && ! $blocked(SanctionCapability::ManageBureau),
        ];
    }

    /** @var array<int, \Illuminate\Support\Collection<int, ClubSanction>> */
    private array $sanctions = [];

    /**
     * @return \Illuminate\Support\Collection<int, ClubSanction>
     */
    public function sanctions(int $clubId): \Illuminate\Support\Collection
    {
        return $this->sanctions[$clubId] ??= ClubSanction::active()->where('club_id', $clubId)->get();
    }
}
