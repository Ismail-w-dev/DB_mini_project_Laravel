<?php

namespace App\Services\Clubs;

use App\Models\User;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use App\Support\Niveaux;
use Illuminate\Support\Facades\DB;

class BureauRules
{
    public function __construct(private ClubAccess $clubs) {}

    public function refusal(?string $niveau, ?string $fonction = null): ?string
    {
        if (Niveaux::isFinalYear($niveau)) {
            return __('Les étudiants de dernière année (3e année ou Master 2) ne peuvent pas être président ni membre du bureau d’un club.');
        }
        if (! Niveaux::eligibleForBureau($niveau)) {
            return __('Le niveau de cet étudiant n’est pas renseigné. L’administration doit le compléter.');
        }
        if (Fonctions::estPresident($fonction) && ! Niveaux::eligibleForPresident($niveau)) {
            return __('Le président d’un club doit être en 2e année du cycle d’ingénieur.');
        }

        return null;
    }

    /**
     * @param  list<string>|null  $userIds
     * @return list<array{nom: string, niveau: ?string, fonction: string, lieu: string}>
     */
    public function removeIneligible(?array $userIds = null, ?int $bureauId = null): array
    {
        $removed = [];
        if (! User::canArchive()) {
            return $removed;
        }

        if (DbSchema::hasTable('bureau') && DbSchema::hasTable('appartenir')) {
            $seats = $this->clubs->currentBureau(DB::table('bureau as b'))
                ->join('appartenir as ap', 'ap.id_bureau', '=', 'b.id_bureau')
                ->join('club as c', 'c.id_club', '=', 'b.id_club')
                ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->when($userIds !== null, fn ($q) => $q->whereIn('u.id_utilisateur', $userIds))
                ->when($bureauId !== null, fn ($q) => $q->where('b.id_bureau', $bureauId))
                ->get(['b.id_bureau', 'u.id_utilisateur', 'u.prenom', 'u.nom', 'u.archived_at', 'e.niveau', 'ap.fonction', 'c.nom as lieu']);

            foreach ($seats as $seat) {
                if ($seat->archived_at === null && $this->refusal($seat->niveau, $seat->fonction) === null) {
                    continue;
                }
                DB::table('appartenir')->where('id_bureau', $seat->id_bureau)->where('id_utilisateur', $seat->id_utilisateur)->delete();
                $removed[] = $this->describe($seat);
            }
        }

        if ($bureauId === null && DbSchema::hasTable('ade') && DbSchema::hasTable('composer')) {
            $label = AnneeUniversitaire::current()->label();
            $seats = DB::table('composer as co')
                ->join('ade as a', 'a.id_ade', '=', 'co.id_ade')
                ->join('users as u', 'u.id_utilisateur', '=', 'co.id_utilisateur')
                ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
                ->where('a.annee_universitaire', $label)
                ->when($userIds !== null, fn ($q) => $q->whereIn('u.id_utilisateur', $userIds))
                ->get(['a.id_ade', 'u.id_utilisateur', 'u.prenom', 'u.nom', 'u.archived_at', 'e.niveau', 'co.poste as fonction']);

            foreach ($seats as $seat) {
                if ($seat->archived_at === null && $this->refusal($seat->niveau, $seat->fonction) === null) {
                    continue;
                }
                DB::table('composer')->where('id_ade', $seat->id_ade)->where('id_utilisateur', $seat->id_utilisateur)->delete();
                $seat->lieu = "ADE {$label}";
                $removed[] = $this->describe($seat);
            }
        }

        return $removed;
    }

    /**
     * @return array{nom: string, niveau: ?string, fonction: string, lieu: string}
     */
    private function describe(object $seat): array
    {
        return [
            'nom' => trim($seat->prenom.' '.$seat->nom),
            'niveau' => $seat->niveau,
            'fonction' => (string) $seat->fonction,
            'lieu' => (string) $seat->lieu,
        ];
    }
}
