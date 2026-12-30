<?php

namespace App\Console\Commands;

use App\Services\Clubs\BureauRules;
use App\Services\Clubs\MandatsEtudiant;
use App\Support\AnneeUniversitaire;
use App\Support\DbSchema;
use App\Support\Fonctions;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class VerifierPresidences extends Command
{
    private const STATUTS_ACTIFS = ['actif', 'active', 'en cours', 'encours', 'ouvert'];

    protected $signature = 'clubs:presidences {--corriger : Corrige les statuts et les fonctions mal écrits}';

    protected $description = 'Vérifie pour chaque club si son président dispose de ses droits, et explique pourquoi sinon';

    public function handle(BureauRules $rules): int
    {
        if ($this->option('corriger')) {
            $this->components->info('Lignes corrigées : '.$this->corriger());
        }

        $annee = AnneeUniversitaire::current();
        $bureaux = DB::table('bureau')
            ->where(fn ($q) => $q
                ->where('statut_mandat', 'actif')
                ->orWhereBetween('date_debut_mandat', [$annee->start(), $annee->end()]))
            ->orderBy('id_bureau')
            ->get()
            ->groupBy('id_club');
        $postes = DB::table('appartenir as ap')
            ->join('users as u', 'u.id_utilisateur', '=', 'ap.id_utilisateur')
            ->leftJoin('etudiant as e', 'e.id_utilisateur', '=', 'u.id_utilisateur')
            ->whereIn('ap.id_bureau', $bureaux->flatten(1)->pluck('id_bureau'))
            ->get(['ap.id_bureau', 'ap.fonction', 'u.prenom', 'u.nom', 'u.email', 'u.role', 'e.niveau'])
            ->groupBy('id_bureau');

        $problemes = 0;
        $lignes = DB::table('club')->orderBy('nom')->get(['id_club', 'nom', 'id_utilisateur'])
            ->map(function (object $club) use ($bureaux, $postes, $rules, &$problemes): array {
                [$president, $diagnostic] = $this->diagnostic($club, $bureaux->get($club->id_club, collect()), $postes, $rules);
                $problemes += $diagnostic === 'OK' ? 0 : 1;

                return [$club->id_club, $club->nom, $president, $diagnostic];
            });

        $this->table(['Id', 'Club', 'Président', 'Diagnostic'], $lignes->all());

        if (! DbSchema::hasTable('activity_requests')) {
            $this->components->error('La table activity_requests manque : aucune activité ne peut être proposée. Lancez php artisan migrate.');
            $problemes++;
        }

        return $problemes === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function diagnostic(object $club, Collection $bureaux, Collection $postes, BureauRules $rules): array
    {
        if ($bureaux->isEmpty()) {
            return ['—', 'Aucun mandat pour cette année : ouvrez-le depuis la page du club'];
        }

        $bureau = $bureaux->last(fn (object $b): bool => MandatsEtudiant::estOuvert($b)) ?? $bureaux->last();
        $membres = $postes->get($bureau->id_bureau, collect());
        $president = $membres->first(fn (object $m): bool => Fonctions::estPresident($m->fonction));
        $nom = $president === null ? '—' : trim("{$president->prenom} {$president->nom}")." <{$president->email}>";

        return [$nom, match (true) {
            ! MandatsEtudiant::estOuvert($bureau) => "Mandat non ouvert (statut « {$bureau->statut_mandat} », du {$bureau->date_debut_mandat} au ".($bureau->date_fin_mandat ?? '…').') : le président garde ses droits comme président sortant. Ouvrez le nouveau mandat, ou reprenez ce bureau s’il a été clôturé par erreur',
            $membres->isEmpty() => 'Bureau vide : ajoutez ses membres',
            $president === null => 'Aucune fonction « Président » parmi : '.$membres->pluck('fonction')->implode(', '),
            $president->role !== 'etudiant' => "Le compte a le rôle « {$president->role} » au lieu de « etudiant »",
            ($refus = $rules->refusal($president->niveau, $president->fonction)) !== null => "Niveau « {$president->niveau} » : {$refus}",
            $club->id_utilisateur === null => 'Aucun parrain : le club ne peut pas soumettre d’activité',
            default => 'OK',
        }];
    }

    private function corriger(): int
    {
        return DB::transaction(function (): int {
            $total = 0;
            foreach (DB::table('bureau')->whereNotNull('statut_mandat')->distinct()->pluck('statut_mandat') as $statut) {
                if ($statut !== 'actif' && in_array(Str::lower(Str::squish($statut)), self::STATUTS_ACTIFS, true)) {
                    $total += DB::table('bureau')->where('statut_mandat', $statut)->update(['statut_mandat' => 'actif']);
                }
            }
            foreach (['appartenir' => 'fonction', 'composer' => 'poste'] as $table => $colonne) {
                foreach (DB::table($table)->whereNotNull($colonne)->distinct()->pluck($colonne) as $valeur) {
                    $propre = Fonctions::normaliser($valeur);
                    if ($propre !== $valeur) {
                        $total += DB::table($table)->where($colonne, $valeur)->update([$colonne => $propre]);
                    }
                }
            }

            return $total;
        });
    }
}
