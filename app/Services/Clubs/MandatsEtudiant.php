<?php

namespace App\Services\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\User;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MandatsEtudiant
{
    public function __construct(private Succession $succession) {}

    /**
     * @return list<array{type: string, id: int, nom: string, fonction: string, president: bool, ouvert: bool, annee: string, fin: ?string}>
     */
    public function de(User $user): array
    {
        if ($user->role !== User::ROLE_ETUDIANT) {
            return [];
        }

        return [...$this->clubs($user), ...$this->ade($user)];
    }

    public static function estOuvert(object $bureau): bool
    {
        $jour = today()->toDateString();
        $fin = $bureau->date_fin_mandat === null ? null : substr((string) $bureau->date_fin_mandat, 0, 10);

        return $bureau->statut_mandat === 'actif'
            && substr((string) $bureau->date_debut_mandat, 0, 10) <= $jour
            && ($fin === null || $fin >= $jour);
    }

    /**
     * @return list<array{type: string, id: int, nom: string, fonction: string, president: bool, ouvert: bool, annee: string, fin: ?string}>
     */
    private function clubs(User $user): array
    {
        if (! DbSchema::hasTable('bureau') || ! DbSchema::hasTable('appartenir') || ! DbSchema::hasTable('club')) {
            return [];
        }

        $annee = AnneeUniversitaire::current();
        $postes = DB::table('appartenir as ap')
            ->join('bureau as b', 'b.id_bureau', '=', 'ap.id_bureau')
            ->join('club as c', 'c.id_club', '=', 'b.id_club')
            ->where('ap.id_utilisateur', $user->getKey())
            ->where(fn ($q) => $q
                ->where('b.statut_mandat', 'actif')
                ->orWhereBetween('b.date_debut_mandat', [$annee->start(), $annee->end()]))
            ->orderBy('c.nom')
            ->orderByDesc('b.id_bureau')
            ->get(['c.id_club', 'c.nom', 'ap.fonction', 'b.statut_mandat', 'b.date_debut_mandat', 'b.date_fin_mandat'])
            ->map(fn (object $poste): array => [
                'type' => 'club',
                'id' => (int) $poste->id_club,
                'nom' => (string) $poste->nom,
                'fonction' => (string) $poste->fonction,
                'president' => Fonctions::estPresident($poste->fonction),
                'ouvert' => self::estOuvert($poste),
                'annee' => $annee->label(),
                'fin' => $poste->date_fin_mandat === null ? null : substr((string) $poste->date_fin_mandat, 0, 10),
            ]);

        $speciaux = $this->speciaux($user, $annee);
        $remplaces = $this->remplaces($postes->where('ouvert', false)->pluck('id')->all());

        return $postes
            ->reject(static fn (array $poste): bool => ! $poste['ouvert'] && in_array($poste['id'], $remplaces, true))
            ->concat($speciaux)
            ->sortByDesc(static fn (array $poste): int => ($poste['ouvert'] ? 2 : 0) + (isset($poste['statut']) ? 1 : 0))
            ->unique('id')
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function speciaux(User $user, AnneeUniversitaire $annee): Collection
    {
        $roles = $this->succession->clubsDe($user) + array_fill_keys($this->succession->clubsConseilles($user), Succession::CONSULTANT);
        if ($roles === []) {
            return collect();
        }

        $echeances = Succession::active() ? DB::table('club_suivis')->whereIn('club_id', array_keys($roles))->pluck('echeance', 'club_id') : collect();

        return DB::table('club')->whereIn('id_club', array_keys($roles))->orderBy('nom')->get(['id_club', 'nom'])
            ->map(function (object $club) use ($roles, $annee, $echeances): array {
                $statut = $roles[(int) $club->id_club];
                $enCharge = $statut !== Succession::CONSULTANT;

                return [
                    'type' => 'club',
                    'id' => (int) $club->id_club,
                    'nom' => (string) $club->nom,
                    'fonction' => Succession::libelle($statut),
                    'president' => $enCharge,
                    'ouvert' => true,
                    'annee' => $annee->label(),
                    'fin' => $enCharge ? null : $annee->end(),
                    'statut' => $statut,
                    'bureau_attendu' => $enCharge && $this->succession->mandatCourant((int) $club->id_club) !== null && ! $this->demandeEnCours((int) $club->id_club),
                    'echeance' => $echeances->get($club->id_club) === null ? null : substr((string) $echeances->get($club->id_club), 0, 10),
                ];
            });
    }

    private function demandeEnCours(int $clubId): bool
    {
        return DbSchema::hasTable('club_bureau_requests')
            && DB::table('club_bureau_requests')->where('club_id', $clubId)->where('statut', ClubBureauRequest::STATUS_PENDING)->exists();
    }

    /**
     * @param  list<int>  $clubIds
     * @return list<int>
     */
    private function remplaces(array $clubIds): array
    {
        return $clubIds === [] ? [] : DB::table('bureau as b')
            ->whereIn('b.id_club', $clubIds)
            ->where('b.statut_mandat', 'actif')
            ->whereExists(fn ($q) => $q->from('appartenir as x')->whereColumn('x.id_bureau', 'b.id_bureau'))
            ->pluck('b.id_club')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @return list<array{type: string, id: int, nom: string, fonction: string, president: bool, ouvert: bool, annee: string, fin: ?string}>
     */
    private function ade(User $user): array
    {
        if (! DbSchema::hasTable('ade') || ! DbSchema::hasTable('composer')) {
            return [];
        }

        $annee = AnneeUniversitaire::current()->label();

        return DB::table('composer as co')
            ->join('ade as d', 'd.id_ade', '=', 'co.id_ade')
            ->where('co.id_utilisateur', $user->getKey())
            ->where('d.annee_universitaire', $annee)
            ->get(['d.id_ade', 'co.poste'])
            ->map(fn (object $poste): array => [
                'type' => 'ade',
                'id' => (int) $poste->id_ade,
                'nom' => 'ADE '.$annee,
                'fonction' => (string) $poste->poste,
                'president' => Fonctions::estPresident($poste->poste),
                'ouvert' => true,
                'annee' => $annee,
                'fin' => null,
            ])
            ->all();
    }
}
