<?php

namespace App\Http\Controllers\Clubs;

use App\Enums\StatutActivite;
use App\Models\ClubBureauRequest;
use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
use App\Services\Administration\AuditService;
use App\Services\Clubs\ArchivageClubs;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\MandatsEtudiant;
use App\Services\Clubs\Renouvellement;
use App\Services\Clubs\Succession;
use App\Services\Clubs\TrombinoscopeValidator;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use App\Support\Niveaux;
use App\Support\Photos;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClubController extends ClubBaseController
{
    public function __construct(
        ClubAccess $access,
        AuditService $audit,
        private Succession $succession,
        private Renouvellement $renouvellement,
    ) {
        parent::__construct($access, $audit);
    }

    public function index(Request $request, ArchivageClubs $archivage): JsonResponse
    {
        $user = $request->user();
        $archivage->passerSiBesoin();

        $mine = $this->access->visibleTo(DB::table('club as c'), $user)->pluck('c.id_club')->flip();
        $clubRows = DB::table('club as c')
            ->when($user->role !== User::ROLE_ETUDIANT, fn (Builder $q) => $this->access->visibleTo($q, $user), fn (Builder $q) => $this->access->ouverts($q))
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'c.id_utilisateur')
            ->orderBy('c.nom')
            ->select(['c.id_club as id', 'c.nom', 'c.categorie', 'u.prenom', 'u.nom as parrain_nom'])
            ->get();

        $clubIds = $clubRows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $membresByClub = $clubIds === []
            ? collect()
            : DB::table('adherer')
                ->whereIn('id_club', $clubIds)
                ->groupBy('id_club')
                ->selectRaw('id_club, count(*) as total')
                ->pluck('total', 'id_club');

        $pendingBureauByClub = $clubIds === [] || ! DbSchema::hasTable('club_bureau_requests')
            ? collect()
            : DB::table('club_bureau_requests')
                ->whereIn('club_id', $clubIds)
                ->where('statut', ClubBureauRequest::STATUS_PENDING)
                ->groupBy('club_id')
                ->selectRaw('club_id, count(*) as total')
                ->pluck('total', 'club_id');

        $suivis = Succession::active()
            ? DB::table('club_suivis')->where(fn (Builder $q) => $q->whereNotNull('appel_le')->orWhereNotNull('archive_le'))->get(['club_id', 'archive_le'])->keyBy('club_id')
            : collect();
        $enCharge = $this->succession->enCharge(array_values(array_intersect($clubIds, $suivis->keys()->map(fn ($id) => (int) $id)->all())));

        $clubs = $clubRows->map(fn ($club) => [
            'archive' => $suivis->get($club->id)?->archive_le !== null,
            'cherche_equipe' => $suivis->has($club->id) && $suivis->get($club->id)->archive_le === null && ! isset($enCharge[(int) $club->id]),
            'id' => (int) $club->id,
            'nom' => $club->nom,
            'categorie' => $club->categorie,
            'parrain' => trim(($club->prenom ?? '').' '.($club->parrain_nom ?? '')) ?: null,
            'membres' => (int) ($membresByClub->get((int) $club->id) ?? 0),
            'est_membre' => $mine->has($club->id),
            'pending_bureau_requests' => (int) ($pendingBureauByClub->get((int) $club->id) ?? 0),
        ]);

        return response()->json([
            'data' => $clubs,
            'can_create' => $this->access->canCreate($user),
            // Only administration chooses a sponsor, so only they receive the list.
            'sponsors' => $user->isAdministration() ? $this->sponsors() : null,
        ]);
    }

    public function show(Request $request, int $club): JsonResponse
    {
        $user = $request->user();
        $inside = $this->access->visibleTo(DB::table('club as c'), $user)->where('c.id_club', $club)->exists();
        $row = $inside || $user->role !== User::ROLE_ETUDIANT
            ? $this->club($user, $club)
            : $this->access->ouverts(DB::table('club as c'))->where('c.id_club', $club)->first(['c.*']);
        abort_if($row === null, 404, __('Club introuvable.'));
        $abilities = $this->access->abilities($user, $row);
        $current = AnneeUniversitaire::current();

        $sponsor = $row->id_utilisateur === null
            ? null
            : DB::table('users as u')
                ->leftJoin('marrain_parrain as m', 'm.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('u.id_utilisateur', $row->id_utilisateur)
                ->first(['u.id_utilisateur as id', 'u.prenom', 'u.nom', ...($inside ? ['u.email'] : []), 'm.departement']);

        $memberCols = ['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.niveau', 'ad.date_adhesion'];
        if ($abilities['manage_members']) {
            $memberCols[] = 'u.email';
            $memberCols[] = 'e.apogee';
        }

        $memberRows = DB::table('adherer as ad')
            ->join('users as u', 'u.id_utilisateur', '=', 'ad.id_utilisateur')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->where('ad.id_club', $club)
            ->when(! $inside, fn (Builder $q) => $q->whereRaw('1 = 0'))
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->get($memberCols);

        $memberIds = $memberRows->pluck('id')->all();
        $suspendedIds = $memberIds === []
            ? []
            : UserSanction::active()
                ->where('type', UserSanction::TYPE_SUSPENSION)
                ->whereIn('user_id', $memberIds)
                ->pluck('user_id')
                ->all();
        $suspendedSet = array_flip($suspendedIds);

        $otherBureaux = $memberIds === []
            ? collect()
            : $this->access->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->join('club as c', 'c.id_club', '=', 'b.id_club')
                ->where('b.id_club', '!=', $club)
                ->whereIn('ap.id_utilisateur', $memberIds)
                ->pluck('c.nom', 'ap.id_utilisateur');

        $membres = $memberRows->map(function (object $member) use ($suspendedSet, $otherBureaux, $abilities) {
            $reason = null;
            $otherClub = $otherBureaux->get($member->id);

            if (isset($suspendedSet[$member->id])) {
                $reason = __('Compte suspendu');
            } elseif (Niveaux::isFinalYear($member->niveau)) {
                $reason = __('Dernière année — non éligible');
            } elseif (! Niveaux::eligibleForBureau($member->niveau)) {
                $reason = __('Niveau non renseigné');
            } elseif ($otherClub !== null) {
                $reason = __('Déjà au bureau de :club', ['club' => $otherClub]);
            }

            $item = [
                'id' => $member->id,
                'prenom' => $member->prenom,
                'nom' => $member->nom,
                'niveau' => $member->niveau,
                'date_adhesion' => $member->date_adhesion,
                'eligible_bureau' => $reason === null,
                'eligible_president' => $reason === null && Niveaux::eligibleForPresident($member->niveau),
                'ineligible_reason' => $reason,
                'other_bureau_club' => $otherClub,
            ];

            if ($abilities['manage_members']) {
                $item['email'] = $member->email;
                $item['apogee'] = $member->apogee;
            }

            return $item;
        });

        $bureaux = DB::table('bureau')->where('id_club', $club)->orderByDesc('date_debut_mandat')->orderByDesc('id_bureau')->get();
        $postes = $bureaux->isEmpty()
            ? collect()
            : DB::table('appartenir as ap')
                ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->whereIn('ap.id_bureau', $bureaux->pluck('id_bureau'))
                ->orderBy('u.nom')
                ->get(['ap.id_bureau', 'ap.fonction', 'u.id_utilisateur as id', 'u.prenom', 'u.nom', 'e.niveau'])
                ->groupBy('id_bureau');

        $bureauPhotos = Photos::urls($postes->flatten(1)->pluck('id'));

        $mandats = $bureaux->map(function ($bureau) use ($postes, $bureauPhotos, $current) {
            $annee = AnneeUniversitaire::current(CarbonImmutable::parse($bureau->date_debut_mandat));

            return [
                'id' => (int) $bureau->id_bureau,
                'annee' => $annee->label(),
                'debut' => substr((string) $bureau->date_debut_mandat, 0, 10),
                'fin' => $bureau->date_fin_mandat ? substr((string) $bureau->date_fin_mandat, 0, 10) : null,
                'actif' => MandatsEtudiant::estOuvert($bureau) && $annee->debut === $current->debut,
                'membres' => $postes->get($bureau->id_bureau, collect())
                    ->sortBy(fn ($poste) => $this->rank($poste->fonction))
                    ->map(fn ($poste) => [
                        'id' => $poste->id,
                        'prenom' => $poste->prenom,
                        'nom' => $poste->nom,
                        'fonction' => $poste->fonction,
                        'niveau' => $poste->niveau,
                        'photo' => $bureauPhotos[$poste->id] ?? null,
                    ])
                    ->values(),
            ];
        });

        $canSeeBureauRequests = $abilities['propose_bureau_change'] || $abilities['review_bureau_change'] || $this->access->isStaff($user) || $this->access->isSponsor($user, $row);
        $bureauRequests = $canSeeBureauRequests && DbSchema::hasTable('club_bureau_requests')
            ? $this->bureauRequests($club)
            : [];

        return response()->json([
            'club' => [
                'id' => (int) $row->id_club,
                'nom' => $row->nom,
                'categorie' => $row->categorie,
                'email_club' => $row->email_club,
                'date_creation' => $row->date_creation ? substr((string) $row->date_creation, 0, 10) : null,
            ],
            'parrain' => $sponsor,
            'est_membre' => $inside,
            'membres' => $membres,
            'membres_total' => DB::table('adherer')->where('id_club', $club)->count(),
            'membres_en_attente' => $abilities['manage_members'] && DbSchema::hasTable('club_pending_members')
                ? DB::table('club_pending_members')->where('club_id', $club)->count()
                : 0,
            'annonces' => $inside ? $this->announcements($club) : [],
            'activites' => $this->upcoming($club),
            'mandats' => $mandats,
            'bureau_requests' => $bureauRequests,
            ...$this->succession($user, $club, $abilities, $mandats->contains(fn (array $mandat): bool => $mandat['actif'] && $mandat['membres']->isNotEmpty())),
            'annee_courante' => $current->label(),
            'abilities' => $abilities,
            'sanctions' => $this->access->sanctions($club)->map(fn (ClubSanction $s) => [
                'type' => $s->type,
                'reason' => $s->reason,
                'expires_at' => $s->expires_at?->toIso8601String(),
            ])->values(),
            'sponsors' => $abilities['assign_sponsor'] ? $this->sponsors() : null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->canCreate($user), 403, __('Seule l’administration peut créer un club.'));

        $data = $this->validated($request);
        $sponsorId = $this->validatedSponsor($request);

        return DB::transaction(function () use ($request, $data, $sponsorId) {
            $this->assertUniqueName($data['nom']);

            $id = TableKey::insert('club', 'id_club', [...$data, 'logo' => null, 'id_utilisateur' => $sponsorId]);
            $this->record($request, 'club.created', (object) ['id_club' => $id, 'nom' => $data['nom']], ['sponsor' => $sponsorId]);

            return response()->json(['message' => __('Club créé.'), 'id' => $id], 201);
        });
    }

    public function update(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'edit', function (object $row) use ($request) {
            $data = $this->validated($request);
            $this->assertUniqueName($data['nom'], (int) $row->id_club);

            DB::table('club')->where('id_club', $row->id_club)->update($data);
            $this->record($request, 'club.updated', $row, $data);

            return response()->json(['message' => __('Club mis à jour.')]);
        });
    }

    public function assignSponsor(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'assign_sponsor', function (object $row) use ($request) {
            $sponsorId = $this->validatedSponsor($request);

            DB::table('club')->where('id_club', $row->id_club)->update(['id_utilisateur' => $sponsorId]);
            $this->record($request, 'club.sponsor_assigned', $row, ['from' => $row->id_utilisateur, 'to' => $sponsorId]);

            return response()->json(['message' => __('Marraine / parrain affecté.')]);
        });
    }

    /** Only a club without history of activities or bookings can be deleted. */
    public function destroy(Request $request, int $club): JsonResponse
    {
        return $this->change($request, $club, 'delete', function (object $row) use ($request) {
            $id = $row->id_club;
            if (DB::table('proposer')->where('id_club', $id)->exists() || DB::table('effectuer')->where('id_club', $id)->exists()) {
                throw ValidationException::withMessages([
                    'club' => __('Ce club a des activités ou des réservations : il ne peut pas être supprimé.'),
                ]);
            }

            DB::table('appartenir')->whereIn('id_bureau', DB::table('bureau')->where('id_club', $id)->select('id_bureau'))->delete();
            DB::table('bureau')->where('id_club', $id)->delete();
            DB::table('adherer')->where('id_club', $id)->delete();
            foreach (['club_pending_members', 'club_announcements', 'club_bureau_requests', 'club_roles', 'club_suivis'] as $table) {
                if (DbSchema::hasTable($table)) {
                    DB::table($table)->where('club_id', $id)->delete();
                }
            }
            DB::table('club')->where('id_club', $id)->delete();
            // The id may be given to a new club later: it must not inherit these measures.
            ClubSanction::active()->where('club_id', $id)->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id_utilisateur]);
            $this->record($request, 'club.deleted', $row);

            return response()->json(['message' => __('Club supprimé.')]);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $request->merge([
            'nom' => Str::squish((string) $request->input('nom')),
            'categorie' => Str::squish((string) $request->input('categorie')),
        ]);

        return $request->validate([
            'nom' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[\p{L}\p{M}\p{N} \'’&.\-]+$/u'],
            'categorie' => ['required', 'string', 'max:50', 'regex:/^[\p{L}\p{M} \'’\-]+$/u'],
            'email_club' => ['required', 'email', 'max:150'],
            'date_creation' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], attributes: ['nom' => __('nom du club'), 'categorie' => __('catégorie'), 'email_club' => __('e-mail du club'), 'date_creation' => __('date de création')]);
    }

    private function validatedSponsor(Request $request): string
    {
        $id = (string) $request->input('id_parrain');
        $valid = Str::isUuid($id) && DB::table('marrain_parrain as m')
            ->join('users as u', 'u.id_utilisateur', '=', 'm.id_utilisateur')
            ->where('u.role', User::ROLE_MARRAIN_PARRAIN)
            ->where('m.id_utilisateur', $id)
            ->exists();

        if (! $valid) {
            throw ValidationException::withMessages(['id_parrain' => __('Choisissez une marraine ou un parrain.')]);
        }

        return $id;
    }

    private function assertUniqueName(string $name, ?int $except = null): void
    {
        // Compared in PHP: the database's lower() does not fold accented capitals on every driver.
        $wanted = mb_strtolower($name);
        $taken = DB::table('club')
            ->when($except !== null, fn (Builder $q) => $q->where('id_club', '!=', $except))
            ->pluck('nom')
            ->contains(fn (string $existing) => mb_strtolower($existing) === $wanted);

        if ($taken) {
            throw ValidationException::withMessages(['nom' => __('Un club porte déjà ce nom.')]);
        }
    }

    /**
     * @param  array<string, bool>  $abilities
     * @return array<string, mixed>
     */
    private function succession(User $user, int $club, array $abilities, bool $bureauInstalle): array
    {
        $personne = $this->succession->enCharge([$club])[$club] ?? null;
        $roles = $this->succession->roles([$club], [Succession::CONSULTANT, Succession::VOLONTAIRE], avecNiveau: true)->get($club, collect());
        $suivi = $this->renouvellement->suivi($club);
        $volontaires = $roles->where('role', Succession::VOLONTAIRE);
        $moi = $user->getKey();
        $cherche = $suivi?->appel_le !== null && $personne === null && ! $bureauInstalle && $suivi?->archive_le === null;
        $voitResponsable = $personne !== null && ($abilities['manage_members'] || $personne['user_id'] === $moi);

        return [
            'responsable' => $voitResponsable ? [
                'id' => $personne['user_id'],
                'nom' => $personne['nom'],
                'type' => $personne['type'],
                'libelle' => Succession::libelle($personne['type']),
                'moi' => $personne['user_id'] === $moi,
            ] : null,
            'consultants' => $roles->where('role', Succession::CONSULTANT)->map(fn (object $r): array => [
                'id' => $r->id_utilisateur, 'prenom' => $r->prenom, 'nom' => $r->nom, 'niveau' => $r->niveau, 'moi' => $r->id_utilisateur === $moi,
            ])->values(),
            'volontaires' => $abilities['manage_bureau'] ? $volontaires->map(fn (object $r): array => [
                'id' => $r->id_utilisateur, 'prenom' => $r->prenom, 'nom' => $r->nom, 'niveau' => $r->niveau, 'message' => $r->message,
            ])->values() : [],
            'cherche_equipe' => $cherche,
            'candidature' => $volontaires->contains('id_utilisateur', $moi),
            'peut_se_proposer' => $cherche && $user->role === User::ROLE_ETUDIANT,
            'echeance' => $suivi?->echeance === null ? null : substr((string) $suivi->echeance, 0, 10),
            'archive_le' => $suivi?->archive_le === null ? null : CarbonImmutable::parse($suivi->archive_le)->toDateString(),
        ];
    }

    private function announcements(int $club): mixed
    {
        if (! DbSchema::hasTable('club_announcements')) {
            return [];
        }

        return DB::table('club_announcements as n')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'n.author_id')
            ->where('n.club_id', $club)
            ->where('n.created_at', '>=', AnneeUniversitaire::current()->start())
            ->orderByDesc('n.id')
            ->limit(20)
            ->get(['n.id', 'n.titre', 'n.contenu', 'n.created_at', 'u.prenom', 'u.nom']);
    }

    private function upcoming(int $club): mixed
    {
        if (! DbSchema::hasTable('activite') || ! DbSchema::hasTable('proposer')) {
            return [];
        }

        return DB::table('activite as a')
            ->join('proposer as p', 'p.id_activite', '=', 'a.id_activite')
            ->where('p.id_club', $club)
            ->where('a.statut', StatutActivite::Validee->value)
            ->whereDate('a.date_activite', '>=', today())
            ->orderBy('a.date_activite')->orderBy('a.heure_debut')
            ->limit(10)
            ->get(['a.id_activite as id', 'a.nom', 'a.date_activite as date', 'a.heure_debut', 'a.heure_fin', 'a.lieu']);
    }

    private function bureauRequests(int $club): array
    {
        $validator = app(TrombinoscopeValidator::class);

        return ClubBureauRequest::query()
            ->leger()
            ->with(['requester', 'decider'])
            ->where('club_id', $club)
            ->orderByRaw("case when statut = 'en_attente' then 0 else 1 end")
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->map(function (ClubBureauRequest $req) use ($club, $validator): array {
                $hydrated = $validator->hydrate($req->trombinoscope ?? [], photosUrl: "/api/clubs/{$club}/bureau-requests/{$req->id}/photos");

                return [
                    'id' => (int) $req->id,
                    'statut' => $req->statut,
                    'note' => $req->note,
                    'decision_motif' => $req->decision_motif,
                    'decided_at' => $req->decided_at?->toIso8601String(),
                    'decided_by' => $req->decider ? trim($req->decider->prenom.' '.$req->decider->nom) : null,
                    'requested_by' => $req->requester ? trim($req->requester->prenom.' '.$req->requester->nom) : null,
                    'created_at' => $req->created_at?->toIso8601String(),
                    'trombinoscope_pdf_url' => "/api/clubs/{$club}/bureau-requests/{$req->id}/trombinoscope-pdf",
                    'trombinoscope' => array_map(static fn (array $m): array => [
                        'user_id' => $m['user_id'],
                        'prenom' => $m['prenom'],
                        'nom' => $m['nom'],
                        'niveau' => $m['niveau'],
                        'apogee' => $m['apogee'],
                        'fonction' => $m['fonction'],
                        'photo' => $m['photo'],
                    ], $hydrated),
                ];
            })
            ->values()
            ->all();
    }

    private function sponsors(): mixed
    {
        return DB::table('marrain_parrain as m')
            ->join('users as u', 'u.id_utilisateur', '=', 'm.id_utilisateur')
            ->where('u.role', User::ROLE_MARRAIN_PARRAIN)
            ->orderBy('u.nom')->orderBy('u.prenom')
            ->get(['u.id_utilisateur as id', 'u.prenom', 'u.nom', 'm.departement']);
    }

    private function rank(?string $fonction): int
    {
        return Fonctions::rang($fonction);
    }
}
