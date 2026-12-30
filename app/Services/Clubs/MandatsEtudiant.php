<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Support\Facades\DB;

class MandatsEtudiant
{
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

        return $postes
            ->sortByDesc('ouvert')
            ->unique('id')
            ->values()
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
