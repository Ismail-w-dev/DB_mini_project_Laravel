<?php

namespace App\Services\Chat;

use App\Models\ChatConversation;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\Succession;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Authorization rules for internal user-to-user chat:
 * - Administration accounts are never exposed by name; non-admins only see & contact "Administration".
 * - Club presidents can only contact their own club's marrain/parrain (not other sponsors);
 *   non-president students cannot contact any marrain/parrain.
 * - Symmetrically, a marrain/parrain can only contact the active president(s) of their sponsored club(s)
 *   among students (not other students or other clubs' presidents).
 * - Otherwise, any verified non-suspended user can contact any other verified non-suspended user.
 */
class ChatAccess
{
    public function __construct(
        private ClubAccess $clubs,
        private Succession $succession,
    ) {}

    /**
     * @return array<int, string> [id_club => nom]
     */
    public function presidedClubs(User $user): array
    {
        if (
            $user->role !== User::ROLE_ETUDIANT
            || ! DbSchema::hasTable('club')
            || ! DbSchema::hasTable('bureau')
            || ! DbSchema::hasTable('appartenir')
        ) {
            return [];
        }

        $enCharge = array_keys($this->succession->clubsDe($user));
        $clubs = $enCharge === [] ? [] : DB::table('club')->whereIn('id_club', $enCharge)->pluck('nom', 'id_club')->all();

        return $clubs + $this->clubs->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->join('club as c', 'c.id_club', '=', 'b.id_club')
            ->where('ap.id_utilisateur', $user->id_utilisateur)
            ->orderBy('c.nom')
            ->get(['c.id_club', 'c.nom', 'ap.fonction'])
            ->filter(fn ($row) => Fonctions::estPresident($row->fonction))
            ->mapWithKeys(fn ($row) => [(int) $row->id_club => (string) $row->nom])
            ->all();
    }

    /**
     * @return array<int, string> [id_club => nom]
     */
    public function sponsoredClubs(User $user): array
    {
        if ($user->role !== User::ROLE_MARRAIN_PARRAIN || ! DbSchema::hasTable('club')) {
            return [];
        }

        return DB::table('club')
            ->where('id_utilisateur', $user->id_utilisateur)
            ->orderBy('nom')
            ->pluck('nom', 'id_club')
            ->mapWithKeys(fn ($nom, $id) => [(int) $id => (string) $nom])
            ->all();
    }

    /**
     * Sponsors of the given clubs, keyed by sponsor UUID => club names.
     *
     * @param  list<int>  $clubIds
     * @return array<string, list<string>>
     */
    public function sponsorsOfClubs(array $clubIds): array
    {
        if ($clubIds === [] || ! DbSchema::hasTable('club')) {
            return [];
        }

        $map = [];
        $rows = DB::table('club')
            ->whereIn('id_club', $clubIds)
            ->whereNotNull('id_utilisateur')
            ->orderBy('nom')
            ->get(['id_utilisateur', 'nom']);

        foreach ($rows as $row) {
            $map[(string) $row->id_utilisateur][] = (string) $row->nom;
        }

        return $map;
    }

    /**
     * Active presidents of the given clubs, keyed by student UUID => club names.
     *
     * @param  list<int>  $clubIds
     * @return array<string, list<string>>
     */
    public function presidentsOfClubs(array $clubIds): array
    {
        if (
            $clubIds === []
            || ! DbSchema::hasTable('club')
            || ! DbSchema::hasTable('bureau')
            || ! DbSchema::hasTable('appartenir')
        ) {
            return [];
        }

        $map = [];
        $rows = $this->clubs->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->join('club as c', 'c.id_club', '=', 'b.id_club')
            ->whereIn('b.id_club', $clubIds)
            ->orderBy('c.nom')
            ->get(['ap.id_utilisateur', 'ap.fonction', 'c.nom']);

        foreach ($rows as $row) {
            if (Fonctions::estPresident($row->fonction)) {
                $map[(string) $row->id_utilisateur][] = (string) $row->nom;
            }
        }

        $enCharge = $this->succession->enCharge($clubIds);
        $noms = $enCharge === [] ? collect() : DB::table('club')->whereIn('id_club', array_keys($enCharge))->pluck('nom', 'id_club');
        foreach ($enCharge as $clubId => $personne) {
            $map[$personne['user_id']][] = (string) $noms->get($clubId);
        }

        return $map;
    }

    /**
     * Whether $actor may open or send messages to $target (for direct chats, or admin->user).
     * Individual administration accounts can NEVER be contacted directly as user targets.
     */
    public function canContactUser(User $actor, User $target): bool
    {
        if ($actor->id_utilisateur === $target->id_utilisateur) {
            return false;
        }

        if (! $target->hasVerifiedEmail() || $target->isSuspended() || $target->archived_at !== null) {
            return false;
        }

        // Individual administration accounts are hidden behind the anonymous "Administration" channel.
        if ($target->isAdministration()) {
            return false;
        }

        // Administration may contact any verified, non-suspended non-admin user (appearing as "Administration").
        if ($actor->isAdministration()) {
            return true;
        }

        // Club president -> only their club's marrain/parrain (non-president students -> no sponsor).
        if ($actor->role === User::ROLE_ETUDIANT && $target->role === User::ROLE_MARRAIN_PARRAIN) {
            $presided = array_keys($this->presidedClubs($actor));

            return $presided !== [] && array_key_exists($target->id_utilisateur, $this->sponsorsOfClubs($presided));
        }

        // Marrain/parrain -> only the active president(s) of their sponsored club(s) among students.
        if ($actor->role === User::ROLE_MARRAIN_PARRAIN && $target->role === User::ROLE_ETUDIANT) {
            $sponsored = array_keys($this->sponsoredClubs($actor));

            return $sponsored !== [] && array_key_exists($target->id_utilisateur, $this->presidentsOfClubs($sponsored));
        }

        return true;
    }

    public function canAccessConversation(User $actor, ChatConversation $conversation): bool
    {
        if ($conversation->kind === ChatConversation::KIND_ADMINISTRATION) {
            return $actor->isAdministration() || $conversation->user_one_id === $actor->id_utilisateur;
        }

        return ! $actor->isAdministration()
            && ($conversation->user_one_id === $actor->id_utilisateur || $conversation->user_two_id === $actor->id_utilisateur);
    }

    public function canReplyToConversation(User $actor, ChatConversation $conversation): bool
    {
        if (! $this->canAccessConversation($actor, $conversation)) {
            return false;
        }

        if ($conversation->kind === ChatConversation::KIND_ADMINISTRATION) {
            if (! $actor->isAdministration()) {
                return true;
            }

            $other = $conversation->userOne;

            return $other !== null && ! $other->isAdministration() && $other->archived_at === null && $other->hasVerifiedEmail() && ! $other->isSuspended();
        }

        $other = $conversation->user_one_id === $actor->id_utilisateur
            ? $conversation->userTwo
            : $conversation->userOne;

        return $other !== null && $this->canContactUser($actor, $other);
    }

    /**
     * Query of verified, non-suspended, non-admin users that $actor is permitted to contact.
     *
     * @return array{query: Builder<User>, clubLabels: array<string, list<string>>}
     */
    public function allowedUserContacts(User $actor): array
    {
        $clubLabels = [];

        $query = User::query()
            ->where('id_utilisateur', '!=', $actor->id_utilisateur)
            ->where('role', '!=', User::ROLE_ADMINISTRATION)
            ->whereNotNull('email_verified_at')
            ->whereDoesntHave('sanctions', fn (Builder $s) => $s->active()->where('type', UserSanction::TYPE_SUSPENSION));

        if ($actor->role === User::ROLE_ETUDIANT) {
            $presided = array_keys($this->presidedClubs($actor));
            $clubLabels = $this->sponsorsOfClubs($presided);
            $allowedSponsorIds = array_keys($clubLabels);

            $query->where(function (Builder $q) use ($allowedSponsorIds) {
                $q->where('role', '!=', User::ROLE_MARRAIN_PARRAIN);
                if ($allowedSponsorIds !== []) {
                    $q->orWhereIn('id_utilisateur', $allowedSponsorIds);
                }
            });
        } elseif ($actor->role === User::ROLE_MARRAIN_PARRAIN) {
            $sponsored = array_keys($this->sponsoredClubs($actor));
            $clubLabels = $this->presidentsOfClubs($sponsored);
            $allowedPresidentIds = array_keys($clubLabels);

            $query->where(function (Builder $q) use ($allowedPresidentIds) {
                $q->where('role', '!=', User::ROLE_ETUDIANT);
                if ($allowedPresidentIds !== []) {
                    $q->orWhereIn('id_utilisateur', $allowedPresidentIds);
                }
            });
        }

        return ['query' => $query, 'clubLabels' => $clubLabels];
    }

    public function unreadConversationsCount(User $user): int
    {
        if (! DbSchema::hasTable('chat_conversations')) {
            return 0;
        }

        if ($user->isAdministration()) {
            return ChatConversation::query()
                ->where('kind', ChatConversation::KIND_ADMINISTRATION)
                ->whereNotNull('last_message_id')
                ->whereColumn('last_message_id', '>', 'user_two_last_read_id')
                ->count();
        }

        $id = $user->id_utilisateur;

        return ChatConversation::query()
            ->whereNotNull('last_message_id')
            ->where(function (Builder $q) use ($id) {
                $q->where(fn (Builder $a) => $a
                    ->where('user_one_id', $id)
                    ->whereColumn('last_message_id', '>', 'user_one_last_read_id'))
                    ->orWhere(fn (Builder $b) => $b
                        ->where('kind', ChatConversation::KIND_DIRECT)
                        ->where('user_two_id', $id)
                        ->whereColumn('last_message_id', '>', 'user_two_last_read_id'));
            })
            ->count();
    }
}
