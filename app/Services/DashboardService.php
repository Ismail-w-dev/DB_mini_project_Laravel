<?php

namespace App\Services;

use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Models\User;
use App\Support\AnneeUniversitaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the dashboard. Every number is read from the tables, nothing is stored.
 *
 * Who sees what:
 * - responsable vie estudiantine, administration: every club and the ADE;
 * - marraine/parrain: the clubs they sponsor (club.id_utilisateur);
 * - student in a current bureau (any fonction): that club;
 * - other students: their own clubs and activities.
 */
class DashboardService
{
    private const LIST_SIZE = 6;

    /**
     * @return array<string, mixed>
     */
    public function for(User $user, AnneeUniversitaire $annee): array
    {
        $scope = $this->scopeFor($user);

        return [
            'annee' => $annee->label(),
            'annees' => $this->annees($scope, $annee),
            'scope' => $scope->toArray(),
            ...($scope->type === DashboardScope::ETUDIANT
                ? $this->studentView($user, $annee)
                : $this->managementView($scope, $annee)),
        ];
    }

    public function scopeFor(User $user): DashboardScope
    {
        if (in_array($user->role, [User::ROLE_RESPONSABLE, User::ROLE_ADMINISTRATION], true)) {
            return new DashboardScope(DashboardScope::GLOBAL);
        }

        if ($user->role === User::ROLE_MARRAIN_PARRAIN) {
            $clubs = DB::table('club')
                ->where('id_utilisateur', $user->id_utilisateur)
                ->orderBy('nom')
                ->get(['id_club as id', 'nom'])
                ->map(fn ($club) => ['id' => (int) $club->id, 'nom' => $club->nom, 'fonction' => null])
                ->all();

            return new DashboardScope(DashboardScope::PARRAIN, array_column($clubs, 'id'), $clubs);
        }

        // A bureau is current while its mandate is 'actif' and today falls inside it.
        $clubs = DB::table('appartenir as ap')
            ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
            ->join('club as c', 'c.id_club', '=', 'b.id_club')
            ->where('ap.id_utilisateur', $user->id_utilisateur)
            ->where('b.statut_mandat', 'actif')
            ->whereDate('b.date_debut_mandat', '<=', today())
            ->where(fn (Builder $q) => $q->whereNull('b.date_fin_mandat')->orWhereDate('b.date_fin_mandat', '>=', today()))
            ->orderBy('c.nom')
            ->get(['c.id_club as id', 'c.nom', 'ap.fonction'])
            ->map(fn ($club) => ['id' => (int) $club->id, 'nom' => $club->nom, 'fonction' => $club->fonction])
            ->all();

        if ($clubs !== []) {
            return new DashboardScope(DashboardScope::BUREAU, array_values(array_unique(array_column($clubs, 'id'))), $clubs);
        }

        return new DashboardScope(DashboardScope::ETUDIANT);
    }

    /**
     * Staff, sponsors and bureau members: counts, charts and the lists of things to handle.
     *
     * @return array<string, mixed>
     */
    private function managementView(DashboardScope $scope, AnneeUniversitaire $annee): array
    {
        $inYear = fn () => $this->activites($scope)->whereBetween('a.date_activite', [$annee->start(), $annee->end()]);
        $realisees = StatutActivite::realisees();

        return [
            'kpis' => [
                'activites_realisees' => $inYear()->whereIn('a.statut', $realisees)->count(),
                'activites_en_attente' => $this->activites($scope)->where('a.statut', StatutActivite::EnAttente->value)->count(),
                'activites_a_venir' => $this->activites($scope)
                    ->where('a.statut', StatutActivite::Validee->value)
                    ->whereDate('a.date_activite', '>=', today())
                    ->count(),
                'clubs' => $scope->isGlobal() ? DB::table('club')->count() : count($scope->clubIds),
                'membres' => DB::table('adherer')
                    ->when(! $scope->isGlobal(), fn (Builder $q) => $q->whereIn('id_club', $scope->clubIds))
                    ->distinct()
                    ->count('id_utilisateur'),
                'reservations_en_attente' => $this->reservations($scope)
                    ->where('r.statut_reservation', StatutReservation::EnAttente->value)
                    ->count(),
                'documents' => DB::table('document as d')
                    ->whereBetween('d.date_creation', [$annee->start(), $annee->end().' 23:59:59'])
                    ->whereExists(fn (Builder $q) => $this->restrictToScope($q->from('activite as a')->whereColumn('a.id_activite', 'd.id_activite'), $scope))
                    ->count(),
            ],
            'budget' => [
                // Like for like: what the carried-out activities planned to spend, and what they spent.
                'prevu_realisees' => (float) $inYear()->whereIn('a.statut', $realisees)->sum('a.budget'),
                'depense_realisees' => (float) $inYear()->whereIn('a.statut', $realisees)->sum('a.cout_reel'),
                'engage_a_venir' => (float) $this->activites($scope)
                    ->whereIn('a.statut', StatutActivite::prevues())
                    ->whereDate('a.date_activite', '>=', today())
                    ->sum('a.budget'),
            ],
            'par_mois' => $this->parMois($scope, $annee),
            'par_statut' => $this->parStatut($scope, $annee),
            // A comparison between clubs only makes sense with more than one club.
            'par_club' => $scope->isGlobal() || count($scope->clubIds) > 1 ? $this->parClub($scope, $annee) : [],
            'espaces' => $this->espaces($scope, $annee),
            'en_attente' => $this->withClubs($this->activites($scope))
                ->where('a.statut', StatutActivite::EnAttente->value)
                ->orderBy('a.date_activite')
                ->limit(self::LIST_SIZE)
                ->addSelect(['a.id_activite as id', 'a.nom', 'a.date_activite as date', 'a.heure_debut', 'a.budget'])
                ->get()
                ->map(fn ($row) => [...(array) $row, 'budget' => $row->budget === null ? null : (float) $row->budget]),
            'a_venir' => $this->upcoming($this->activites($scope)),
            'reservations_en_attente' => $this->pendingReservations($scope),
            'decisions' => $this->decisions($scope),
        ];
    }

    /**
     * A student outside any bureau: their clubs, their upcoming activities and what they took part in.
     *
     * @return array<string, mixed>
     */
    private function studentView(User $user, AnneeUniversitaire $annee): array
    {
        $id = $user->id_utilisateur;

        $clubs = DB::table('adherer as ad')
            ->join('club as c', 'c.id_club', '=', 'ad.id_club')
            ->where('ad.id_utilisateur', $id)
            ->orderBy('c.nom')
            ->select(['c.id_club as id', 'c.nom', 'c.categorie', 'ad.date_adhesion'])
            ->selectSub(fn (Builder $q) => $q->from('adherer as x')->whereColumn('x.id_club', 'c.id_club')->selectRaw('count(*)'), 'membres')
            ->get();
        $clubIds = $clubs->pluck('id')->map(fn ($clubId) => (int) $clubId)->all();

        // Validated activities of the student's clubs, plus any other activity they signed up for.
        $mine = DB::table('activite as a')->where(fn (Builder $q) => $q
            ->whereExists(fn (Builder $s) => $s->from('proposer as p')->whereColumn('p.id_activite', 'a.id_activite')->whereIn('p.id_club', $clubIds))
            ->orWhereExists(fn (Builder $s) => $s->from('participer as pa')->whereColumn('pa.id_activite', 'a.id_activite')->where('pa.id_utilisateur', $id)));

        $participations = DB::table('participer as pa')
            ->join('activite as a', 'a.id_activite', '=', 'pa.id_activite')
            ->where('pa.id_utilisateur', $id)
            ->whereBetween('a.date_activite', [$annee->start(), $annee->end()])
            ->whereIn('a.statut', StatutActivite::realisees());

        return [
            'kpis' => [
                'clubs' => count($clubIds),
                'participations' => (clone $participations)->count(),
                'activites_a_venir' => (clone $mine)
                    ->where('a.statut', StatutActivite::Validee->value)
                    ->whereDate('a.date_activite', '>=', today())
                    ->count(),
            ],
            'mes_clubs' => $clubs->map(fn ($club) => [...(array) $club, 'id' => (int) $club->id, 'membres' => (int) $club->membres]),
            'a_venir' => $this->upcoming($mine, $id),
            'participations' => $this->withClubs($participations)
                ->orderByDesc('a.date_activite')
                ->limit(self::LIST_SIZE)
                ->addSelect(['a.id_activite as id', 'a.nom', 'a.date_activite as date'])
                ->get(),
        ];
    }

    /**
     * Activities in the scope. A club sees the activities it proposed (alone or with other clubs).
     */
    private function activites(DashboardScope $scope): Builder
    {
        return $this->restrictToScope(DB::table('activite as a'), $scope);
    }

    /**
     * @param  Builder  $query  a query on activite aliased "a"
     */
    private function restrictToScope(Builder $query, DashboardScope $scope): Builder
    {
        return $query->when(! $scope->isGlobal(), fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s
            ->from('proposer as p')
            ->whereColumn('p.id_activite', 'a.id_activite')
            ->whereIn('p.id_club', $scope->clubIds)));
    }

    private function reservations(DashboardScope $scope): Builder
    {
        return DB::table('reservation as r')->when(! $scope->isGlobal(), fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s
            ->from('effectuer as ef')
            ->whereColumn('ef.id_reservation', 'r.id_reservation')
            ->whereIn('ef.id_club', $scope->clubIds)));
    }

    /**
     * Adds "clubs": the names of the clubs that proposed the activity, or "ADE" for an ADE activity.
     */
    private function withClubs(Builder $query): Builder
    {
        return $query->selectRaw(<<<'SQL'
            coalesce(
                (select string_agg(c.nom, ', ' order by c.nom)
                 from proposer p join club c on c.id_club = p.id_club
                 where p.id_activite = a.id_activite),
                case when a.id_ade is not null then 'ADE' end
            ) as clubs
            SQL);
    }

    /**
     * Next validated activities, with the room: lieu if filled in, otherwise the accepted booking's rooms.
     */
    private function upcoming(Builder $activites, ?string $studentId = null)
    {
        $query = $this->withClubs(clone $activites)
            ->where('a.statut', StatutActivite::Validee->value)
            ->whereDate('a.date_activite', '>=', today())
            ->orderBy('a.date_activite')
            ->orderBy('a.heure_debut')
            ->limit(self::LIST_SIZE)
            ->addSelect(['a.id_activite as id', 'a.nom', 'a.date_activite as date', 'a.heure_debut', 'a.heure_fin'])
            ->selectRaw(<<<'SQL'
                coalesce(a.lieu,
                    (select string_agg(distinct ps.num_espace, ', ')
                     from reservation r join porter_sur ps on ps.id_reservation = r.id_reservation
                     where r.id_activite = a.id_activite and r.statut_reservation = ?)
                ) as lieu
                SQL, [StatutReservation::Acceptee->value]);

        if ($studentId !== null) {
            $query->selectRaw(
                'exists (select 1 from participer pa where pa.id_activite = a.id_activite and pa.id_utilisateur = ?) as inscrit',
                [$studentId],
            );
        }

        return $query->get();
    }

    /**
     * Activities per month of the academic year: carried out, and still planned (refused and cancelled left out).
     *
     * @return list<array{mois: string, realisees: int, prevues: int}>
     */
    private function parMois(DashboardScope $scope, AnneeUniversitaire $annee): array
    {
        [$realisees, $prevues] = [StatutActivite::realisees(), StatutActivite::prevues()];

        $rows = $this->activites($scope)
            ->whereBetween('a.date_activite', [$annee->start(), $annee->end()])
            ->selectRaw("to_char(a.date_activite, 'YYYY-MM') as mois")
            ->selectRaw('count(*) filter (where a.statut in (?, ?)) as realisees', $realisees)
            ->selectRaw('count(*) filter (where a.statut in (?, ?)) as prevues', $prevues)
            ->groupByRaw("to_char(a.date_activite, 'YYYY-MM')")
            ->get()
            ->keyBy('mois');

        return array_map(fn (string $mois) => [
            'mois' => $mois,
            'realisees' => (int) ($rows[$mois]->realisees ?? 0),
            'prevues' => (int) ($rows[$mois]->prevues ?? 0),
        ], $annee->months());
    }

    /**
     * @return list<array{statut: string, label: string, total: int}>
     */
    private function parStatut(DashboardScope $scope, AnneeUniversitaire $annee): array
    {
        $order = array_column(StatutActivite::cases(), 'value');

        return $this->activites($scope)
            ->whereBetween('a.date_activite', [$annee->start(), $annee->end()])
            ->selectRaw("coalesce(a.statut, '') as statut, count(*) as total")
            ->groupByRaw("coalesce(a.statut, '')")
            ->get()
            ->map(fn ($row) => [
                'statut' => $row->statut,
                'label' => StatutActivite::labelFor($row->statut),
                'total' => (int) $row->total,
            ])
            // Known statuses in workflow order, then any other value.
            ->sortBy(fn ($row) => array_search($row['statut'], $order, true) === false ? 99 : array_search($row['statut'], $order, true))
            ->values()
            ->all();
    }

    /**
     * Carried-out and planned activities per club, most active first (at most 10 clubs).
     *
     * @return list<array<string, mixed>>
     */
    private function parClub(DashboardScope $scope, AnneeUniversitaire $annee): array
    {
        $query = DB::table('club as c')
            ->leftJoin('proposer as p', 'p.id_club', '=', 'c.id_club')
            ->leftJoin('activite as a', fn ($join) => $join
                ->on('a.id_activite', '=', 'p.id_activite')
                ->whereBetween('a.date_activite', [$annee->start(), $annee->end()]))
            ->when(! $scope->isGlobal(), fn (Builder $q) => $q->whereIn('c.id_club', $scope->clubIds))
            ->groupBy('c.id_club', 'c.nom')
            ->select(['c.id_club as id', 'c.nom'])
            ->selectRaw('count(a.id_activite) filter (where a.statut in (?, ?)) as realisees', StatutActivite::realisees())
            ->selectRaw('count(a.id_activite) filter (where a.statut in (?, ?)) as prevues', StatutActivite::prevues())
            ->selectRaw('coalesce(sum(a.cout_reel) filter (where a.statut in (?, ?)), 0) as depense', StatutActivite::realisees())
            ->orderByDesc('realisees')
            ->orderByDesc('prevues')
            ->orderBy('c.nom')
            ->limit(10);

        return $query->get()->map(fn ($row) => [
            'id' => (int) $row->id,
            'nom' => $row->nom,
            'realisees' => (int) $row->realisees,
            'prevues' => (int) $row->prevues,
            'depense' => (float) $row->depense,
        ])->all();
    }

    /**
     * Hours booked per room over the year (accepted bookings only), busiest first.
     *
     * @return list<array<string, mixed>>
     */
    private function espaces(DashboardScope $scope, AnneeUniversitaire $annee): array
    {
        $booked = $this->reservations($scope)
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->where('r.statut_reservation', StatutReservation::Acceptee->value)
            ->whereBetween('r.date_reservation', [$annee->start(), $annee->end()])
            ->groupBy('ps.num_espace')
            ->select('ps.num_espace')
            ->selectRaw('count(*) as reservations')
            ->selectRaw('sum(extract(epoch from (r.heure_fin - r.heure_debut))) / 3600 as heures');

        $query = DB::table('espace as e');

        // Staff see every room, even unused ones; a club only sees the rooms it booked.
        if ($scope->isGlobal()) {
            $query->leftJoinSub($booked, 'b', 'b.num_espace', '=', 'e.num_espace');
        } else {
            $query->joinSub($booked, 'b', 'b.num_espace', '=', 'e.num_espace');
        }

        return $query
            ->orderByRaw('coalesce(b.heures, 0) desc')
            ->orderBy('e.num_espace')
            ->limit(10)
            ->get(['e.num_espace', 'e.type_espace', 'e.capacite', 'b.reservations', 'b.heures'])
            ->map(fn ($row) => [
                'num_espace' => $row->num_espace,
                'type_espace' => $row->type_espace,
                'capacite' => (int) $row->capacite,
                'reservations' => (int) ($row->reservations ?? 0),
                'heures' => round((float) ($row->heures ?? 0), 1),
            ])
            ->all();
    }

    private function pendingReservations(DashboardScope $scope)
    {
        return $this->reservations($scope)
            ->join('activite as a', 'a.id_activite', '=', 'r.id_activite')
            ->where('r.statut_reservation', StatutReservation::EnAttente->value)
            ->orderBy('r.date_reservation')
            ->orderBy('r.heure_debut')
            ->limit(self::LIST_SIZE)
            ->select(['r.id_reservation as id', 'r.date_reservation as date', 'r.heure_debut', 'r.heure_fin', 'a.nom as activite'])
            ->selectRaw("(select string_agg(ps.num_espace, ', ' order by ps.num_espace) from porter_sur ps where ps.id_reservation = r.id_reservation) as espaces")
            ->selectRaw("(select string_agg(c.nom, ', ' order by c.nom) from effectuer ef join club c on c.id_club = ef.id_club where ef.id_reservation = r.id_reservation) as clubs")
            ->get();
    }

    /**
     * Latest decisions of the Responsable Vie Estudiantine (the "historique des décisions").
     */
    private function decisions(DashboardScope $scope)
    {
        return $this->restrictToScope(DB::table('decider as d')->join('activite as a', 'a.id_activite', '=', 'd.id_activite'), $scope)
            ->join('users as u', 'u.id_utilisateur', '=', 'd.id_utilisateur')
            ->orderByDesc('d.date_decision')
            ->limit(self::LIST_SIZE)
            ->get(['d.id_decision as id', 'a.nom as activite', 'd.statut_validation', 'd.date_decision as date', 'd.commentaire', 'u.prenom', 'u.nom'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'activite' => $row->activite,
                'statut' => $row->statut_validation,
                'label' => StatutActivite::labelFor($row->statut_validation),
                'date' => CarbonImmutable::parse($row->date)->toIso8601String(),
                'commentaire' => $row->commentaire,
                'par' => trim($row->prenom.' '.$row->nom),
            ]);
    }

    /**
     * The years that have activities, plus the current and selected ones, newest first.
     *
     * @return list<string>
     */
    private function annees(DashboardScope $scope, AnneeUniversitaire $selected): array
    {
        $debuts = $this->activites($scope)
            ->selectRaw('distinct extract(year from a.date_activite)::int - case when extract(month from a.date_activite) < 9 then 1 else 0 end as debut')
            ->pluck('debut')
            ->map(fn ($debut) => (int) $debut)
            ->push(AnneeUniversitaire::current()->debut, $selected->debut)
            ->unique()
            ->sortDesc();

        return $debuts->map(fn (int $debut) => (new AnneeUniversitaire($debut))->label())->values()->all();
    }
}
