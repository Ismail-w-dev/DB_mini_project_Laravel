<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Succession
{
    public const SORTANT = 'sortant';

    public const INTERIM = 'interim';

    public const RESPONSABLE = 'responsable';

    public const CONSULTANT = 'consultant';

    public const VOLONTAIRE = 'volontaire';

    public const RETIRE = 'retire';

    private const LIBELLES = [
        self::SORTANT => 'Président sortant',
        self::INTERIM => 'Président par intérim',
        self::RESPONSABLE => 'Responsable provisoire',
        self::CONSULTANT => 'Consultant',
    ];

    public static function libelle(string $type): string
    {
        return self::LIBELLES[$type] ?? $type;
    }

    public static function active(): bool
    {
        return DbSchema::hasTable('club_roles') && DbSchema::hasTable('club_suivis');
    }

    /**
     * A consultant role lasts at most one academic year (the former 2nd-year president's 3rd year
     * at ENSET) and never longer than one calendar year, then stops automatically.
     */
    public static function debutValiditeConsultant(): CarbonImmutable
    {
        $debutAnnee = CarbonImmutable::parse(AnneeUniversitaire::current()->start())->startOfDay();
        $ilYaUnAn = CarbonImmutable::now()->subYear();

        return $debutAnnee->greaterThan($ilYaUnAn) ? $debutAnnee : $ilYaUnAn;
    }

    public function purgerConsultantsExpires(?int $clubId = null): int
    {
        if (! self::active()) {
            return 0;
        }

        return DB::table('club_roles')
            ->where('role', self::CONSULTANT)
            ->when($clubId !== null, fn ($q) => $q->where('club_id', $clubId))
            ->where('created_at', '<', self::debutValiditeConsultant())
            ->delete();
    }

    /**
     * @param  list<int>  $clubIds
     * @return array<int, array{user_id: string, type: string, nom: string}>
     */
    public function enCharge(array $clubIds): array
    {
        if ($clubIds === [] || ! DbSchema::hasTable('bureau') || ! DbSchema::hasTable('appartenir')) {
            return [];
        }

        $bureaux = DB::table('bureau as b')
            ->whereIn('b.id_club', $clubIds)
            ->whereDate('b.date_debut_mandat', '<=', today())
            ->whereExists(fn ($q) => $q->from('appartenir as x')->whereColumn('x.id_bureau', 'b.id_bureau'))
            ->orderByDesc('b.date_debut_mandat')
            ->orderByDesc('b.id_bureau')
            ->get(['b.id_bureau', 'b.id_club', 'b.statut_mandat', 'b.date_debut_mandat', 'b.date_fin_mandat'])
            ->groupBy(fn (object $b): int => (int) $b->id_club);

        $derniers = [];
        $libres = [];
        foreach ($clubIds as $clubId) {
            $siens = $bureaux->get($clubId, collect());
            if ($siens->contains(fn (object $b): bool => MandatsEtudiant::estOuvert($b))) {
                continue;
            }
            $libres[] = $clubId;
            if ($siens->isNotEmpty()) {
                $derniers[(int) $siens->first()->id_bureau] = $clubId;
            }
        }
        if ($libres === []) {
            return [];
        }

        $roles = $this->roles($libres, [self::RESPONSABLE, self::RETIRE, self::CONSULTANT]);
        $membres = $derniers === [] ? collect() : DB::table('appartenir as ap')
            ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
            ->whereIn('ap.id_bureau', array_keys($derniers))
            ->where('u.role', User::ROLE_ETUDIANT)
            ->when(User::canArchive(), fn ($q) => $q->whereNull('u.archived_at'))
            ->get(['ap.id_bureau', 'ap.fonction', 'u.id_utilisateur', 'u.prenom', 'u.nom'])
            ->groupBy(fn (object $m): int => $derniers[(int) $m->id_bureau]);

        $enCharge = [];
        foreach ($libres as $clubId) {
            $duClub = $roles->get($clubId, collect());
            $designe = $duClub->firstWhere('role', self::RESPONSABLE);
            if ($designe !== null) {
                $enCharge[$clubId] = $this->personne($designe, self::RESPONSABLE);

                continue;
            }
            $ecartes = $duClub->pluck('id_utilisateur');
            $candidats = $membres->get($clubId, collect())->reject(fn (object $m): bool => $ecartes->contains($m->id_utilisateur));
            $president = $candidats->first(fn (object $m): bool => Fonctions::estPresident($m->fonction));
            $vice = $candidats->first(fn (object $m): bool => Fonctions::slot($m->fonction) === 'Vice-président');
            if ($president !== null) {
                $enCharge[$clubId] = $this->personne($president, self::SORTANT);
            } elseif ($vice !== null) {
                $enCharge[$clubId] = $this->personne($vice, self::INTERIM);
            }
        }

        return $enCharge;
    }

    /**
     * @return array<int, string>
     */
    public function clubsDe(User $user): array
    {
        if ($user->role !== User::ROLE_ETUDIANT || ! DbSchema::hasTable('bureau') || ! DbSchema::hasTable('appartenir')) {
            return [];
        }

        $id = $user->getKey();
        $candidats = DB::table('appartenir as ap')
            ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
            ->where('ap.id_utilisateur', $id)
            ->get(['b.id_club', 'ap.fonction'])
            ->filter(fn (object $p): bool => in_array(Fonctions::slot($p->fonction), ['Président', 'Vice-président'], true))
            ->pluck('id_club');
        if (self::active()) {
            $candidats = $candidats->merge(DB::table('club_roles')->where('user_id', $id)->where('role', self::RESPONSABLE)->pluck('club_id'));
        }

        $clubs = $candidats->map(fn ($club): int => (int) $club)->unique()->values()->all();

        return array_map(
            fn (array $personne): string => $personne['type'],
            array_filter($this->enCharge($clubs), fn (array $personne): bool => $personne['user_id'] === $id),
        );
    }

    /**
     * @return list<int>
     */
    public function clubsConseilles(User $user): array
    {
        if ($user->role !== User::ROLE_ETUDIANT || ! self::active()) {
            return [];
        }
        if (User::canArchive() && $user->archived_at !== null) {
            return [];
        }

        return DB::table('club_roles')
            ->where('user_id', $user->getKey())
            ->where('role', self::CONSULTANT)
            ->where('created_at', '>=', self::debutValiditeConsultant())
            ->pluck('club_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $clubIds
     * @param  list<string>  $types
     * @return Collection<int, Collection<int, object>>
     */
    public function roles(array $clubIds, array $types, bool $avecNiveau = false): Collection
    {
        if ($clubIds === [] || ! self::active()) {
            return collect();
        }

        $cutoff = self::debutValiditeConsultant();

        return DB::table('club_roles as r')
            ->join('users as u', 'u.id_utilisateur', '=', 'r.user_id')
            ->when($avecNiveau, fn ($q) => $q->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur'))
            ->whereIn('r.club_id', $clubIds)
            ->whereIn('r.role', $types)
            ->where(fn ($q) => $q->where('r.role', '!=', self::CONSULTANT)->orWhere('r.created_at', '>=', $cutoff))
            ->when(User::canArchive(), fn ($q) => $q->whereNull('u.archived_at'))
            ->orderBy('r.id')
            ->get(['r.club_id', 'r.role', 'r.message', 'r.created_at', 'u.id_utilisateur', 'u.prenom', 'u.nom', ...($avecNiveau ? ['e.niveau'] : [])])
            ->groupBy(fn (object $r): int => (int) $r->club_id);
    }

    public function mandatCourant(int $clubId): ?object
    {
        $annee = AnneeUniversitaire::current();

        return DB::table('bureau')
            ->where('id_club', $clubId)
            ->where('statut_mandat', 'actif')
            ->orderByDesc('id_bureau')
            ->get()
            ->first(fn (object $b): bool => MandatsEtudiant::estOuvert($b)
                && AnneeUniversitaire::current(CarbonImmutable::parse($b->date_debut_mandat))->debut === $annee->debut);
    }

    /**
     * @param  array{user_id: string, type: string, nom: string}|null  $ancien
     * @param  list<string>  $bureau
     */
    public function terminer(int $clubId, ?array $ancien, array $bureau): bool
    {
        if (! self::active()) {
            return false;
        }

        $this->purgerConsultantsExpires($clubId);
        DB::table('club_roles')->where('club_id', $clubId)->whereIn('role', [self::RESPONSABLE, self::VOLONTAIRE, self::RETIRE])->delete();
        DB::table('club_roles')->where('club_id', $clubId)->where('role', self::CONSULTANT)->whereIn('user_id', $bureau)->delete();
        DB::table('club_suivis')->where('club_id', $clubId)->update(['echeance' => null, 'relance_le' => null, 'appel_le' => null, 'vide_depuis' => null]);

        if ($ancien === null || $ancien['type'] === self::RESPONSABLE || in_array($ancien['user_id'], $bureau, true)) {
            return false;
        }

        $this->attribuer($clubId, $ancien['user_id'], self::CONSULTANT);

        return true;
    }

    public function attribuer(int $clubId, string $userId, string $role, ?string $message = null): void
    {
        $now = now();
        $updates = $role === self::CONSULTANT ? ['message', 'created_at', 'updated_at'] : ['message', 'updated_at'];
        DB::table('club_roles')->upsert(
            [['club_id' => $clubId, 'user_id' => $userId, 'role' => $role, 'message' => $message, 'created_at' => $now, 'updated_at' => $now]],
            ['club_id', 'user_id', 'role'],
            $updates,
        );
    }

    /**
     * @return array{user_id: string, type: string, nom: string}
     */
    private function personne(object $ligne, string $type): array
    {
        return ['user_id' => $ligne->id_utilisateur, 'type' => $type, 'nom' => trim($ligne->prenom.' '.$ligne->nom)];
    }
}
