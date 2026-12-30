<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Models\UserSanction;
use App\Services\Administration\CommunicationService;
use App\Support\AnneeUniversitaire;
use App\Support\Niveaux;
use App\Support\TableKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Renouvellement
{
    public const JOURS_ECHEANCE = 14;

    private const JOURS_ENTRE_APPELS = 7;

    public function __construct(
        private Succession $succession,
        private BureauRules $regles,
        private CommunicationService $communications,
    ) {}

    public function cloturer(int $clubId): int
    {
        $this->succession->purgerConsultantsExpires($clubId);

        return DB::table('bureau')->where('id_club', $clubId)->where('statut_mandat', 'actif')->update([
            'statut_mandat' => 'termine',
            'date_fin_mandat' => today()->toDateString(),
        ]);
    }

    /**
     * @return list<array{nom: string, niveau: ?string, fonction: string, lieu: string}>
     */
    public function ouvrir(int $clubId, bool $reprendre = false): array
    {
        $annee = AnneeUniversitaire::current();
        $bureaux = DB::table('bureau')->where('id_club', $clubId)->orderByDesc('id_bureau')->get();
        $anneeDe = static fn (object $b): AnneeUniversitaire => AnneeUniversitaire::current(CarbonImmutable::parse($b->date_debut_mandat));
        $decetteAnnee = $bureaux->filter(static fn (object $b): bool => $anneeDe($b)->debut === $annee->debut);

        if ($decetteAnnee->contains('statut_mandat', 'actif')) {
            throw ValidationException::withMessages(['mandat' => __('Le mandat :annee est déjà ouvert.', ['annee' => $annee->label()])]);
        }

        $dernier = $decetteAnnee->first();
        $aDesMembres = $dernier !== null && DB::table('appartenir')->where('id_bureau', $dernier->id_bureau)->exists();
        if ($aDesMembres && ! $reprendre && in_array(now()->month, [6, 7, 8], true)) {
            throw ValidationException::withMessages(['mandat' => __('Les nouveaux mandats s’ouvrent à partir du 1er septembre : le mandat :annee vient de se terminer.', ['annee' => $annee->label()])]);
        }

        foreach ($bureaux->where('statut_mandat', 'actif') as $ancien) {
            DB::table('bureau')->where('id_bureau', $ancien->id_bureau)->update([
                'statut_mandat' => 'termine',
                'date_fin_mandat' => $ancien->date_fin_mandat ?? $anneeDe($ancien)->end(),
            ]);
        }

        if ($dernier !== null && ($reprendre || ! $aDesMembres)) {
            DB::table('bureau')->where('id_bureau', $dernier->id_bureau)->update(['statut_mandat' => 'actif', 'date_fin_mandat' => null]);
            $retires = $this->regles->removeIneligible(bureauId: (int) $dernier->id_bureau);
            $this->reprendreAdhesions($clubId, (int) $dernier->id_bureau);

            return $retires;
        }

        TableKey::insert('bureau', 'id_bureau', [
            'date_debut_mandat' => $dernier === null ? $annee->start() : today()->toDateString(),
            'date_fin_mandat' => null,
            'statut_mandat' => 'actif',
            'id_club' => $clubId,
        ]);

        return [];
    }

    /**
     * @param  Collection<int, object>  $clubs
     * @return array{prevenus: list<string>, sans_responsable: list<string>, orphelins: Collection<int, object>}
     */
    public function prevenir(User $expediteur, Collection $clubs, ?string $echeance = null): array
    {
        $enCharge = $this->succession->enCharge($clubs->pluck('id_club')->map(static fn ($id): int => (int) $id)->all());
        $users = User::query()->whereIn('id_utilisateur', array_column($enCharge, 'user_id'))->get()->keyBy('id_utilisateur');
        $prevenus = [];
        $orphelins = collect();

        foreach ($clubs as $club) {
            $personne = $enCharge[(int) $club->id_club] ?? null;
            $user = $personne === null ? null : $users->get($personne['user_id']);
            if ($user === null) {
                $orphelins->push($club);

                continue;
            }

            $limite = CarbonImmutable::parse($echeance ?? $this->suivi((int) $club->id_club)?->echeance ?? today()->addDays(self::JOURS_ECHEANCE));
            $this->marquer((int) $club->id_club, ['echeance' => $limite->toDateString(), 'relance_le' => now()]);
            $this->communications->notifyUsers(
                sender: $expediteur,
                recipients: collect([$user]),
                audienceType: 'user',
                audienceTarget: $user->id_utilisateur,
                audienceLabel: $personne['nom'],
                category: 'important',
                subject: static fn (): string => __('Envoyez le trombinoscope du nouveau bureau — :club', ['club' => $club->nom]),
                body: static fn (): string => __("Le mandat :annee du club « :club » est ouvert. Vous en êtes responsable jusqu’à la validation du nouveau bureau (:role).\n\nRéunissez la nouvelle équipe et envoyez son trombinoscope avant le :date, depuis la page du club, bouton « Envoyer le nouveau bureau ».\n\nÀ vérifier avant l’envoi :\n- chaque membre a un compte activé et une photo\n- le président est en 2e année du cycle d’ingénieur\n- aucun membre n’est en dernière année ni déjà au bureau d’un autre club\n\nL’administration examinera la liste. Dès son accord, le nouveau bureau sera installé exactement comme vous l’avez envoyé.", [
                    'annee' => AnneeUniversitaire::current()->label(),
                    'club' => $club->nom,
                    'role' => __(Succession::libelle($personne['type'])),
                    'date' => $limite->format(__('d/m/Y')),
                ]),
            );
            $prevenus[] = (string) $club->nom;
        }

        return ['prevenus' => $prevenus, 'sans_responsable' => $orphelins->pluck('nom')->map(static fn ($nom): string => (string) $nom)->all(), 'orphelins' => $orphelins];
    }

    /**
     * @param  Collection<int, object>  $clubs
     * @return list<string>
     */
    public function appeler(User $expediteur, Collection $clubs): array
    {
        if ($clubs->isEmpty() || ! Succession::active()) {
            return [];
        }

        $recents = DB::table('club_suivis')
            ->whereIn('club_id', $clubs->pluck('id_club'))
            ->where('appel_le', '>', now()->subDays(self::JOURS_ENTRE_APPELS))
            ->pluck('club_id')
            ->map(static fn ($id): int => (int) $id);
        $clubs = $clubs->reject(static fn (object $club): bool => $recents->contains((int) $club->id_club))->values();
        if ($clubs->isEmpty()) {
            return [];
        }

        foreach ($clubs as $club) {
            $this->marquer((int) $club->id_club, ['appel_le' => now()]);
        }

        $noms = $clubs->pluck('nom')->map(static fn ($nom): string => (string) $nom)->all();
        $this->communications->notifyUsers(
            sender: $expediteur,
            recipients: $this->etudiantsEligibles(),
            audienceType: 'role',
            audienceTarget: User::ROLE_ETUDIANT,
            audienceLabel: static fn (): string => __('Étudiants éligibles à un bureau'),
            category: 'important',
            subject: static fn (): string => __('Des clubs cherchent une nouvelle équipe'),
            body: static fn (): string => __("Ces clubs n’ont plus de président ni de vice-président :\n:clubs\n\nVous voulez participer à la gestion de l’un d’eux ? Ouvrez sa page dans « Clubs » et cliquez sur « Je me propose ». L’administration choisira la personne qui réunira le nouveau bureau.\n\nUn club qui reste vide plus de 3 mois est archivé.", [
                'clubs' => '- '.implode("\n- ", $noms),
            ]),
            email: false,
        );

        return $noms;
    }

    /**
     * @param  Collection<int, object>  $clubs
     * @return Collection<int, object>
     */
    public function aAppeler(Collection $clubs): Collection
    {
        $dejaDiriges = DB::table('bureau as b')
            ->whereIn('b.id_club', $clubs->pluck('id_club'))
            ->whereExists(static fn ($q) => $q->from('appartenir as x')->whereColumn('x.id_bureau', 'b.id_bureau'))
            ->pluck('b.id_club')
            ->map(static fn ($id): int => (int) $id);

        return $clubs->filter(static fn (object $club): bool => $dejaDiriges->contains((int) $club->id_club))->values();
    }

    public function suivi(int $clubId): ?object
    {
        return Succession::active() ? DB::table('club_suivis')->where('club_id', $clubId)->first() : null;
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    public function marquer(int $clubId, array $valeurs): void
    {
        if (Succession::active()) {
            DB::table('club_suivis')->updateOrInsert(['club_id' => $clubId], $valeurs);
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function etudiantsEligibles(): Collection
    {
        return User::query()
            ->where('role', User::ROLE_ETUDIANT)
            ->whereNotNull('email_verified_at')
            ->whereIn('id_utilisateur', DB::table('etudiant')->whereIn('niveau', Niveaux::eligibleLevels())->select('id_utilisateur'))
            ->whereNotIn('id_utilisateur', UserSanction::active()->where('type', UserSanction::TYPE_SUSPENSION)->select('user_id'))
            ->get();
    }

    private function reprendreAdhesions(int $clubId, int $bureauId): void
    {
        $aujourdhui = today()->toDateString();
        $lignes = DB::table('appartenir as ap')
            ->where('ap.id_bureau', $bureauId)
            ->whereNotExists(static fn ($q) => $q->from('adherer as ad')
                ->whereColumn('ad.id_utilisateur', 'ap.id_utilisateur')
                ->where('ad.id_club', $clubId))
            ->pluck('ap.id_utilisateur')
            ->map(static fn (string $id): array => ['id_club' => $clubId, 'id_utilisateur' => $id, 'date_adhesion' => $aujourdhui])
            ->all();

        if ($lignes !== []) {
            DB::table('adherer')->insert($lignes);
        }
    }
}
