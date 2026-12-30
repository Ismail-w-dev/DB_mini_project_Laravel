<?php

namespace App\Services\Activites;

use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Models\ClubSanction;
use App\Models\User;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\Succession;
use App\Services\DashboardScope;
use App\Services\DashboardService;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ActiviteAccess
{
    public function __construct(
        private DashboardService $dashboard,
        private ClubAccess $clubs,
        private Succession $succession,
    ) {}

    public function isStaff(User $user): bool
    {
        return $this->clubs->isStaff($user);
    }

    public function scope(User $user): DashboardScope
    {
        return $this->dashboard->scopeFor($user);
    }

    /**
     * @return array<int, string>
     */
    public function clubsPresides(User $user, ?DashboardScope $scope = null): array
    {
        $scope ??= $this->scope($user);
        if ($user->role !== User::ROLE_ETUDIANT || $scope->type !== DashboardScope::BUREAU) {
            return [];
        }

        $clubs = [];
        foreach ($scope->clubs as $club) {
            if (Fonctions::estPresident($club['fonction'])) {
                $clubs[(int) $club['id']] = $club['nom'];
            }
        }

        return $clubs;
    }

    /**
     * @return array{id: int, annee: string, president: bool, valideur: bool}|null
     */
    public function adeCourante(User $user): ?array
    {
        if ($user->role !== User::ROLE_ETUDIANT || ! DbSchema::hasTable('composer')) {
            return null;
        }

        $annee = AnneeUniversitaire::current()->label();
        $ade = DB::table('composer as co')
            ->join('ade as d', 'd.id_ade', '=', 'co.id_ade')
            ->where('co.id_utilisateur', $user->getKey())
            ->where('d.annee_universitaire', $annee)
            ->first(['d.id_ade', 'co.poste']);

        return $ade === null
            ? null
            : [
                'id' => (int) $ade->id_ade,
                'annee' => $annee,
                'president' => Fonctions::estPresident($ade->poste),
                'valideur' => CircuitActivite::valideurAde($ade->poste),
            ];
    }

    public function blocageCompte(User $user, SanctionCapability $action): ?string
    {
        return $user->hasRestriction($action)
            ? __('auth.capability_restricted', ['capability' => $action->label()])
            : null;
    }

    /**
     * @param  list<int>  $clubIds
     * @return array<int, string|null>
     */
    public function blocagesParClub(User $user, array $clubIds, SanctionCapability $action): array
    {
        if ($clubIds === []) {
            return [];
        }

        $compte = $this->blocageCompte($user, $action);
        if ($compte !== null) {
            return array_fill_keys($clubIds, $compte);
        }

        $sanctions = ClubSanction::active()
            ->whereIn('club_id', $clubIds)
            ->get(['club_id', 'type', 'capabilities'])
            ->groupBy('club_id');

        $blocages = [];
        foreach ($clubIds as $clubId) {
            $bloque = $sanctions->get($clubId, collect())->contains(
                fn (ClubSanction $sanction) => $sanction->type === ClubSanction::TYPE_SUSPENSION
                    || in_array($action->value, $sanction->capabilities ?? [], true),
            );
            $blocages[$clubId] = $bloque
                ? __('Une sanction empêche ce club de faire cette action (:action).', ['action' => $action->label()])
                : null;
        }

        return $blocages;
    }

    /**
     * @return list<int>
     */
    public function clubsDe(int $activiteId): array
    {
        return DB::table('proposer')->where('id_activite', $activiteId)->pluck('id_club')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  list<int>  $clubIds
     */
    public function estOrganisateur(User $user, object $activite, array $clubIds): bool
    {
        if ($clubIds !== []) {
            return array_intersect($clubIds, array_keys($this->clubsPresides($user))) !== [];
        }

        $ade = $this->adeCourante($user);

        return $ade !== null && $ade['president'] && (int) ($activite->id_ade ?? 0) === $ade['id'];
    }

    /**
     * @param  list<int>  $clubIds
     */
    public function peutGerer(User $user, object $activite, array $clubIds): bool
    {
        return $this->isStaff($user) || (count($clubIds) <= 1 && $this->estOrganisateur($user, $activite, $clubIds));
    }

    /**
     * @param  list<int>  $clubIds
     */
    public function peutConsulter(User $user, object $activite, array $clubIds): bool
    {
        $scope = $this->scope($user);
        if ($scope->isGlobal() || array_intersect($clubIds, $scope->clubIds ?? []) !== []) {
            return true;
        }

        $ade = $this->adeCourante($user);

        return $ade !== null && $clubIds === [] && (int) ($activite->id_ade ?? 0) === $ade['id'];
    }

    public function trouver(int $id, bool $verrou = false): object
    {
        $activite = DB::table('activite')
            ->where('id_activite', $id)
            ->when($verrou, fn ($q) => $q->lockForUpdate())
            ->first();
        abort_if($activite === null, 404, __('Activité introuvable.'));

        return $activite;
    }

    /**
     * @param  list<StatutActivite>  $statuts
     */
    public function exigerStatut(object $activite, array $statuts, string $message): void
    {
        abort_unless(in_array(StatutActivite::tryFrom((string) $activite->statut), $statuts, true), 409, $message);
    }

    /**
     * @return Collection<int, User>
     */
    public function organisateurs(object $activite): Collection
    {
        $ids = $this->clubs->currentBureau(DB::table('proposer as p')->join('bureau as b', 'p.id_club', '=', 'b.id_club'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('p.id_activite', $activite->id_activite)
            ->get(['ap.id_utilisateur', 'ap.fonction'])
            ->filter(fn ($membre) => Fonctions::estPresident($membre->fonction))
            ->pluck('id_utilisateur')
            ->merge(array_column($this->succession->enCharge($this->clubsDe((int) $activite->id_activite)), 'user_id'));

        if ($ids->isEmpty() && ($activite->id_ade ?? null) !== null && DbSchema::hasTable('composer')) {
            $ids = DB::table('composer')->where('id_ade', $activite->id_ade)->pluck('id_utilisateur');
        }

        return $ids->isEmpty() ? collect() : User::whereIn('id_utilisateur', $ids->unique())->get();
    }

    /**
     * @return Collection<int, User>
     */
    public function participants(int $activiteId): Collection
    {
        return User::whereIn('id_utilisateur', DB::table('participer')->where('id_activite', $activiteId)->select('id_utilisateur'))->get();
    }
}
