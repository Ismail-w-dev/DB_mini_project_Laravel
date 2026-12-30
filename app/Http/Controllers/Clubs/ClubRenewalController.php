<?php

namespace App\Http\Controllers\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\User;
use App\Services\Administration\AuditService;
use App\Services\Administration\CommunicationService;
use App\Services\Clubs\ArchivageClubs;
use App\Services\Clubs\ClubAccess;
use App\Services\Clubs\MandatsEtudiant;
use App\Services\Clubs\Renouvellement;
use App\Services\Clubs\Succession;
use App\Services\Clubs\TrombinoscopeValidator;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Niveaux;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ClubRenewalController extends ClubBaseController
{
    private const HEURES_ENTRE_RELANCES = 24;

    public function __construct(
        ClubAccess $access,
        AuditService $audit,
        private Succession $succession,
        private Renouvellement $renouvellement,
        private CommunicationService $communications,
    ) {
        parent::__construct($access, $audit);
    }

    public function index(Request $request, ArchivageClubs $archivage): JsonResponse
    {
        $this->exigerAdministration($request);
        $archivage->passerSiBesoin();

        $annee = AnneeUniversitaire::current();
        $clubs = DB::table('club as c')
            ->leftJoin('club_suivis as s', 's.club_id', '=', 'c.id_club')
            ->leftJoin('users as u', 'u.id_utilisateur', '=', 'c.id_utilisateur')
            ->orderBy('c.nom')
            ->get(['c.id_club', 'c.nom', 'c.categorie', 's.echeance', 's.relance_le', 's.appel_le', 's.vide_depuis', 's.archive_le', 'u.prenom', 'u.nom as parrain_nom']);
        $ids = $clubs->pluck('id_club')->map(static fn ($id): int => (int) $id)->all();

        $ouverts = DB::table('bureau')->where('statut_mandat', 'actif')->orderBy('id_bureau')->get()
            ->filter(static fn (object $b): bool => MandatsEtudiant::estOuvert($b))
            ->keyBy('id_club');
        $sieges = DB::table('appartenir')->whereIn('id_bureau', $ouverts->pluck('id_bureau'))->groupBy('id_bureau')->selectRaw('id_bureau, count(*) as total')->pluck('total', 'id_bureau');
        $demandes = DbSchema::hasTable('club_bureau_requests')
            ? DB::table('club_bureau_requests')->whereIn('id', DB::table('club_bureau_requests')->groupBy('club_id')->selectRaw('max(id)'))->get(['club_id', 'statut', 'created_at'])->keyBy('club_id')
            : collect();
        $enCharge = $this->succession->enCharge($ids);
        $volontaires = $this->succession->roles($ids, [Succession::VOLONTAIRE]);

        return response()->json([
            'annee' => $annee->label(),
            'echeance_proposee' => today()->addDays(Renouvellement::JOURS_ECHEANCE)->toDateString(),
            'mois_avant_archivage' => ArchivageClubs::MOIS,
            'clubs' => $clubs->map(function (object $club) use ($annee, $ouverts, $sieges, $demandes, $enCharge, $volontaires): array {
                $id = (int) $club->id_club;
                $bureau = $ouverts->get($id);
                $courant = $bureau !== null && AnneeUniversitaire::current(CarbonImmutable::parse($bureau->date_debut_mandat))->debut === $annee->debut;
                $membres = $bureau === null ? 0 : (int) ($sieges->get($bureau->id_bureau) ?? 0);
                $demande = $demandes->get($id);
                $personne = $enCharge[$id] ?? null;

                return [
                    'id' => $id,
                    'nom' => $club->nom,
                    'categorie' => $club->categorie,
                    'parrain' => trim($club->prenom.' '.$club->parrain_nom) ?: null,
                    'etat' => $this->etat($club, $bureau !== null, $courant, $membres, $demande, $personne),
                    'mandat_ouvert' => $bureau !== null,
                    'mandat_courant' => $courant,
                    'membres' => $membres,
                    'responsable' => $personne === null ? null : ['id' => $personne['user_id'], 'nom' => $personne['nom'], 'type' => $personne['type'], 'libelle' => Succession::libelle($personne['type'])],
                    'volontaires' => $volontaires->get($id, collect())->count(),
                    'echeance' => $club->echeance === null ? null : substr((string) $club->echeance, 0, 10),
                    'relance_le' => $club->relance_le === null ? null : CarbonImmutable::parse($club->relance_le)->toIso8601String(),
                    'archivage_le' => $club->vide_depuis === null || $club->archive_le !== null ? null : CarbonImmutable::parse($club->vide_depuis)->addMonthsNoOverflow(ArchivageClubs::MOIS)->toDateString(),
                    'archive_le' => $club->archive_le === null ? null : CarbonImmutable::parse($club->archive_le)->toDateString(),
                ];
            }),
        ]);
    }

    public function close(Request $request): JsonResponse
    {
        $clubs = $this->selection($request);

        $clos = DB::transaction(function () use ($request, $clubs): int {
            $total = 0;
            foreach ($this->verrouiller($clubs) as $club) {
                if ($this->renouvellement->cloturer((int) $club->id_club) > 0) {
                    $this->record($request, 'club.mandate_closed', $club, ['groupe' => true]);
                    $total++;
                }
            }

            return $total;
        });

        return response()->json([
            'message' => $clos === 0
                ? __('Aucun mandat à clôturer.')
                : __('Mandats clôturés : :total. Les anciens bureaux restent dans l’historique.', ['total' => $clos]),
            'total' => $clos,
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        $echeance = $this->echeance($request);
        $clubs = $this->selection($request);

        $resultat = DB::transaction(function () use ($request, $clubs, $echeance): array {
            $ouverts = collect();
            foreach ($this->verrouiller($clubs) as $club) {
                if ($this->succession->mandatCourant((int) $club->id_club) !== null) {
                    continue;
                }
                $this->renouvellement->ouvrir((int) $club->id_club);
                $this->record($request, 'club.mandate_opened', $club, ['annee' => AnneeUniversitaire::current()->label(), 'groupe' => true]);
                $ouverts->push($club);
            }
            $envoi = $this->renouvellement->prevenir($request->user(), $ouverts, $echeance);
            $appels = $this->renouvellement->appeler($request->user(), $this->renouvellement->aAppeler($envoi['orphelins']));

            return ['ouverts' => $ouverts->count(), 'prevenus' => $envoi['prevenus'], 'appels' => $appels, 'sans_responsable' => $envoi['sans_responsable']];
        });

        return response()->json([
            'message' => __('Mandats ouverts : :ouverts. Responsables prévenus : :prevenus. Appels aux étudiants : :appels.', [
                'ouverts' => $resultat['ouverts'], 'prevenus' => count($resultat['prevenus']), 'appels' => count($resultat['appels']),
            ]),
            ...$resultat,
        ]);
    }

    public function remind(Request $request): JsonResponse
    {
        $echeance = $this->echeance($request);
        $clubs = $this->selection($request)->filter(fn (object $club): bool => $this->attendu((int) $club->id_club))->values();
        $recents = DB::table('club_suivis')->where('relance_le', '>', now()->subHours(self::HEURES_ENTRE_RELANCES))->pluck('club_id')->map(static fn ($id): int => (int) $id);
        $aRelancer = $clubs->reject(static fn (object $club): bool => $recents->contains((int) $club->id_club))->values();

        $envoi = $this->renouvellement->prevenir($request->user(), $aRelancer, $echeance);
        $appels = $this->renouvellement->appeler($request->user(), $envoi['orphelins']);
        foreach ($aRelancer as $club) {
            $this->record($request, 'club.bureau_reminder', $club);
        }

        return response()->json([
            'message' => $envoi['prevenus'] === [] && $appels === []
                ? __('Aucun rappel envoyé : ces clubs ont déjà été prévenus récemment ou n’attendent pas de bureau.')
                : __('Rappels envoyés : :rappels. Appels aux étudiants : :appels.', ['rappels' => count($envoi['prevenus']), 'appels' => count($appels)]),
            'prevenus' => $envoi['prevenus'],
            'appels' => $appels,
        ]);
    }

    public function restore(Request $request, int $club): JsonResponse
    {
        $this->exigerAdministration($request);
        $row = $this->club($request->user(), $club);
        abort_unless($this->archive($row), 409, __('Ce club n’est pas archivé.'));

        $this->renouvellement->marquer($club, ['archive_le' => null, 'vide_depuis' => null]);
        $this->record($request, 'club.restored', $row);

        return response()->json(['message' => __('Club restauré.')]);
    }

    public function volunteer(Request $request, int $club): JsonResponse
    {
        $this->exigerModule();
        $user = $request->user();
        abort_unless($user->role === User::ROLE_ETUDIANT, 403, __('Seul un étudiant peut se proposer.'));
        $data = $request->validate(['message' => ['nullable', 'string', 'max:500']]);
        $row = $this->access->ouverts(DB::table('club as c'))->where('c.id_club', $club)->first(['c.*']);
        abort_if($row === null, 404, __('Club introuvable.'));

        if (! $this->cherche($club)) {
            throw ValidationException::withMessages(['club' => __('Ce club ne cherche pas de nouvelle équipe.')]);
        }
        if (! Niveaux::eligibleForBureau(DB::table('etudiant')->where('id_utilisateur', $user->getKey())->value('niveau'))) {
            throw ValidationException::withMessages(['club' => __('Les étudiants de dernière année ne peuvent pas rejoindre le bureau d’un club.')]);
        }
        $autre = app(TrombinoscopeValidator::class)->activeBureauClubFor($user->getKey());
        if ($autre !== null) {
            throw ValidationException::withMessages(['club' => __('Vous siégez déjà au bureau du club :club.', ['club' => $autre])]);
        }

        $this->succession->attribuer($club, $user->getKey(), Succession::VOLONTAIRE, Str::squish((string) ($data['message'] ?? '')) ?: null);

        return response()->json(['message' => __('Votre candidature est envoyée à l’administration.')], 201);
    }

    public function withdraw(Request $request, int $club): JsonResponse
    {
        $this->exigerModule();
        DB::table('club_roles')->where('club_id', $club)->where('user_id', $request->user()->getKey())->where('role', Succession::VOLONTAIRE)->delete();

        return response()->json(['message' => __('Votre candidature est retirée.')]);
    }

    public function appoint(Request $request, int $club): JsonResponse
    {
        $this->exigerModule();
        $data = $request->validate(['id_utilisateur' => ['required', 'uuid']]);

        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $club, $data) {
            $volontaire = $this->succession->roles([$club], [Succession::VOLONTAIRE])->get($club, collect())->firstWhere('id_utilisateur', $data['id_utilisateur']);
            if ($volontaire === null) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Choisissez un étudiant qui s’est proposé.')]);
            }
            if (isset($this->succession->enCharge([$club])[$club]) || $this->bureauOccupe($club)) {
                throw ValidationException::withMessages(['id_utilisateur' => __('Ce club a déjà un responsable.')]);
            }

            DB::table('club_roles')->where('club_id', $club)->where('user_id', $data['id_utilisateur'])->delete();
            $this->succession->attribuer($club, $data['id_utilisateur'], Succession::RESPONSABLE);
            if ($this->succession->mandatCourant($club) === null) {
                $this->renouvellement->ouvrir($club);
            }
            $this->renouvellement->prevenir($request->user(), collect([$row]));
            $this->record($request, 'club.lead_appointed', $row, ['member' => $data['id_utilisateur']]);

            return response()->json(['message' => __(':nom est responsable du club jusqu’à la validation du nouveau bureau.', ['nom' => trim($volontaire->prenom.' '.$volontaire->nom)])]);
        });
    }

    public function retire(Request $request, int $club, string $member): JsonResponse
    {
        $this->exigerModule();

        return $this->change($request, $club, 'manage_bureau', function (object $row) use ($request, $club, $member) {
            $personne = $this->succession->enCharge([$club])[$club] ?? null;
            $enCharge = $personne !== null && $personne['user_id'] === $member;
            $consultant = DB::table('club_roles')->where('club_id', $club)->where('user_id', $member)->where('role', Succession::CONSULTANT)->exists();
            abort_unless($enCharge || $consultant, 404, __('Cette personne n’a pas de rôle à retirer dans ce club.'));

            $type = $enCharge ? $personne['type'] : Succession::CONSULTANT;
            DB::table('club_roles')->where('club_id', $club)->where('user_id', $member)->delete();
            $this->succession->attribuer($club, $member, Succession::RETIRE);
            $this->record($request, 'club.role_retired', $row, ['member' => $member, 'role' => $type]);

            $user = User::query()->whereKey($member)->first();
            if ($user !== null) {
                $this->communications->notifyUsers(
                    sender: $request->user(),
                    recipients: collect([$user]),
                    audienceType: 'user',
                    audienceTarget: $member,
                    audienceLabel: trim($user->prenom.' '.$user->nom),
                    category: 'officiel',
                    subject: static fn (): string => __('Votre rôle dans le club :club est retiré', ['club' => $row->nom]),
                    body: static fn (): string => __('L’administration a retiré votre rôle « :role » dans le club « :club ».', ['role' => __(Succession::libelle($type)), 'club' => $row->nom]),
                );
            }
            if ($enCharge && $this->attendu($club)) {
                $envoi = $this->renouvellement->prevenir($request->user(), collect([$row]));
                $this->renouvellement->appeler($request->user(), $envoi['orphelins']);
            }

            return response()->json(['message' => __('Rôle retiré.')]);
        });
    }

    private function etat(object $club, bool $ouvert, bool $courant, int $membres, ?object $demande, ?array $personne): string
    {
        return match (true) {
            $club->archive_le !== null => 'archive',
            $ouvert && ! $courant => 'a_cloturer',
            $membres > 0 => 'en_fonction',
            $courant && $demande?->statut === ClubBureauRequest::STATUS_PENDING => 'recu',
            $personne === null => 'sans_responsable',
            ! $courant => 'a_ouvrir',
            $demande?->statut === ClubBureauRequest::STATUS_REJECTED => 'refuse',
            default => 'en_attente',
        };
    }

    private function cherche(int $club): bool
    {
        return $this->renouvellement->suivi($club)?->appel_le !== null
            && ! $this->bureauOccupe($club)
            && ! isset($this->succession->enCharge([$club])[$club]);
    }

    private function bureauOccupe(int $club): bool
    {
        return $this->access->currentBureau(DB::table('bureau as b'))
            ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
            ->where('b.id_club', $club)
            ->exists();
    }

    private function attendu(int $club): bool
    {
        return $this->succession->mandatCourant($club) !== null
            && ! $this->bureauOccupe($club)
            && ! (DbSchema::hasTable('club_bureau_requests') && DB::table('club_bureau_requests')->where('club_id', $club)->where('statut', ClubBureauRequest::STATUS_PENDING)->exists());
    }

    private function echeance(Request $request): ?string
    {
        return $request->validate(['echeance' => ['nullable', 'date_format:Y-m-d', 'after:today', 'before:+3 months']])['echeance'] ?? null;
    }

    /**
     * @return Collection<int, object>
     */
    private function selection(Request $request): Collection
    {
        $this->exigerAdministration($request);
        $data = $request->validate([
            'tous' => ['nullable', 'boolean'],
            'clubs' => ['required_without:tous', 'array', 'max:500'],
            'clubs.*' => ['integer', 'distinct'],
        ]);

        $clubs = $this->access->ouverts(DB::table('club as c'))
            ->when(! ($data['tous'] ?? false), fn ($q) => $q->whereIn('c.id_club', $data['clubs'] ?? []))
            ->orderBy('c.nom')
            ->get(['c.*']);
        if ($clubs->isEmpty()) {
            throw ValidationException::withMessages(['clubs' => __('Choisissez au moins un club.')]);
        }

        return $clubs;
    }

    /**
     * @param  Collection<int, object>  $clubs
     * @return Collection<int, object>
     */
    private function verrouiller(Collection $clubs): Collection
    {
        DB::table('club')->whereIn('id_club', $clubs->pluck('id_club'))->orderBy('id_club')->lockForUpdate()->get(['id_club']);

        return $clubs;
    }

    private function exigerAdministration(Request $request): void
    {
        abort_unless(AdminRoles::canManageClubs($request->user()), 403, __('Seuls le directeur et la direction adjointe de la vie étudiante peuvent renouveler les bureaux.'));
        $this->exigerModule();
    }

    private function exigerModule(): void
    {
        abort_unless(Succession::active(), 503, __('Le renouvellement des bureaux n’est pas encore activé.'));
    }
}
