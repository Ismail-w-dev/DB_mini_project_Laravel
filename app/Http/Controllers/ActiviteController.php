<?php

namespace App\Http\Controllers;

use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Models\ClubSanction;
use App\Models\User;
use App\Services\Administration\CommunicationService;
use App\Services\DashboardScope;
use App\Services\DashboardService;
<<<<<<< HEAD
use App\Support\DbSchema;
=======
>>>>>>> 4d04360 (club workflow)
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
<<<<<<< HEAD
=======
use Illuminate\Support\Facades\Schema;
>>>>>>> 4d04360 (club workflow)
use Illuminate\Support\Str;

class ActiviteController extends Controller
{
<<<<<<< HEAD
    private const DEFAULT_LIMIT = 200;

    private const MAX_LIMIT = 200;
=======
    /** @var array<string, bool> */
    private array $generatedKeys = [];
>>>>>>> 4d04360 (club workflow)

    public function __construct(private DashboardService $dashboard) {}

    private function estPresident(?string $fonction): bool
    {
        return in_array(Str::lower(Str::ascii(trim((string) $fonction))), ['president', 'presidente'], true);
    }

    /**
     * @return array<int, string>
     */
    private function clubsPresides(User $user, DashboardScope $scope): array
    {
        if ($user->role !== User::ROLE_ETUDIANT || $scope->type !== DashboardScope::BUREAU) {
            return [];
        }

        $clubs = [];
        foreach ($scope->clubs as $club) {
            if ($this->estPresident($club['fonction'])) {
                $clubs[(int) $club['id']] = $club['nom'];
            }
        }

        return $clubs;
    }

    private function blocage(User $user, int $clubId): ?string
    {
<<<<<<< HEAD
        return $this->blocagesParClub($user, [$clubId])[$clubId] ?? null;
    }

    /**
     * Resolves proposal restrictions for all given clubs in at most 2 queries (instead of 2 * N).
     *
     * @param  list<int>  $clubIds
     * @return array<int, string|null>
     */
    private function blocagesParClub(User $user, array $clubIds): array
    {
        if ($clubIds === []) {
            return [];
        }

        $action = SanctionCapability::ProposeActivity;
        if ($user->hasRestriction($action)) {
            return array_fill_keys($clubIds, 'Votre compte ne peut pas proposer d’activité actuellement.');
        }

        $sanctionsByClub = ClubSanction::active()
            ->whereIn('club_id', $clubIds)
            ->get(['club_id', 'type', 'capabilities'])
            ->groupBy('club_id');

        $result = [];
        foreach ($clubIds as $clubId) {
            $blocked = $sanctionsByClub->get($clubId, collect())->contains(
                fn (ClubSanction $sanction) => $sanction->type === ClubSanction::TYPE_SUSPENSION
                    || in_array($action->value, $sanction->capabilities ?? [], true),
            );
            $result[$clubId] = $blocked ? 'Une sanction empêche ce club de proposer une activité.' : null;
        }

        return $result;
=======
        $action = SanctionCapability::ProposeActivity;
        if ($user->hasRestriction($action)) {
            return 'Votre compte ne peut pas proposer d’activité actuellement.';
        }

        foreach (ClubSanction::active()->where('club_id', $clubId)->get() as $sanction) {
            if ($sanction->type === ClubSanction::TYPE_SUSPENSION || in_array($action->value, $sanction->capabilities ?? [], true)) {
                return 'Une sanction empêche ce club de proposer une activité.';
            }
        }

        return null;
>>>>>>> 4d04360 (club workflow)
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $this->dashboard->scopeFor($user);
<<<<<<< HEAD
        $presides = $this->clubsPresides($user, $scope);
        $blocages = $this->blocagesParClub($user, array_keys($presides));

        $clubs = [];
        foreach ($presides as $id => $nom) {
            $clubs[] = ['id' => $id, 'nom' => $nom, 'blocage' => $blocages[$id] ?? null];
        }

        $hasAdeColumn = DbSchema::hasColumn('activite', 'id_ade');
        $hasParticiper = DbSchema::hasTable('participer');
=======
        $clubs = [];
        foreach ($this->clubsPresides($user, $scope) as $id => $nom) {
            $clubs[] = ['id' => $id, 'nom' => $nom, 'blocage' => $this->blocage($user, $id)];
        }

        $hasAdeColumn = Schema::hasColumn('activite', 'id_ade');
        $hasParticiper = Schema::hasTable('participer');
>>>>>>> 4d04360 (club workflow)
        $etudiant = $scope->type === DashboardScope::ETUDIANT;

        $query = DB::table('activite as a');

        if ($etudiant) {
            $mesClubs = DB::table('adherer')->where('id_utilisateur', $user->getKey())->select('id_club');
            $query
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
                });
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

<<<<<<< HEAD
        $statutFilter = (string) $request->query('statut', '');
        $validStatuts = array_column(StatutActivite::cases(), 'value');
        if ($statutFilter !== '' && in_array($statutFilter, $validStatuts, true)) {
            $query->where('a.statut', $statutFilter);
        }

=======
>>>>>>> 4d04360 (club workflow)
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
<<<<<<< HEAD
        if (! $etudiant) {
            $columns[] = 'a.budget';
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

=======
        $query->select($columns);

        if (! $etudiant) {
            $query->addSelect('a.budget');
            $query->addSelect(['commentaire' => DB::table('decider')
                ->select('commentaire')
                ->whereColumn('id_activite', 'a.id_activite')
                ->orderByDesc('date_decision')
                ->limit(1)]);
        }

        $rows = $query->orderByDesc('a.date_activite')->orderByDesc('a.id_activite')->get();
>>>>>>> 4d04360 (club workflow)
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
<<<<<<< HEAD
        $commentsByActivity = (! $etudiant && $activityIds !== [])
            ? $this->loadLatestCommentsByActivity($activityIds)
            : [];
=======
>>>>>>> 4d04360 (club workflow)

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
                'modifiable' => $row->statut === StatutActivite::EnAttente->value
                    && $nbClubs === 1
                    && $firstClubId !== null
<<<<<<< HEAD
                    && isset($presides[$firstClubId])
                    && ($blocages[$firstClubId] ?? null) === null,
=======
                    && collect($clubs)->contains(fn ($c) => (int) $c['id'] === $firstClubId && ! $c['blocage']),
>>>>>>> 4d04360 (club workflow)
            ];

            if (! $etudiant) {
                $item['budget'] = $row->budget === null ? null : (float) $row->budget;
<<<<<<< HEAD
                $item['commentaire'] = $commentsByActivity[$id] ?? null;
=======
                $item['commentaire'] = $row->commentaire;
>>>>>>> 4d04360 (club workflow)
            }

            $activites[] = $item;
        }

        return response()->json([
            'activites' => $activites,
            'clubs' => $clubs,
            'is_student' => $etudiant,
<<<<<<< HEAD
            'has_more' => $hasMore,
=======
>>>>>>> 4d04360 (club workflow)
        ]);
    }

    /**
<<<<<<< HEAD
     * Loads the latest decision comment per activity in a single batched query (avoids per-row correlated subquery).
     *
     * @param  list<int>  $activityIds
     * @return array<int, string|null>
     */
    private function loadLatestCommentsByActivity(array $activityIds): array
    {
        if (DB::getDriverName() === 'pgsql') {
            return DB::table('decider')
                ->whereIn('id_activite', $activityIds)
                ->selectRaw('distinct on (id_activite) id_activite, commentaire')
                ->orderBy('id_activite')
                ->orderByDesc('date_decision')
                ->pluck('commentaire', 'id_activite')
                ->all();
        }

        $comments = [];
        $rows = DB::table('decider')
            ->whereIn('id_activite', $activityIds)
            ->orderByDesc('date_decision')
            ->get(['id_activite', 'commentaire']);

        foreach ($rows as $row) {
            $actId = (int) $row->id_activite;
            if (! array_key_exists($actId, $comments)) {
                $comments[$actId] = $row->commentaire;
            }
        }

        return $comments;
    }

    /**
=======
>>>>>>> 4d04360 (club workflow)
     * Loads confirmed or pending booked rooms per activity in a single DB-portable query.
     *
     * @param  list<int>  $activityIds
     * @return array<int, array{salle: string|null, salle_demandee: bool}>
     */
    private function loadRoomsByActivity(array $activityIds): array
    {
<<<<<<< HEAD
        if ($activityIds === [] || ! DbSchema::hasTable('reservation') || ! DbSchema::hasTable('porter_sur')) {
=======
        if ($activityIds === [] || ! Schema::hasTable('reservation') || ! Schema::hasTable('porter_sur')) {
>>>>>>> 4d04360 (club workflow)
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
<<<<<<< HEAD
     * @return array{data: array<string, mixed>, club_id: int, club_nom: string}
=======
     * @return array<string, mixed>
>>>>>>> 4d04360 (club workflow)
     */
    private function proposition(Request $request): array
    {
        $user = $request->user();
        $clubs = $this->clubsPresides($user, $this->dashboard->scopeFor($user));
        $clubId = $request->integer('id_club');
        abort_unless(isset($clubs[$clubId]), 403, 'Seul le président de ce club peut proposer une activité.');
        $motif = $this->blocage($user, $clubId);
        if ($motif !== null) {
            abort(403, $motif);
        }

        $validated = $request->validate([
            'id_club' => ['required', 'integer'],
            'nom' => ['required', 'string', 'max:50'],
            'description' => ['required', 'string', 'max:2000'],
            'date_activite' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'lieu' => ['nullable', 'string', 'max:50'],
            'budget' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
        ], [
            'date_activite.after_or_equal' => 'Choisissez aujourd’hui ou une date future.',
            'heure_fin.after' => 'La fin doit être après le début.',
        ]);

        // Keep lieu null when blank so confirmed room bookings are never shadowed on the Dashboard.
        $validated['lieu'] = isset($validated['lieu']) && trim((string) $validated['lieu']) !== ''
            ? trim((string) $validated['lieu'])
            : null;

<<<<<<< HEAD
        unset($validated['id_club']);

        return [
            'data' => $validated,
            'club_id' => $clubId,
            'club_nom' => $clubs[$clubId],
        ];
=======
        return $validated;
>>>>>>> 4d04360 (club workflow)
    }

    public function store(Request $request): JsonResponse
    {
<<<<<<< HEAD
        ['data' => $data, 'club_id' => $clubId, 'club_nom' => $clubNom] = $this->proposition($request);
=======
        $data = $this->proposition($request);
        $clubId = (int) $data['id_club'];
        unset($data['id_club']);
>>>>>>> 4d04360 (club workflow)
        $data['statut'] = StatutActivite::EnAttente->value;

        $id = DB::transaction(function () use ($data, $clubId) {
            $id = $this->insertRow('activite', 'id_activite', $data);
            DB::table('proposer')->insert(['id_activite' => $id, 'id_club' => $clubId]);

            return $id;
        });

<<<<<<< HEAD
        return response()->json([
            'id' => $id,
            'message' => 'Proposition transmise.',
            'activite' => [
                'id_activite' => $id,
                'nom' => $data['nom'],
                'description' => $data['description'],
                'date_activite' => $data['date_activite'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'lieu' => $data['lieu'],
                'salle' => null,
                'salle_demandee' => false,
                'statut' => StatutActivite::EnAttente->value,
                'club' => $clubNom,
                'id_club' => $clubId,
                'is_ade' => false,
                'modifiable' => true,
                'budget' => (float) $data['budget'],
                'commentaire' => null,
            ],
        ], 201);
=======
        return response()->json(['id' => $id, 'message' => 'Proposition transmise.'], 201);
>>>>>>> 4d04360 (club workflow)
    }

    private function enAttente(int $id): object
    {
        $activite = DB::table('activite')->where('id_activite', $id)->lockForUpdate()->first();
        abort_unless($activite, 404);
        abort_if($activite->statut !== StatutActivite::EnAttente->value, 409, 'Cette activité n’est plus en attente.');

        return $activite;
    }

    public function update(Request $request, int $id): JsonResponse
    {
<<<<<<< HEAD
        ['data' => $data, 'club_id' => $clubId, 'club_nom' => $clubNom] = $this->proposition($request);
=======
        $data = $this->proposition($request);
        $clubId = (int) $data['id_club'];
        unset($data['id_club']);
>>>>>>> 4d04360 (club workflow)

        DB::transaction(function () use ($id, $clubId, $data) {
            $this->enAttente($id);
            $clubs = DB::table('proposer')->where('id_activite', $id)->pluck('id_club');
            abort_unless($clubs->count() === 1 && (int) $clubs->first() === $clubId, 403);
            DB::table('activite')->where('id_activite', $id)->update($data);
        });

<<<<<<< HEAD
        return response()->json([
            'message' => 'Proposition modifiée.',
            'activite' => [
                'id_activite' => $id,
                'nom' => $data['nom'],
                'description' => $data['description'],
                'date_activite' => $data['date_activite'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'lieu' => $data['lieu'],
                'statut' => StatutActivite::EnAttente->value,
                'club' => $clubNom,
                'id_club' => $clubId,
                'modifiable' => true,
                'budget' => (float) $data['budget'],
            ],
        ]);
=======
        return response()->json(['message' => 'Proposition modifiée.']);
>>>>>>> 4d04360 (club workflow)
    }

    public function decider(Request $request, int $id, CommunicationService $messages): JsonResponse
    {
        abort_unless($request->user()->role === User::ROLE_RESPONSABLE, 403);
        $data = $request->validate([
            'statut' => ['required', 'in:validee,refusee'],
            'commentaire' => ['required_if:statut,refusee', 'nullable', 'string', 'max:1000'],
        ], ['commentaire.required_if' => 'Précisez le motif du refus.']);

<<<<<<< HEAD
        $hasAdeColumn = DbSchema::hasColumn('activite', 'id_ade');
=======
        $hasAdeColumn = Schema::hasColumn('activite', 'id_ade');
>>>>>>> 4d04360 (club workflow)

        $activite = DB::transaction(function () use ($request, $data, $id, $hasAdeColumn) {
            $activite = $this->enAttente($id);
            $hasClubs = DB::table('proposer')->where('id_activite', $id)->exists();
            $isAde = $hasAdeColumn && $activite->id_ade !== null;
            abort_unless($hasClubs || $isAde, 404);

            $this->insertRow('decider', 'id_decision', [
                'id_activite' => $id,
                'id_utilisateur' => $request->user()->getKey(),
                'statut_validation' => $data['statut'],
                'date_decision' => now(),
                'commentaire' => $data['commentaire'] ?? null,
            ]);
            DB::table('activite')->where('id_activite', $id)->update(['statut' => $data['statut']]);

            return $activite;
        });

        // Dispatch in-app message and deferred emails only after the decision transaction commits.
        $this->notifierOrganisateurs($messages, $request->user(), $activite, $data, $hasAdeColumn);

<<<<<<< HEAD
        return response()->json([
            'message' => 'Décision enregistrée.',
            'activite' => [
                'id_activite' => $id,
                'statut' => $data['statut'],
                'commentaire' => $data['commentaire'] ?? null,
                'modifiable' => false,
            ],
        ]);
=======
        return response()->json(['message' => 'Décision enregistrée.']);
>>>>>>> 4d04360 (club workflow)
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function notifierOrganisateurs(
        CommunicationService $messages,
        User $responsable,
        object $activite,
        array $data,
        bool $hasAdeColumn,
    ): void {
        $id = (int) $activite->id_activite;

        $membres = DB::table('proposer as p')
            ->join('bureau as b', 'p.id_club', '=', 'b.id_club')
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('p.id_activite', $id)
            ->where('b.statut_mandat', 'actif')
            ->whereDate('b.date_debut_mandat', '<=', today())
            ->where(fn ($q) => $q->whereNull('b.date_fin_mandat')->orWhereDate('b.date_fin_mandat', '>=', today()))
            ->get(['ap.id_utilisateur', 'ap.fonction']);

        $ids = $membres
            ->filter(fn ($m) => $this->estPresident($m->fonction))
            ->pluck('id_utilisateur')
            ->all();

        $audienceLabel = 'Présidence des clubs organisateurs';

<<<<<<< HEAD
        if ($ids === [] && $hasAdeColumn && $activite->id_ade !== null && DbSchema::hasTable('composer')) {
=======
        if ($ids === [] && $hasAdeColumn && $activite->id_ade !== null && Schema::hasTable('composer')) {
>>>>>>> 4d04360 (club workflow)
            $ids = DB::table('composer')
                ->where('id_ade', $activite->id_ade)
                ->pluck('id_utilisateur')
                ->all();
            $audienceLabel = 'Bureau de l’ADE';
        }

        if ($ids === []) {
            return;
        }

        $nom = (string) $activite->nom;
        $statut = $data['statut'] === StatutActivite::Validee->value ? 'validée' : 'refusée';

        $messages->notifyUsers(
            sender: $responsable,
            recipients: User::whereIn('id_utilisateur', array_unique($ids))->get(),
            audienceType: 'activite',
            audienceTarget: (string) $id,
            audienceLabel: $audienceLabel,
            category: 'officiel',
            subject: "Activité $statut — $nom",
            body: trim("Votre activité « $nom » a été $statut.\n\n".($data['commentaire'] ?? '')),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );
    }

    /**
     * Inserts a row and returns its integer primary key. Supports both auto-generated keys
     * (identity/serial in PostgreSQL, INTEGER PRIMARY KEY in SQLite) and plain bigint PKs in Supabase.
     *
     * @param  array<string, mixed>  $row
     */
    private function insertRow(string $table, string $key, array $row): int
    {
<<<<<<< HEAD
        if (DbSchema::hasGeneratedKey($table, $key)) {
=======
        if (DB::getDriverName() !== 'pgsql') {
            return (int) DB::table($table)->insertGetId($row, $key);
        }

        $this->generatedKeys[$table] ??= (bool) DB::scalar(
            "select a.attidentity <> '' or d.adbin is not null
             from pg_attribute a left join pg_attrdef d on d.adrelid = a.attrelid and d.adnum = a.attnum
             where a.attrelid = ?::regclass and a.attname = ?",
            [$table, $key],
        );

        if ($this->generatedKeys[$table]) {
>>>>>>> 4d04360 (club workflow)
            return (int) DB::table($table)->insertGetId($row, $key);
        }

        // Advisory transaction lock serializes max(id)+1 allocation when Supabase PK has no sequence.
        DB::statement('select pg_advisory_xact_lock(hashtext(?))', ["{$table}.{$key}"]);
        $id = (int) DB::table($table)->max($key) + 1;
        DB::table($table)->insert([$key => $id, ...$row]);

        return $id;
    }
}
