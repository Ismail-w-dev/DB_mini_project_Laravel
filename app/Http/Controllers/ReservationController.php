<?php

namespace App\Http\Controllers;

use App\Enums\SanctionCapability;
use App\Enums\StatutActivite;
use App\Enums\StatutReservation;
use App\Models\User;
use App\Services\Activites\ActiviteAccess;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Reservations\ReservationService;
use App\Support\DbSchema;
use App\Support\TableKey;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservationController extends Controller
{
    private const LIMIT = 200;

    public function __construct(
        private ActiviteAccess $access,
        private ReservationService $reservations,
        private AuditService $audit,
        private CommunicationService $messages,
    ) {}

    public function espaces(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? today()->toDateString();

        $occupations = DB::table('reservation as r')
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->leftJoin('activite as a', 'a.id_activite', '=', 'r.id_activite')
            ->whereDate('r.date_reservation', $date)
            ->whereIn('r.statut_reservation', [StatutReservation::Acceptee->value, StatutReservation::EnAttente->value])
            ->orderBy('r.heure_debut')
            ->get(['ps.num_espace', 'r.id_reservation', 'r.heure_debut', 'r.heure_fin', 'r.statut_reservation', 'a.nom', 'a.statut as statut_activite'])
            ->groupBy('num_espace');

        return response()->json([
            'date' => $date,
            'espaces' => DB::table('espace')->orderBy('num_espace')->get()->map(fn (object $espace) => [
                'num_espace' => $espace->num_espace,
                'type_espace' => $espace->type_espace,
                'capacite' => (int) $espace->capacite,
                'disponible' => (bool) $espace->disponibilite,
                'occupations' => $occupations->get($espace->num_espace, collect())->map(fn (object $o) => [
                    'id' => (int) $o->id_reservation,
                    'heure_debut' => $o->heure_debut,
                    'heure_fin' => $o->heure_fin,
                    'statut' => $o->statut_reservation,
                    'activite' => $o->statut_activite === StatutActivite::EnAttente->value ? null : $o->nom,
                ])->values(),
            ]),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $scope = $this->access->scope($user);
        $ade = $this->access->adeCourante($user);
        $staff = $scope->isGlobal();
        $presides = $this->access->clubsPresides($user, $scope);

        $lignes = DB::table('reservation as r')
            ->leftJoin('activite as a', 'a.id_activite', '=', 'r.id_activite')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'r.id_utilisateur')
            ->when(! $staff, fn (Builder $q) => $q->where(fn (Builder $visible) => $visible
                ->whereExists(fn (Builder $s) => $s->from('effectuer as ef')
                    ->whereColumn('ef.id_reservation', 'r.id_reservation')
                    ->whereIn('ef.id_club', $scope->clubIds ?? []))
                ->when($ade !== null, fn (Builder $q) => $q->orWhere('a.id_ade', $ade['id']))))
            ->orderByRaw('case when r.statut_reservation = ? then 0 else 1 end', [StatutReservation::EnAttente->value])
            ->orderByDesc('r.date_reservation')->orderByDesc('r.id_reservation')
            ->limit(self::LIMIT)
            ->get(['r.*', 'a.nom as activite', 'a.statut as statut_activite', 'a.id_ade', 'u.prenom', 'u.nom']);

        $ids = $lignes->pluck('id_reservation')->all();
        $espaces = DB::table('porter_sur as ps')->join('espace as e', 'e.num_espace', '=', 'ps.num_espace')
            ->whereIn('ps.id_reservation', $ids)->orderBy('ps.num_espace')
            ->get(['ps.id_reservation', 'ps.num_espace', 'e.capacite'])->groupBy('id_reservation');
        $clubs = DB::table('effectuer as ef')->join('club as c', 'c.id_club', '=', 'ef.id_club')
            ->whereIn('ef.id_reservation', $ids)->orderBy('c.nom')
            ->get(['ef.id_reservation', 'c.id_club', 'c.nom'])->groupBy('id_reservation');
        $conflits = $staff ? $this->conflits($lignes->where('statut_reservation', StatutReservation::EnAttente->value), $espaces) : [];
        $aujourdhui = today()->toDateString();

        return response()->json([
            'reservations' => $lignes->map(function (object $r) use ($espaces, $clubs, $staff, $presides, $ade, $aujourdhui, $conflits) {
                $sesClubs = $clubs->get($r->id_reservation, collect());
                $sien = $sesClubs->contains(fn ($c) => isset($presides[(int) $c->id_club]))
                    || ($ade !== null && $ade['president'] && $sesClubs->isEmpty() && (int) $r->id_ade === $ade['id']);
                $date = substr((string) $r->date_reservation, 0, 10);
                $attente = $r->statut_reservation === StatutReservation::EnAttente->value;
                $ouverte = ($attente || $r->statut_reservation === StatutReservation::Acceptee->value) && $date >= $aujourdhui;

                return [
                    'id' => (int) $r->id_reservation,
                    'date' => $date,
                    'heure_debut' => $r->heure_debut,
                    'heure_fin' => $r->heure_fin,
                    'motivation' => $r->motivation,
                    'statut' => $r->statut_reservation,
                    'activite' => $r->activite,
                    'statut_activite' => $r->statut_activite,
                    'organisateur' => $sesClubs->isNotEmpty() ? $sesClubs->pluck('nom')->implode(', ') : 'ADE',
                    'espaces' => $espaces->get($r->id_reservation, collect())->map(fn ($e) => ['num_espace' => $e->num_espace, 'capacite' => (int) $e->capacite])->values(),
                    'traitee_par' => trim(($r->prenom ?? '').' '.($r->nom ?? '')) ?: null,
                    'conflit' => in_array((int) $r->id_reservation, $conflits, true),
                    'peut_decider' => $staff && $attente,
                    'peut_annuler' => $ouverte && ($sien || ($staff && ! $attente)),
                ];
            }),
            'activites' => $this->activitesReservables($user, $presides, $ade),
            'peut_decider' => $staff,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'id_activite' => ['required', 'integer'],
            'espaces' => ['required', 'array', 'min:1', 'max:5'],
            'espaces.*' => ['string', 'max:50', 'distinct'],
            'heure_debut' => ['required', 'date_format:H:i'],
            'heure_fin' => ['required', 'date_format:H:i', 'after:heure_debut'],
            'motivation' => ['required', 'string', 'max:500'],
        ], [
            'espaces.required' => __('Choisissez au moins un espace.'),
            'heure_fin.after' => __('La fin doit être après le début.'),
        ]);

        $id = DB::transaction(function () use ($request, $user, $data) {
            $activite = $this->access->trouver((int) $data['id_activite'], verrou: true);
            $clubs = $this->access->clubsDe((int) $activite->id_activite);
            abort_unless($this->access->estOrganisateur($user, $activite, $clubs), 403, __('Seule la présidence de l’organisateur peut demander une salle.'));

            $blocages = $clubs === []
                ? [$this->access->blocageCompte($user, SanctionCapability::BookRoom)]
                : $this->access->blocagesParClub($user, $clubs, SanctionCapability::BookRoom);
            foreach (array_filter($blocages) as $motif) {
                abort(403, $motif);
            }

            $this->access->exigerStatut($activite, [StatutActivite::EnAttente, StatutActivite::Validee], __('Cette activité ne peut plus recevoir de réservation.'));
            $date = substr((string) $activite->date_activite, 0, 10);
            abort_if($date < today()->toDateString(), 409, __('La date de cette activité est passée.'));

            $espaces = $this->verrouillerEspaces($data['espaces']);
            $indisponibles = $espaces->filter(fn (object $e) => ! $e->disponibilite)->pluck('num_espace');
            if ($espaces->count() !== count($data['espaces']) || $indisponibles->isNotEmpty()) {
                throw ValidationException::withMessages(['espaces' => $indisponibles->isEmpty()
                    ? __('Un des espaces choisis n’existe pas.')
                    : __('Espace indisponible : :espaces.', ['espaces' => $indisponibles->implode(', ')])]);
            }

            $this->exigerLibre($date, $data['heure_debut'], $data['heure_fin'], $data['espaces']);

            $deja = $this->reservations
                ->chevauchements($date, $data['heure_debut'], $data['heure_fin'], $data['espaces'], [StatutReservation::EnAttente])
                ->where('r.id_activite', $activite->id_activite)
                ->exists();
            if ($deja) {
                throw ValidationException::withMessages(['espaces' => __('Une demande est déjà en attente pour cette activité sur ce créneau.')]);
            }

            $id = TableKey::insert('reservation', 'id_reservation', [
                'date_reservation' => $date,
                'motivation' => trim($data['motivation']),
                'statut_reservation' => StatutReservation::EnAttente->value,
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'id_utilisateur' => null,
                'id_activite' => $activite->id_activite,
            ]);
            DB::table('porter_sur')->insert(array_map(fn (string $e) => ['id_reservation' => $id, 'num_espace' => $e], $data['espaces']));
            if ($clubs !== []) {
                DB::table('effectuer')->insert(array_map(fn (int $c) => ['id_club' => $c, 'id_reservation' => $id], $clubs));
            }
            $this->tracer($request, 'reservation.demandee', $id, $activite, ['espaces' => $data['espaces']]);

            return $id;
        });

        return response()->json(['message' => __('Demande de salle transmise.'), 'id' => $id], 201);
    }

    public function decider(Request $request, int $id): JsonResponse
    {
        abort_unless($this->access->isStaff($request->user()), 403);
        $data = $request->validate([
            'statut' => ['required', 'in:acceptee,refusee'],
            'commentaire' => ['required_if:statut,refusee', 'nullable', 'string', 'max:1000'],
        ], ['commentaire.required_if' => __('Précisez le motif du refus.')]);

        [$reservation, $activite] = DB::transaction(function () use ($request, $data, $id) {
            $reservation = $this->reservation($id);
            abort_if($reservation->statut_reservation !== StatutReservation::EnAttente->value, 409, __('Cette demande a déjà été traitée.'));
            $activite = $reservation->id_activite === null ? null : $this->access->trouver((int) $reservation->id_activite);

            if ($data['statut'] === StatutReservation::Acceptee->value) {
                $espaces = $this->espacesDe($id);
                $indisponibles = $this->verrouillerEspaces($espaces)->filter(fn (object $e) => ! $e->disponibilite)->pluck('num_espace');
                abort_if($indisponibles->isNotEmpty(), 409, __('Espace indisponible : :espaces.', ['espaces' => $indisponibles->implode(', ')]));
                $this->exigerLibre(
                    substr((string) $reservation->date_reservation, 0, 10),
                    substr((string) $reservation->heure_debut, 0, 5),
                    substr((string) $reservation->heure_fin, 0, 5),
                    $espaces,
                    $id,
                );
            }

            $this->changer($request, $reservation, $activite, $data['statut'], $data['commentaire'] ?? null);

            return [$reservation, $activite];
        });

        $this->prevenir($request->user(), $reservation, $activite, $data['statut'], $data['commentaire'] ?? null);

        return response()->json(['message' => $data['statut'] === StatutReservation::Acceptee->value
            ? __('Réservation acceptée.')
            : __('Réservation refusée.')]);
    }

    public function annuler(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $motif = $request->validate(['commentaire' => ['nullable', 'string', 'max:1000']])['commentaire'] ?? null;

        [$reservation, $activite] = DB::transaction(function () use ($request, $user, $id, $motif) {
            $reservation = $this->reservation($id);
            $activite = $reservation->id_activite === null ? null : $this->access->trouver((int) $reservation->id_activite);
            $clubs = DB::table('effectuer')->where('id_reservation', $id)->pluck('id_club')->map(fn ($c) => (int) $c)->all();
            $staff = $this->access->isStaff($user);
            abort_unless($staff || ($activite !== null && $this->access->estOrganisateur($user, $activite, $clubs)), 403);

            if ($staff && blank($motif)) {
                throw ValidationException::withMessages(['commentaire' => __('Précisez le motif de l’annulation.')]);
            }
            abort_unless(in_array($reservation->statut_reservation, [StatutReservation::EnAttente->value, StatutReservation::Acceptee->value], true)
                && substr((string) $reservation->date_reservation, 0, 10) >= today()->toDateString(), 409, __('Cette réservation ne peut plus être annulée.'));

            $this->changer($request, $reservation, $activite, StatutReservation::Annulee->value, $motif);

            return [$reservation, $activite];
        });

        $this->prevenir($user, $reservation, $activite, StatutReservation::Annulee->value, $motif);

        return response()->json(['message' => __('Réservation annulée.')]);
    }

    private function reservation(int $id): object
    {
        $reservation = DB::table('reservation')->where('id_reservation', $id)->lockForUpdate()->first();
        abort_if($reservation === null, 404, __('Réservation introuvable.'));

        return $reservation;
    }

    /**
     * @return list<string>
     */
    private function espacesDe(int $id): array
    {
        return DB::table('porter_sur')->where('id_reservation', $id)->pluck('num_espace')->all();
    }

    /**
     * @param  list<string>  $espaces
     */
    private function verrouillerEspaces(array $espaces)
    {
        return DB::table('espace')->whereIn('num_espace', $espaces)->orderBy('num_espace')->lockForUpdate()->get();
    }

    /**
     * @param  list<string>  $espaces
     */
    private function exigerLibre(string $date, string $debut, string $fin, array $espaces, ?int $sauf = null): void
    {
        $occupes = $this->reservations
            ->chevauchements($date, $debut, $fin, $espaces, [StatutReservation::Acceptee], $sauf)
            ->distinct()
            ->pluck('ps.num_espace');
        abort_if($occupes->isNotEmpty(), 409, __('Déjà réservé sur ce créneau : :espaces.', ['espaces' => $occupes->sort()->implode(', ')]));
    }

    private function changer(Request $request, object $reservation, ?object $activite, string $statut, ?string $motif): void
    {
        $changement = ['statut_reservation' => $statut];
        if ($this->access->isStaff($request->user())) {
            $changement['id_utilisateur'] = DbSchema::acteur('reservation', $request->user()->getKey());
        }

        DB::table('reservation')->where('id_reservation', $reservation->id_reservation)->update($changement);
        $this->tracer($request, 'reservation.'.$statut, (int) $reservation->id_reservation, $activite, $motif === null ? [] : ['reason' => $motif]);
    }

    private function prevenir(User $auteur, object $reservation, ?object $activite, string $statut, ?string $motif): void
    {
        if ($activite === null) {
            return;
        }

        $details = [
            'nom' => $activite->nom,
            'espaces' => implode(', ', $this->espacesDe((int) $reservation->id_reservation)),
            'date' => date('d/m/Y', strtotime((string) $reservation->date_reservation)),
            'debut' => substr((string) $reservation->heure_debut, 0, 5),
            'fin' => substr((string) $reservation->heure_fin, 0, 5),
        ];

        $this->messages->notifyUsers(
            sender: $auteur,
            recipients: $this->access->organisateurs($activite)->reject(fn (User $u) => $u->is($auteur)),
            audienceType: 'reservation',
            audienceTarget: (string) $reservation->id_reservation,
            audienceLabel: fn () => ($activite->id_ade ?? null) !== null ? __('Bureau de l’ADE') : __('Présidence des clubs organisateurs'),
            category: 'officiel',
            subject: fn () => match ($statut) {
                StatutReservation::Acceptee->value => __('Salle accordée — :nom', $details),
                StatutReservation::Refusee->value => __('Salle refusée — :nom', $details),
                default => __('Réservation annulée — :nom', $details),
            },
            body: fn () => __('Réservation de :espaces le :date, de :debut à :fin, pour « :nom ».', $details)
                .($motif === null ? '' : "\n\n".__('Motif : :motif', ['motif' => $motif])),
            senderName: 'Service de la Vie Estudiantine — ENSET',
        );
    }

    /**
     * @param  array<int, string>  $presides
     * @param  array{id: int, annee: string, president: bool}|null  $ade
     * @return list<array<string, mixed>>
     */
    private function activitesReservables(User $user, array $presides, ?array $ade): array
    {
        $adeId = $ade !== null && $ade['president'] ? $ade['id'] : null;
        if ($presides === [] && $adeId === null) {
            return [];
        }

        $blocages = $this->access->blocagesParClub($user, array_keys($presides), SanctionCapability::BookRoom);
        $blocageAde = $adeId === null ? null : $this->access->blocageCompte($user, SanctionCapability::BookRoom);

        $lignes = DB::table('activite as a')
            ->leftJoin('proposer as p', 'p.id_activite', '=', 'a.id_activite')
            ->whereIn('a.statut', [StatutActivite::EnAttente->value, StatutActivite::Validee->value])
            ->whereDate('a.date_activite', '>=', today())
            ->where(fn (Builder $q) => $q
                ->whereIn('p.id_club', array_keys($presides))
                ->when($adeId !== null, fn (Builder $q) => $q->orWhere(fn (Builder $s) => $s->whereNull('p.id_club')->where('a.id_ade', $adeId))))
            ->orderBy('a.date_activite')
            ->get(['a.id_activite as id', 'a.nom', 'a.date_activite', 'a.heure_debut', 'a.heure_fin', 'p.id_club']);

        return $lignes->unique('id')->map(fn (object $a) => [
            'id' => (int) $a->id,
            'nom' => $a->nom,
            'date' => substr((string) $a->date_activite, 0, 10),
            'heure_debut' => substr((string) $a->heure_debut, 0, 5),
            'heure_fin' => substr((string) $a->heure_fin, 0, 5),
            'organisateur' => $a->id_club === null ? 'ADE' : $presides[(int) $a->id_club],
            'blocage' => $a->id_club === null ? $blocageAde : $blocages[(int) $a->id_club],
        ])->values()->all();
    }

    /**
     * @return list<int>
     */
    private function conflits($enAttente, $espaces): array
    {
        if ($enAttente->isEmpty()) {
            return [];
        }

        $acceptees = DB::table('reservation as r')
            ->join('porter_sur as ps', 'ps.id_reservation', '=', 'r.id_reservation')
            ->where('r.statut_reservation', StatutReservation::Acceptee->value)
            ->whereIn('r.date_reservation', $enAttente->pluck('date_reservation')->unique())
            ->get(['r.date_reservation', 'r.heure_debut', 'r.heure_fin', 'ps.num_espace']);

        return $enAttente->filter(fn (object $r) => $acceptees->contains(
            fn (object $a) => $a->date_reservation === $r->date_reservation
                && $a->heure_debut < $r->heure_fin
                && $a->heure_fin > $r->heure_debut
                && $espaces->get($r->id_reservation, collect())->contains('num_espace', $a->num_espace),
        ))->pluck('id_reservation')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function tracer(Request $request, string $action, int $id, ?object $activite, array $metadata): void
    {
        $this->audit->record(
            actor: $request->user(),
            action: $action,
            targetType: 'reservation',
            targetId: (string) $id,
            targetLabel: $activite->nom ?? "#{$id}",
            metadata: $metadata,
            request: $request,
        );
    }
}
