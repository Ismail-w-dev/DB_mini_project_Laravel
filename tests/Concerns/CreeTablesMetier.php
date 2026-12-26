<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Support\AnneeUniversitaire;
use Illuminate\Support\Facades\DB;

trait CreeTablesMetier
{
    protected function creerTablesMetier(): void
    {
        foreach ([
            'club (id_club INTEGER PRIMARY KEY, nom TEXT, date_creation DATE, categorie TEXT, logo TEXT, email_club TEXT, id_utilisateur TEXT)',
            'marrain_parrain (id_utilisateur TEXT, departement TEXT)',
            'bureau (id_bureau INTEGER PRIMARY KEY, id_club INTEGER, statut_mandat TEXT, date_debut_mandat DATE, date_fin_mandat DATE)',
            'appartenir (id_utilisateur TEXT, id_bureau INTEGER, fonction TEXT)',
            'adherer (id_utilisateur TEXT, id_club INTEGER, date_adhesion DATE)',
            'ade (id_ade INTEGER PRIMARY KEY, annee_universitaire TEXT, email_ade TEXT)',
            'composer (id_ade INTEGER, id_utilisateur TEXT, poste TEXT)',
            'activite (id_activite INTEGER PRIMARY KEY, nom TEXT, description TEXT, date_activite DATE, heure_debut TIME, heure_fin TIME, budget REAL, cout_reel REAL, lieu TEXT, statut TEXT, id_ade INTEGER)',
            'proposer (id_activite INTEGER, id_club INTEGER)',
            'participer (id_utilisateur TEXT, id_activite INTEGER)',
            'decider (id_decision INTEGER PRIMARY KEY, id_activite INTEGER, id_utilisateur TEXT, statut_validation TEXT, commentaire TEXT, date_decision DATETIME)',
            'espace (num_espace TEXT PRIMARY KEY, capacite INTEGER, disponibilite BOOLEAN, type_espace TEXT)',
            'reservation (id_reservation INTEGER PRIMARY KEY, date_reservation DATE, motivation TEXT, statut_reservation TEXT, heure_debut TIME, heure_fin TIME, id_utilisateur TEXT, id_activite INTEGER)',
            'porter_sur (id_reservation INTEGER, num_espace TEXT)',
            'effectuer (id_club INTEGER, id_reservation INTEGER)',
            'document (id_document INTEGER PRIMARY KEY, objet TEXT, type_document TEXT, url_fichier TEXT, date_creation DATETIME, id_utilisateur TEXT, id_activite INTEGER)',
            'pre_valider (id_ade INTEGER, id_document INTEGER, date_avis DATETIME, commentaire TEXT)',
        ] as $table) {
            DB::statement("CREATE TABLE {$table}");
        }

        DB::table('club')->insert([['id_club' => 1, 'nom' => 'Info', 'categorie' => 'Scientifique'], ['id_club' => 2, 'nom' => 'Arts', 'categorie' => 'Culturel']]);
        DB::table('espace')->insert([
            ['num_espace' => 'AMPHI-A', 'capacite' => 200, 'disponibilite' => true, 'type_espace' => 'Amphithéâtre'],
            ['num_espace' => 'SALLE-12', 'capacite' => 40, 'disponibilite' => true, 'type_espace' => 'Salle de cours'],
            ['num_espace' => 'SALLE-14', 'capacite' => 40, 'disponibilite' => false, 'type_espace' => 'Salle de cours'],
        ]);
    }

    protected function etudiant(string $niveau = 'BDCC2'): User
    {
        $user = User::factory()->create();
        DB::table('etudiant')->insert(['id_utilisateur' => $user->getKey(), 'apogee' => (string) random_int(10000000, 99999999), 'niveau' => $niveau]);

        return $user;
    }

    protected function presidentDe(int $clubId): User
    {
        $user = $this->etudiant();
        $bureau = DB::table('bureau')->insertGetId([
            'id_club' => $clubId, 'statut_mandat' => 'actif', 'date_debut_mandat' => AnneeUniversitaire::current()->start(),
        ], 'id_bureau');
        DB::table('appartenir')->insert(['id_utilisateur' => $user->getKey(), 'id_bureau' => $bureau, 'fonction' => 'Président']);

        return $user;
    }

    protected function presidentAde(): User
    {
        $user = $this->etudiant();
        $ade = DB::table('ade')->insertGetId(['annee_universitaire' => AnneeUniversitaire::current()->label(), 'email_ade' => 'ade@enset.test'], 'id_ade');
        DB::table('composer')->insert(['id_ade' => $ade, 'id_utilisateur' => $user->getKey(), 'poste' => 'Présidente']);

        return $user;
    }

    protected function activite(array $valeurs = [], ?int $clubId = 1): int
    {
        $id = DB::table('activite')->insertGetId([
            'nom' => 'Atelier Git', 'description' => 'Initiation', 'date_activite' => today()->addWeek()->toDateString(),
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 200, 'statut' => 'validee', ...$valeurs,
        ], 'id_activite');
        if ($clubId !== null) {
            DB::table('proposer')->insert(['id_activite' => $id, 'id_club' => $clubId]);
        }

        return $id;
    }
}
