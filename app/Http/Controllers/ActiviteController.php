<?php

namespace App\Http\Controllers;

use App\Enums\EtapeActivite;
use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Http\Controllers\Activites\CompteRenduController;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Activites\CircuitActivite;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\MandatsEtudiant;
use App\Services\DashboardScope;
use App\Services\Reservations\ReservationService;
use App\Support\DbSchema;
use App\Support\MessageAttachments;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ActiviteController extends Controller
{
    private const DEFAULT_LIMIT = 200;

    private const MAX_LIMIT = 200;

    public const MAX_EN_ATTENTE = 3;

    public const MAX_REFUS = 3;

    public function __construct(
        private ActiviteAccess $access,
        private ReservationService $reservations,
        private CircuitActivite $circuit,
        private MandatsEtudiant $mandats,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $this->access->scope($user);
        $presides = $this->access->clubsPresides($user, $scope);
        $blocages = $this->access->blocagesParClub($user, array_keys($presides), SanctionCapability::ProposeActivity);
        $ade = $this->access->adeCourante($user);
        $adeId = $ade['id'] ?? null;
        $adePropose = $ade !== null && $ade['president'];
        $blocageAde = $adePropose ? $this->access->blocageCompte($user, SanctionCapability::ProposeActivity) : null;
        $staff = $scope->isGlobal();
        $mandatsFermes = $presides === [] && ! $adePropose
            ? array_values(array_filter($this->mandats->de($user), static fn (array $poste): bool => $poste['type'] === 'club' && $poste['president'] && ! $poste['ouvert']))
            : [];
        $clubsSuivis = array_column($mandatsFermes, 'id');

        $hasAdeColumn = DbSchema::hasColumn('activite', 'id_ade');
        $hasParticiper = DbSchema::hasTable('participer');
        $etudiant = $scope->type === DashboardScope::ETUDIANT;
        // The ADE sees the requests of every club while they wait for its opinion.
        $attendAde = fn (Builder $q) => $q->where('a.statut', StatutActivite::EnAttente->value)
            ->whereExists(fn (Builder $s) => $s
                ->from('activity_requests as ar')
                ->whereColumn('ar.id_activite', 'a.id_activite')
                ->where('ar.etape', EtapeActivite::Ade->value));
        $valideurAde = $ade !== null && $ade['valideur'] && $this->circuit->actif();

        $enAttenteParClub = $presides === []
            ? collect()
            : DB::table('proposer as p')
                ->join('activite as a', 'a.id_activite', '=', 'p.id_activite')
                ->whereIn('p.id_club', array_keys($presides))
                ->where('a.statut', StatutActivite::EnAttente->value)
                ->groupBy('p.id_club')
                ->selectRaw('p.id_club, count(*) as total')
                ->pluck('total', 'p.id_club');

        $enAttenteAde = ($adePropose && $hasAdeColumn)
            ? DB::table('activite')
                ->where('id_ade', $adeId)
                ->where('statut', StatutActivite::EnAttente->value)
                ->count()
            : 0;

        $clubs = [];
        foreach ($presides as $id => $nom) {
            $clubs[] = [
                'id' => $id,
                'nom' => $nom,
                'blocage' => $blocages[$id] ?? null,
                'en_attente' => (int) ($enAttenteParClub->get($id) ?? 0),
                'limite_en_attente' => self::MAX_EN_ATTENTE,
            ];
        }

        $query = DB::table('activite as a');

        if ($request->filled('id')) {
            $query->where('a.id_activite', $request->integer('id'));
        }

        if (! $staff && $user->role === User::ROLE_ETUDIANT) {
            $mesClubs = DB::table('adherer')->where('id_utilisateur', $user->getKey())->select('id_club');
            $query->where(fn (Builder $visible) => $visible
                ->whereExists(fn (Builder $s) => $s
                    ->from('proposer as p')
                    ->whereColumn('p.id_activite', 'a.id_activite')
                    ->whereIn('p.id_club', [...($scope->clubIds ?? []), ...$clubsSuivis]))
                ->when($adeId !== null && $hasAdeColumn, fn (Builder $q) => $q->orWhere('a.id_ade', $adeId))
                ->when($valideurAde, fn (Builder $q) => $q->orWhere($attendAde))
                ->orWhere(fn (Builder $publiques) => $publiques
                    ->whereIn('a.statut', [StatutActivite::Validee->value, ...StatutActivite::realisees()])
                    ->where(function (Builder $q) use ($mesClubs, $hasAdeColumn, $hasParticiper, $user) {
                        $q->whereExists(fn (Builder $s) => $s
                            ->from('proposer as p')
                            ->whereColumn('p.id_activite', 'a.id_activite')
                            ->whereIn('p.id_club', $mesClubs));

                        if ($hasAdeColumn) {
                            $q->orWhereNotNull('a.id_ade');
                        }

                        if ($hasParticiper) {
                            $q->orWhereExists(fn (Builder $s) => $s
                                ->from('participer as pa')
                                ->whereColumn('pa.id_activite', 'a.id_activite')
                                ->where('pa.id_utilisateur', $user->getKey()));
                        }
                    })));
        } elseif (! $scope->isGlobal()) {
            // Use whereExists so co-organized activities keep all partner clubs visible.
            $query->whereExists(fn (Builder $s) => $s
                ->from('proposer as p')
                ->whereColumn('p.id_activite', 'a.id_activite')
                ->whereIn('p.id_club', $scope->clubIds ?? []));
        } else {
            // Global staff see every club-proposed activity as well as ADE activities.
            $query->where(function (Builder $q) use ($hasAdeColumn) {
                $q->whereExists(fn (Builder $s) => $s
                    ->from('proposer as p')
                    ->whereColumn('p.id_activite', 'a.id_activite'));

                if ($hasAdeColumn) {
                    $q->orWhereNotNull('a.id_ade');
                }
            });
        }

        $statutFilter = (string) $request->query('statut', '');
        $validStatuts = array_column(StatutActivite::cases(), 'value');
        if ($statutFilter !== '' && in_array($statutFilter, $validStatuts, true)) {
            $query->where('a.statut', $statutFilter);
        }

        $columns = [
            'a.id_activite',
            'a.nom',
            'a.description',
            'a.date_activite',
            'a.heure_debut',
            'a.heure_fin',
            'a.lieu',
            'a.statut',
        ];
        if ($hasAdeColumn) {
            $columns[] = 'a.id_ade';
        }
        if (! $etudiant || $adeId !== null) {
            $columns[] = 'a.budget';
        }
        if (DbSchema::hasColumn('activite', 'cout_reel')) {
            $columns[] = 'a.cout_reel';
        }
        $query->select($columns);

        $limit = max(1, min((int) $request->query('limit', self::DEFAULT_LIMIT), self::MAX_LIMIT));
        $rows = $query
            ->orderByDesc('a.date_activite')
            ->orderByDesc('a.id_activite')
            ->limit($limit + 1)
            ->get();

        $hasMore = $rows->count() > $limit;
        if ($hasMore) {
            $rows = $rows->slice(0, $limit)->values();
        }

        $activityIds = $rows->pluck('id_activite')->map(fn ($id) => (int) $id)->all();

        $clubsByActivity = $activityIds === []
            ? collect()
            : DB::table('proposer as p')
                ->join('club as c', 'c.id_club', '=', 'p.id_club')
                ->whereIn('p.id_activite', $activityIds)
                ->orderBy('c.nom')
                ->get(['p.id_activite', 'c.id_club', 'c.nom'])
                ->groupBy(fn ($row) => (int) $row->id_activite);

        $roomsByActivity = $this->loadRoomsByActivity($activityIds);
        $decisionsByActivity = ((! $etudiant || $adeId !== null || $clubsSuivis !== []) && $activityIds !== [])
            ? $this->decisionsParActivite($activityIds)
            : collect();
        $reportsByActivity = ((! $etudiant || $adeId !== null) && $activityIds !== [] && DbSchema::hasTable('activity_reports') && DbSchema::hasColumn('activity_reports', 'pdf_name'))
            ? DB::table('activity_reports')
                ->whereIn('id_activite', $activityIds)
                ->get(['id_activite', 'pdf_name', 'excel_name', 'submitted_at'])
                ->keyBy(fn ($r) => (int) $r->id_activite)
                ->all()
            : [];

        $inscriptions = $hasParticiper && $activityIds !== []
            ? DB::table('participer')->whereIn('id_activite', $activityIds)->groupBy('id_activite')->selectRaw('id_activite, count(*) as total')->pluck('total', 'id_activite')
            : collect();
        $mesInscriptions = $hasParticiper && $user->role === User::ROLE_ETUDIANT && $activityIds !== []
            ? DB::table('participer')->whereIn('id_activite', $activityIds)->where('id_utilisateur', $user->getKey())->pluck('id_activite')->map(fn ($id) => (int) $id)->all()
            : [];
        $demandes = $this->circuit->demandes($activityIds);
        $aujourdhui = today()->toDateString();

        $activites = [];
        foreach ($rows as $row) {
            $id = (int) $row->id_activite;
            $linkedClubs = $clubsByActivity->get($id, collect());
            $isAde = $hasAdeColumn && $row->id_ade !== null && $linkedClubs->isEmpty();

            if ($linkedClubs->isEmpty() && ! $isAde) {
                continue;
            }

            $firstClubId = $linkedClubs->isNotEmpty() ? (int) $linkedClubs->first()->id_club : null;
            $nbClubs = $linkedClubs->count();
            $room = $roomsByActivity[$id] ?? ['salle' => null, 'salle_demandee' => false];

            $demande = $demandes->get($id);
            $decideur = $row->statut === StatutActivite::EnAttente->value && $this->circuit->peutDecider(
                $user,
                $this->circuit->etape($demande),
                $linkedClubs->pluck('id_club')->map(fn ($club) => (int) $club)->all(),
                $scope,
                $ade,
                array_keys($presides),
            );
            $concerne = $staff
                || ($isAde && (int) $row->id_ade === $adeId)
                || $linkedClubs->contains(fn ($club) => in_array((int) $club->id_club, $scope->clubIds ?? [], true));
            $details = $concerne || $decideur;
            $suivi = $linkedClubs->contains(fn ($club) => in_array((int) $club->id_club, $clubsSuivis, true));
            $decisions = $details || $suivi ? $decisionsByActivity->get($id, collect()) : collect();
            $seulOrganisateur = $isAde
                ? $adePropose && (int) $row->id_ade === $adeId
                : $nbClubs === 1 && isset($presides[$firstClubId]);
            $libre = $isAde ? $blocageAde === null : ($blocages[$firstClubId] ?? null) === null;
            $jour = substr((string) $row->date_activite, 0, 10);
            $nbRefus = $decisions->where('statut_validation', StatutActivite::Refusee->value)->count();
            $report = $details ? ($reportsByActivity[$id] ?? null) : null;
            $terminee = CompteRenduController::estTerminee($row);
            $modifiable = $row->statut === StatutActivite::EnAttente->value && $seulOrganisateur && $libre && $this->circuit->modifiable($demande, $isAde);

            $item = [
                'id_activite' => $id,
                'nom' => $row->nom,
                'description' => $row->description,
                'date_activite' => $row->date_activite,
                'heure_debut' => $row->heure_debut,
                'heure_fin' => $row->heure_fin,
                'lieu' => $row->lieu,
                'salle' => $room['salle'],
                'salle_demandee' => $room['salle_demandee'],
                'statut' => $row->statut,
                'club' => $isAde ? 'ADE' : $linkedClubs->pluck('nom')->implode(', '),
                'id_club' => $firstClubId,
                'is_ade' => $isAde,
                'id_ade' => $isAde ? (int) $row->id_ade : null,
                'modifiable' => $modifiable,
                'inscrits' => (int) ($inscriptions->get($id) ?? 0),
                'inscrit' => in_array($id, $mesInscriptions, true),
                'actions' => $this->actions($user, (string) $row->statut, $decideur, $modifiable, $jour <= $aujourdhui, $jour >= $aujourdhui, $staff, $seulOrganisateur, $libre, $details, $nbRefus, $terminee, $report !== null),
            ];

            if ($details) {
                $item['budget'] = $row->budget === null ? null : (float) $row->budget;
                $item['cout_reel'] = ($row->cout_reel ?? null) === null ? null : (float) $row->cout_reel;
                $item += $this->suivi($demande, $decisions);
                $item['refus_count'] = $nbRefus;
                $item['refus_definitif'] = $row->statut === StatutActivite::Refusee->value && $nbRefus >= self::MAX_REFUS;
                $item['resoumissions_restantes'] = max(0, self::MAX_REFUS - $nbRefus);
                $item['compte_rendu'] = $report ? [
                    'pdf_name' => $report->pdf_name,
                    'excel_name' => $report->excel_name,
                    'submitted_at' => $report->submitted_at,
                ] : null;
                $item['compte_rendu_attendu'] = $terminee && $report === null && $nbClubs <= 1 && $row->statut !== StatutActivite::Archivee->value;
            }

            if (! $details && $suivi) {
                $item += $this->suivi($demande, $decisions, avecFichier: false);
            }

            $activites[] = $item;
        }

        return response()->json([
            'activites' => $activites,
            'clubs' => $clubs,
            'ade' => $adePropose ? [
                'id' => $ade['id'],
                'nom' => 'ADE '.$ade['annee'],
                'blocage' => $blocageAde,
                'en_attente' => $enAttenteAde,
                'limite_en_attente' => self::MAX_EN_ATTENTE,
            ] : null,
            'is_student' => $etudiant && $ade === null && $clubsSuivis === [],
            'has_more' => $hasMore,
            'circuit_actif' => $this->circuit->actif(),
            'mandats_fermes' => $mandatsFermes,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function suivi(?object $demande, Collection $decisions, bool $avecFichier = true): array
    {
        $etapes = $this->circuit->presenter($demande);

        return [
            ...$etapes,
            'demande' => $avecFichier ? $etapes['demande'] : null,
            'circuit' => $demande !== null,
            'commentaire' => $decisions->last()?->commentaire,
            'historique' => $decisions->map(static fn (object $d): array => [
                'id' => (int) $d->id_decision,
                'statut' => $d->statut_validation,
                'date' => CarbonImmutable::parse($d->date_decision)->toIso8601String(),
                'commentaire' => $d->commentaire,
                'par' => trim($d->prenom.' '.$d->nom),
            ])->values(),
        ];
    }

    /**
     * @param  list<int>  $activityIds
     * @return Collection<int, Collection<int, object>>
     */
    private function decisionsParActivite(array $activityIds): Collection
    {
        return DB::table('decider as d')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'd.id_utilisateur')
            ->whereIn('d.id_activite', $activityIds)
            ->orderBy('d.date_decision')
            ->orderBy('d.id_decision')
            ->get(['d.id_decision', 'd.id_activite', 'd.statut_validation', 'd.date_decision', 'd.commentaire', 'u.prenom', 'u.nom'])
            ->groupBy(fn (object $d) => (int) $d->id_activite);
    }

    /**
     * @return list<string>
     */
    private function actions(User $user, string $statut, bool $decideur, bool $modifiable, bool $commencee, bool $aVenir, bool $staff, bool $organisateur, bool $libre, bool $details, int $nbRefus = 0, bool $terminee = false, bool $aCompteRendu = false): array
    {
        $gere = $staff || $organisateur;
        $etat = StatutActivite::tryFrom($statut);
        $publique = in_array($etat, [StatutActivite::Validee, StatutActivite::Realisee, StatutActivite::Archivee], true);

        return array_keys(array_filter([
            'decider' => $decideur,
            'modifier' => $modifiable,
            'resoumettre' => $etat === StatutActivite::Refusee && $organisateur && $libre && $nbRefus < self::MAX_REFUS,
            'realiser' => $etat === StatutActivite::Validee && $commencee && $gere,
            'compte_rendu' => ($terminee && $organisateur && $etat !== StatutActivite::Archivee) || ($aCompteRendu && $details),
            'archiver' => $etat === StatutActivite::Realisee && $staff,
            'annuler' => in_array($etat, [StatutActivite::EnAttente, StatutActivite::Validee], true) && $gere,
            'participants' => $publique && $details,
            'documents' => $publique && $details,
            'inscrire' => $etat === StatutActivite::Validee && $aVenir && $user->role === User::ROLE_ETUDIANT,
        ]));
    }

    /**
     * Loads confirmed or pending booked rooms per activity in a single DB-portable query.
     *
     * @param  list<int>  $activityIds
     * @return array<int, array{salle: string|null, salle_demandee: bool}>
     */
    private function loadRoomsByActivity(array $activityIds): array
    {
        if ($activityIds === [] || ! DbSchema::hasTable('reservation') || ! DbSchema::hasTable('porter_sur')) {
            return [];
        }

        $openStatuses = [StatutReservation::Acceptee->value, StatutReservation::EnAttente->value];
        $rows = DB::table('reservation as r')
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->whereIn('r.id_activite', $activityIds)
            ->whereIn('r.statut_reservation', $openStatuses)
            ->orderBy('ps.num_espace')
            ->get(['r.id_activite', 'r.statut_reservation', 'ps.num_espace']);

        $result = [];
        foreach ($rows->groupBy(fn ($row) => (int) $row->id_activite) as $actId => $group) {
            $espaces = $group->pluck('num_espace')->unique()->values()->implode(', ');
            $hasAccepted = $group->contains(fn ($r) => $r->statut_reservation === StatutReservation::Acceptee->value);
            $hasPending = $group->contains(fn ($r) => $r->statut_reservation === StatutReservation::EnAttente->value);

            $result[(int) $actId] = [
                'salle' => $espaces !== '' ? $espaces : null,
                'salle_demandee' => $hasPending && ! $hasAccepted,
            ];
        }

        return $result;
    }

    /**
     * @return array{data: array<string, mixed>, club_id: int|null, ade_id: int|null, nom: string, pdf: array{original_name: string, size: int, content: string}|null}
     */
    private function proposition(Request $request): array
    {
        $user = $request->user();
        $clubId = null;
        $adeId = null;

        if ($request->filled('id_ade')) {
            $ade = $this->access->adeCourante($user);
            abort_unless($ade !== null && $ade['president'] && $ade['id'] === $request->integer('id_ade'), 403, __('Seul le président de l’ADE en cours peut proposer une activité de l’ADE.'));
            $motif = $this->access->blocageCompte($user, SanctionCapability::ProposeActivity);
            $adeId = $ade['id'];
            $nom = 'ADE';
        } else {
            $clubs = $this->access->clubsPresides($user);
            $clubId = $request->integer('id_club');
            abort_unless(isset($clubs[$clubId]), 403, __('Seul le président de ce club peut proposer une activité.'));
            $motif = $this->access->blocagesParClub($user, [$clubId], SanctionCapability::ProposeActivity)[$clubId];
            $nom = $clubs[$clubId];
        }
        if ($motif !== null) {
            abort(403, $motif);
        }

        $validated = $request->validate([
            'id_club' => ['required_without:id_ade', 'nullable', 'integer'],
            'nom' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:2000'],
            'date_activite' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'lieu' => ['nullable', 'string', 'max:50'],
            'budget' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'demande_pdf' => ['nullable', 'file', 'max:'.MessageAttachments::MAX_FILE_KB],
        ], [
            'demande_pdf.*' => __('La demande doit être un fichier PDF valide de 3 Mo maximum.'),
            'date_activite.after_or_equal' => __('Choisissez aujourd’hui ou une date future.'),
            'heure_fin.after' => __('La fin doit être après le début.'),
        ]);

        $validated['nom'] = trim((string) $validated['nom']);
        $validated['description'] = trim((string) $validated['description']);

        // Keep lieu null when blank so confirmed room bookings are never shadowed on the Dashboard.
        $validated['lieu'] = isset($validated['lieu']) && trim((string) $validated['lieu']) !== ''
            ? trim((string) $validated['lieu'])
            : null;

        unset($validated['id_club'], $validated['demande_pdf']);

        return [
            'data' => $validated,
            'club_id' => $clubId,
            'ade_id' => $adeId,
            'nom' => $nom,
            'pdf' => $this->demandePdf($request),
        ];
    }

    /**
     * @return array{original_name: string, size: int, content: string}|null
     */
    private function demandePdf(Request $request): ?array
    {
        $fichier = $request->file('demande_pdf');
        if ($fichier === null) {
            return null;
        }
        if (strtolower($fichier->getClientOriginalExtension()) !== 'pdf') {
            throw ValidationException::withMessages(['demande_pdf' => __('La demande doit être un fichier PDF valide de 3 Mo maximum.')]);
        }

        return MessageAttachments::validateFiles([$fichier], 'demande_pdf')[0];
    }

    private function exigerPdf(?array $pdf): void
    {
        if ($pdf === null) {
            throw ValidationException::withMessages(['demande_pdf' => __('Joignez la demande complète au format PDF (3 Mo maximum).')]);
        }
    }

    /**
     * Without a sponsor, nobody could take the first decision.
     */
    private function exigerParrain(?int $clubId): void
    {
        if ($clubId !== null && $this->circuit->decideurs(EtapeActivite::Parrain, [$clubId])->isEmpty()) {
            throw ValidationException::withMessages(['id_club' => __('Ce club n’a pas de marraine ou de parrain. Demandez à l’administration d’en désigner un.')]);
        }
    }

    /**
     * Serializes concurrent creations, edits, and resubmissions for the same organizer.
     */
    private function verrouillerOrganisateur(?int $clubId, ?int $adeId): void
    {
        if ($clubId !== null) {
            DB::table('club')->where('id_club', $clubId)->lockForUpdate()->first();
        } elseif ($adeId !== null) {
            DB::table('ade')->where('id_ade', $adeId)->lockForUpdate()->first();
        }
    }

    private function compterEnAttente(?int $clubId, ?int $adeId): int
    {
        if ($clubId !== null) {
            return DB::table('proposer as p')
                ->join('activite as a', 'a.id_activite', '=', 'p.id_activite')
                ->where('p.id_club', $clubId)
                ->where('a.statut', StatutActivite::EnAttente->value)
                ->count();
        }

        return DB::table('activite')
            ->where('id_ade', $adeId)
            ->where('statut', StatutActivite::EnAttente->value)
            ->count();
    }

    private function exigerSansDoublon(?int $clubId, ?int $adeId, string $nom, string $date, ?int $exclureId = null): void
    {
        $existantes = DB::table('activite as a')
            ->whereDate('a.date_activite', $date)
            ->whereIn('a.statut', [StatutActivite::EnAttente->value, StatutActivite::Validee->value])
            ->when($exclureId !== null, fn (Builder $q) => $q->where('a.id_activite', '!=', $exclureId))
            ->when(
                $clubId !== null,
                fn (Builder $q) => $q->whereExists(fn (Builder $s) => $s
                    ->from('proposer as p')
                    ->whereColumn('p.id_activite', 'a.id_activite')
                    ->where('p.id_club', $clubId)),
                fn (Builder $q) => $q->where('a.id_ade', $adeId),
            )
            ->pluck('a.nom');

        $cible = Str::lower(Str::squish($nom));
        $doublon = $existantes->contains(fn ($autre) => Str::lower(Str::squish((string) $autre)) === $cible);

        if ($doublon) {
            throw ValidationException::withMessages([
                'nom' => __('Une activité avec ce nom est déjà en attente ou validée à cette date.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function propositionInchangee(object $activite, array $data): bool
    {
        return Str::squish((string) $activite->nom) === Str::squish((string) $data['nom'])
            && Str::squish((string) $activite->description) === Str::squish((string) $data['description'])
            && substr((string) $activite->date_activite, 0, 10) === $data['date_activite']
            && substr((string) $activite->heure_debut, 0, 5) === $data['heure_debut']
            && substr((string) $activite->heure_fin, 0, 5) === $data['heure_fin']
            && Str::squish((string) ($activite->lieu ?? '')) === Str::squish((string) ($data['lieu'] ?? ''))
            && round((float) $activite->budget, 2) === round((float) $data['budget'], 2);
    }

    /**
     * @param  array<string, mixed>  $proposition
     * @return array<string, mixed>
     */
    private function presenter(int $id, array $proposition, ?object $demande): array
    {
        $data = $proposition['data'];
        $modifiable = $this->circuit->modifiable($demande, $proposition['ade_id'] !== null);

        return [
            'id_activite' => $id,
            'nom' => $data['nom'],
            'description' => $data['description'],
            'date_activite' => $data['date_activite'],
            'heure_debut' => $data['heure_debut'],
            'heure_fin' => $data['heure_fin'],
            'lieu' => $data['lieu'],
            'statut' => StatutActivite::EnAttente->value,
            'club' => $proposition['nom'],
            'id_club' => $proposition['club_id'],
            'id_ade' => $proposition['ade_id'],
            'is_ade' => $proposition['ade_id'] !== null,
            'modifiable' => $modifiable,
            'actions' => $modifiable ? ['modifier', 'annuler'] : ['annuler'],
            'budget' => (float) $data['budget'],
            'circuit' => $demande !== null,
            ...$this->circuit->presenter($demande),
        ];
    }

    public function store(Request $request, CommunicationService $messages): JsonResponse
    {
        abort_unless($this->circuit->actif(), 503, __('Le circuit de validation des activités n’est pas encore activé.'));

        $proposition = $this->proposition($request);
        $this->exigerPdf($proposition['pdf']);
        $this->exigerParrain($proposition['club_id']);
        $data = [...$proposition['data'], 'statut' => StatutActivite::EnAttente->value];
        if ($proposition['ade_id'] !== null) {
            $data['id_ade'] = $proposition['ade_id'];
        }

        [$id, $enAttente, $demande] = DB::transaction(function () use ($request, $data, $proposition) {
            $this->verrouillerOrganisateur($proposition['club_id'], $proposition['ade_id']);

            $actuelles = $this->compterEnAttente($proposition['club_id'], $proposition['ade_id']);
            if ($actuelles >= self::MAX_EN_ATTENTE) {
                throw ValidationException::withMessages([
                    'id_club' => __('Attendez une décision avant de proposer une autre activité.'),
                ]);
            }

            $this->exigerSansDoublon(
                $proposition['club_id'],
                $proposition['ade_id'],
                (string) $data['nom'],
                (string) $data['date_activite'],
            );

            $id = TableKey::insert('activite', 'id_activite', $data);
            if ($proposition['club_id'] !== null) {
                DB::table('proposer')->insert(['id_activite' => $id, 'id_club' => $proposition['club_id']]);
            }

            $demande = $this->circuit->demarrer($id, $request->user(), EtapeActivite::initiale($proposition['ade_id'] !== null), $proposition['pdf']);

            return [$id, $actuelles + 1, $demande];
        });

        $this->notifierDecideurs($messages, $request->user(), $id, (string) $data['nom'], $proposition['nom'], $this->circuit->etape($demande), array_filter([$proposition['club_id']]));

        return response()->json([
            'id' => $id,
            'message' => __('Proposition transmise.'),
            'en_attente' => $enAttente,
            'activite' => [
                ...$this->presenter($id, $proposition, $demande),
                'salle' => null,
                'salle_demandee' => false,
                'commentaire' => null,
                'inscrits' => 0,
                'inscrit' => false,
                'refus_count' => 0,
                'refus_definitif' => false,
                'resoumissions_restantes' => self::MAX_REFUS,
            ],
        ], 201);
    }

    private function enAttente(int $id): object
    {
        $activite = DB::table('activite')->where('id_activite', $id)->lockForUpdate()->first();
        abort_unless($activite, 404);
        abort_if($activite->statut !== StatutActivite::EnAttente->value, 409, __('Cette activité n’est plus en attente.'));

        return $activite;
    }

    public function update(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        return $this->corriger($request, $id, StatutActivite::EnAttente, __('Proposition modifiée.'), $messages);
    }

    public function resoumettre(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        return $this->corriger($request, $id, StatutActivite::Refusee, __('Proposition soumise à nouveau.'), $messages);
    }

    private function corriger(Request $request, int $id, StatutActivite $attendu, string $message, CommunicationService $messages): JsonResponse
    {
        abort_unless($this->circuit->actif(), 503, __('Le circuit de validation des activités n’est pas encore activé.'));

        $proposition = $this->proposition($request);
        $data = $proposition['data'];
        $estAde = $proposition['ade_id'] !== null;

        [$liberees, $enAttente, $nbRefus, $demande] = DB::transaction(function () use ($request, $id, $proposition, $data, $attendu, $estAde) {
            $this->verrouillerOrganisateur($proposition['club_id'], $proposition['ade_id']);

            $activite = $this->access->trouver($id, verrou: true);
            $this->access->exigerStatut($activite, [$attendu], $attendu === StatutActivite::EnAttente
                ? __('Cette activité n’est plus en attente.')
                : __('Cette activité n’est pas refusée.'));

            $clubs = $this->access->clubsDe($id);
            abort_unless($proposition['club_id'] !== null
                ? $clubs === [$proposition['club_id']]
                : $clubs === [] && (int) ($activite->id_ade ?? 0) === $proposition['ade_id'], 403);

            $nbRefus = DB::table('decider')
                ->where('id_activite', $id)
                ->where('statut_validation', StatutActivite::Refusee->value)
                ->count();

            $demande = $this->circuit->demande($id);

            if ($attendu === StatutActivite::EnAttente) {
                abort_unless($this->circuit->modifiable($demande, $estAde), 409, __('Cette demande est déjà en cours de validation : elle ne peut plus être modifiée.'));
            } else {
                abort_if($nbRefus >= self::MAX_REFUS, 409, __('Cette activité est refusée définitivement après 3 refus.'));

                if ($demande === null) {
                    $this->exigerPdf($proposition['pdf']);
                }
                $this->exigerParrain($proposition['club_id']);

                if ($proposition['pdf'] === null && $this->propositionInchangee($activite, $data)) {
                    throw ValidationException::withMessages([
                        'nom' => __('Modifiez au moins un élément avant de soumettre à nouveau.'),
                    ]);
                }
            }

            $this->exigerSansDoublon(
                $proposition['club_id'],
                $proposition['ade_id'],
                (string) $data['nom'],
                (string) $data['date_activite'],
                exclureId: $id,
            );

            DB::table('activite')->where('id_activite', $id)->update([...$data, 'statut' => StatutActivite::EnAttente->value]);

            if ($demande !== null || $proposition['pdf'] !== null) {
                // An edit keeps the current step: a request from before the circuit stays with Student Life.
                $etape = $attendu === StatutActivite::EnAttente ? $this->circuit->etape($demande) : EtapeActivite::initiale($estAde);
                $demande = $this->circuit->demarrer($id, $request->user(), $etape, $proposition['pdf']);
            }

            $creneauChange = substr((string) $activite->date_activite, 0, 10) !== $data['date_activite']
                || substr((string) $activite->heure_debut, 0, 5) !== $data['heure_debut']
                || substr((string) $activite->heure_fin, 0, 5) !== $data['heure_fin'];

            $liberees = $creneauChange ? $this->reservations->liberer($id) : 0;
            $enAttente = $this->compterEnAttente($proposition['club_id'], $proposition['ade_id']);

            return [$liberees, $enAttente, $nbRefus, $demande];
        });

        if ($attendu === StatutActivite::Refusee) {
            $this->notifierDecideurs($messages, $request->user(), $id, (string) $data['nom'], $proposition['nom'], $this->circuit->etape($demande), array_filter([$proposition['club_id']]));
        }

        return response()->json([
            'message' => $liberees > 0
                ? $message.' '.__('Le créneau a changé : refaites la demande de salle.')
                : $message,
            'en_attente' => $enAttente,
            'activite' => [
                ...$this->presenter($id, $proposition, $demande),
                'refus_count' => $nbRefus,
                'refus_definitif' => false,
                'resoumissions_restantes' => max(0, self::MAX_REFUS - $nbRefus),
                ...($liberees > 0 ? ['salle' => null, 'salle_demandee' => false] : []),
            ],
        ]);
    }

    public function decider(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'statut' => ['required', 'in:validee,refusee,'.CircuitActivite::TRANSMISE],
            'commentaire' => ['required_if:statut,refusee', 'nullable', 'string', 'max:1000'],
        ], ['commentaire.required_if' => __('Précisez le motif du refus.')]);

        $refus = $data['statut'] === StatutActivite::Refusee->value;

        [$activite, $clubs, $suivante, $nbRefus] = DB::transaction(function () use ($user, $data, $id, $refus) {
            $activite = $this->enAttente($id);
            $clubs = $this->access->clubsDe($id);
            abort_unless($clubs !== [] || ($activite->id_ade ?? null) !== null, 404);

            $demande = $this->circuit->demande($id);
            $etape = $this->circuit->etape($demande);
            abort_unless($this->circuit->estDecideur($user, $etape, $clubs), 403, __('Cette demande attend la décision de : :etape.', ['etape' => $etape->label()]));

            $transfert = $data['statut'] === CircuitActivite::TRANSMISE;
            if ($transfert && ($demande === null || $etape !== EtapeActivite::Responsable)) {
                throw ValidationException::withMessages(['statut' => __('Seule la vie estudiantine peut transmettre une demande au secrétariat général.')]);
            }
            $suivante = match (true) {
                $refus => null,
                $transfert => EtapeActivite::Secretaire,
                default => $etape->suivante(),
            };

            TableKey::insert('decider', 'id_decision', [
                'id_activite' => $id,
                'id_utilisateur' => $user->getKey(),
                'statut_validation' => $suivante === null ? $data['statut'] : CircuitActivite::TRANSMISE,
                'date_decision' => now(),
                'commentaire' => $data['commentaire'] ?? null,
            ]);
            if ($suivante !== null) {
                $this->circuit->avancer($id, $suivante);
            } else {
                DB::table('activite')->where('id_activite', $id)->update(['statut' => $data['statut']]);
            }
            if ($refus) {
                $this->reservations->liberer($id, activiteRefusee: true);
            }

            $nbRefus = DB::table('decider')
                ->where('id_activite', $id)
                ->where('statut_validation', StatutActivite::Refusee->value)
                ->count();

            return [$activite, $clubs, $suivante, $nbRefus];
        });

        $statut = $suivante === null ? $data['statut'] : StatutActivite::EnAttente->value;
        $definitif = $refus && $nbRefus >= self::MAX_REFUS;

        // Dispatch in-app message and deferred emails only after the decision transaction commits.
        if ($suivante !== null) {
            $organisateur = $clubs === [] ? 'ADE' : DB::table('club')->whereIn('id_club', $clubs)->orderBy('nom')->pluck('nom')->implode(', ');
            $this->notifierDecideurs($messages, $user, $id, (string) $activite->nom, $organisateur, $suivante, $clubs);
        } else {
            $this->notifierOrganisateurs($messages, $user, $activite, $data, $definitif);
        }

        return response()->json([
            'message' => $suivante === null ? __('Décision enregistrée.') : __('Demande transmise à : :etape.', ['etape' => $suivante->label()]),
            'activite' => [
                'id_activite' => $id,
                'statut' => $statut,
                'commentaire' => $data['commentaire'] ?? null,
                'modifiable' => false,
                'refus_count' => $nbRefus,
                'refus_definitif' => $definitif,
                'resoumissions_restantes' => max(0, self::MAX_REFUS - $nbRefus),
                'actions' => $statut === StatutActivite::Validee->value
                    ? array_values(array_filter(['annuler', 'participants', 'documents', substr((string) $activite->date_activite, 0, 10) <= today()->toDateString() ? 'realiser' : null]))
                    : [],
            ],
        ]);
    }

    /**
     * Download the PDF request: organizers, staff, the sponsor, and the ADE while it must decide.
     */
    public function demande(Request $request, int $id): Response
    {
        abort_unless($this->circuit->actif(), 404);
        $user = $request->user();
        $activite = $this->access->trouver($id);
        $clubs = $this->access->clubsDe($id);
        $demande = $this->circuit->demande($id);
        abort_if($demande === null, 404, __('Fichier introuvable.'));
        abort_unless($this->access->peutConsulter($user, $activite, $clubs)
            || ($activite->statut === StatutActivite::EnAttente->value && $this->circuit->estDecideur($user, $this->circuit->etape($demande), $clubs)), 403, __('Vous n’avez pas accès à cette demande.'));

        return MessageAttachments::serve((object) [
            'original_name' => $demande->pdf_name,
            'mime_type' => 'application/pdf',
            'is_image' => false,
            'content' => DB::table('activity_requests')->where('id_activite', $id)->value('pdf_content'),
        ]);
    }

    /**
     * @param  list<int>  $clubIds
     */
    private function notifierDecideurs(CommunicationService $messages, User $auteur, int $id, string $nom, string $organisateur, EtapeActivite $etape, array $clubIds): void
    {
        $messages->notifyUsers(
            sender: $auteur,
            recipients: $this->circuit->decideurs($etape, $clubIds),
            audienceType: 'activite',
            audienceTarget: (string) $id,
            audienceLabel: fn () => $etape->label(),
            category: 'officiel',
            subject: fn () => __('Activité à examiner — :nom', ['nom' => $nom]),
            body: fn () => __('La demande d’activité « :nom » (:organisateur) attend votre décision. Ouvrez la page Activités pour lire le PDF et répondre.', ['nom' => $nom, 'organisateur' => $organisateur]),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notifierOrganisateurs(CommunicationService $messages, User $responsable, object $activite, array $data, bool $definitif = false): void
    {
        $nom = (string) $activite->nom;
        $validee = $data['statut'] === StatutActivite::Validee->value;
        $ade = ($activite->id_ade ?? null) !== null;

        $messages->notifyUsers(
            sender: $responsable,
            recipients: $this->access->organisateurs($activite),
            audienceType: 'activite',
            audienceTarget: (string) $activite->id_activite,
            audienceLabel: fn () => $ade ? __('Bureau de l’ADE') : __('Présidence des clubs organisateurs'),
            category: 'officiel',
            subject: fn () => $validee
                ? __('Activité validée — :nom', ['nom' => $nom])
                : __('Activité refusée — :nom', ['nom' => $nom]),
            body: fn () => trim(($validee
                ? __('Votre activité « :nom » a été validée.', ['nom' => $nom])
                : __('Votre activité « :nom » a été refusée.', ['nom' => $nom]))."\n\n".($data['commentaire'] ?? '').($definitif ? "\n\n".__('Après 3 refus, cette activité ne peut plus être soumise à nouveau.') : '')),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );
    }
}
