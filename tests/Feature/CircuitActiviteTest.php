<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class CircuitActiviteTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $president;

    private User $parrain;

    private User $ade;

    private User $vieEtudiante;

    private User $secretaire;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        DB::statement('CREATE TABLE IF NOT EXISTS etudiant (id_utilisateur TEXT PRIMARY KEY, apogee TEXT, niveau TEXT)');
        $this->creerTablesMetier();
        $this->president = $this->presidentDe(1);
        $this->parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);
        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => $this->parrain->getKey()]);
        $this->ade = $this->presidentAde();
        $this->vieEtudiante = $this->admin(AdminRoles::ADJOINT_VIE_ETUDIANTE);
        $this->secretaire = $this->admin(AdminRoles::SECRETAIRE_GENERAL);
    }

    private function admin(string $role): User
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $user->forceFill(['admin_role' => $role])->save();

        return $user;
    }

    private function pdf(int $octets = 100): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('demande.pdf', str_pad('%PDF-1.4', $octets, 'x'));
    }

    private function donnees(array $valeurs = []): array
    {
        return [
            'id_club' => 1, 'nom' => 'Hackathon', 'description' => 'Deux jours', 'date_activite' => today()->addWeek()->toDateString(),
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 0, 'demande_pdf' => $this->pdf(), ...$valeurs,
        ];
    }

    private function proposer(array $valeurs = []): int
    {
        Cache::flush();

        return $this->actingAs($this->president)->postJson('/api/activites', $this->donnees($valeurs))->assertCreated()->json('id');
    }

    private function decider(User $user, int $id, array $valeurs = ['statut' => 'validee'])
    {
        return $this->actingAs($user)->postJson("/api/activites/{$id}/decision", $valeurs);
    }

    private function etape(int $id): string
    {
        return DB::table('activity_requests')->where('id_activite', $id)->value('etape');
    }

    private function statut(int $id): string
    {
        return DB::table('activite')->where('id_activite', $id)->value('statut');
    }

    private function actions(User $user, int $id): array
    {
        return $this->actingAs($user)->getJson("/api/activites?id={$id}")->assertOk()->json('activites.0.actions') ?? [];
    }

    public function test_la_vie_estudiantine_valide_directement_meme_avec_un_budget(): void
    {
        $id = $this->proposer(['budget' => 500]);
        $circuit = [$this->parrain, $this->ade, $this->vieEtudiante];

        foreach ($circuit as $i => $decideur) {
            foreach ([$this->president, $this->secretaire, ...$circuit] as $autre) {
                if (! $autre->is($decideur)) {
                    $this->assertNotContains('decider', $this->actions($autre, $id));
                    $this->decider($autre, $id)->assertForbidden();
                }
            }
            $this->assertContains('decider', $this->actions($decideur, $id));
            $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $decideur->getKey()]);
            $this->assertSame('en_attente', $this->statut($id));
            $this->decider($decideur, $id)->assertOk();
        }

        $this->assertSame('validee', $this->statut($id));
        $this->assertSame(['transmise', 'transmise', 'validee'], DB::table('decider')->orderBy('id_decision')->pluck('statut_validation')->all());
        $this->assertDatabaseMissing('admin_message_recipients', ['recipient_id' => $this->secretaire->getKey()]);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->president->getKey()]);
        $this->decider($this->vieEtudiante, $id)->assertConflict();
    }

    public function test_la_vie_estudiantine_choisit_de_transmettre_au_secretariat(): void
    {
        $transmettre = ['statut' => 'transmise', 'commentaire' => 'Budget à confirmer'];
        $id = $this->proposer(['budget' => 500]);
        $this->decider($this->parrain, $id, $transmettre)->assertJsonValidationErrors('statut');
        $this->decider($this->parrain, $id)->assertOk();
        $this->decider($this->ade, $id, $transmettre)->assertJsonValidationErrors('statut');
        $this->decider($this->ade, $id)->assertOk();
        $this->decider($this->secretaire, $id)->assertForbidden();

        $this->decider($this->vieEtudiante, $id, $transmettre)->assertOk()->assertJsonPath('activite.statut', 'en_attente');
        $this->assertSame('secretaire', $this->etape($id));
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->secretaire->getKey()]);
        $this->decider($this->vieEtudiante, $id)->assertForbidden();
        $this->decider($this->secretaire, $id, $transmettre)->assertJsonValidationErrors('statut');
        $this->decider($this->secretaire, $id)->assertOk()->assertJsonPath('activite.statut', 'validee');
        $this->assertSame('validee', $this->statut($id));
    }

    public function test_le_secretariat_peut_refuser_et_la_demande_repart_du_parrain(): void
    {
        $id = $this->proposer(['budget' => 500]);
        $this->decider($this->parrain, $id)->assertOk();
        $this->decider($this->ade, $id)->assertOk();
        $this->decider($this->vieEtudiante, $id, ['statut' => 'transmise'])->assertOk();
        $this->decider($this->secretaire, $id, ['statut' => 'refusee', 'commentaire' => 'Trop cher'])->assertOk();
        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertJsonPath('activites.0.statut', 'refusee')
            ->assertJsonPath('activites.0.etape', 'secretaire')
            ->assertJsonPath('activites.0.commentaire', 'Trop cher');
        $this->postJson("/api/activites/{$id}/resoumission", $this->donnees(['budget' => 100]))->assertOk();
        $this->assertSame('parrain', $this->etape($id));
    }

    public function test_un_refus_arrete_le_circuit_et_la_nouvelle_soumission_repart_du_parrain(): void
    {
        $id = $this->proposer();
        $this->decider($this->parrain, $id)->assertOk();
        $this->decider($this->ade, $id, ['statut' => 'refusee'])->assertJsonValidationErrors('commentaire');
        $this->decider($this->ade, $id, ['statut' => 'refusee', 'commentaire' => 'Date prise'])->assertOk()
            ->assertJsonPath('activite.refus_count', 1);
        $this->assertSame('refusee', $this->statut($id));

        $corrige = $this->donnees();
        unset($corrige['demande_pdf']);
        $url = "/api/activites/{$id}/resoumission";
        $this->actingAs($this->president)->postJson($url, $corrige)->assertJsonValidationErrors('nom');
        $avant = DB::table('activity_requests')->value('pdf_content');
        $this->postJson($url, ['description' => 'Un jour'] + $corrige)->assertOk()->assertJsonPath('activite.demande.nom', 'demande.pdf');
        $this->assertSame('parrain', $this->etape($id));
        $this->assertSame($avant, DB::table('activity_requests')->value('pdf_content'));
    }

    public function test_la_demande_n_est_plus_modifiable_apres_le_premier_accord(): void
    {
        $id = $this->proposer();
        // The browser sends a file with PUT through Laravel's _method field.
        $this->actingAs($this->president)->post("/api/activites/{$id}", ['_method' => 'PUT', ...$this->donnees(['nom' => 'Hackathon 2'])], ['Accept' => 'application/json'])->assertOk();
        $this->assertDatabaseHas('activite', ['id_activite' => $id, 'nom' => 'Hackathon 2']);
        $this->assertContains('modifier', $this->actions($this->president, $id));

        $this->decider($this->parrain, $id)->assertOk();
        $this->assertNotContains('modifier', $this->actions($this->president, $id));
        $this->actingAs($this->president)->putJson("/api/activites/{$id}", $this->donnees())->assertConflict();
        $this->assertSame('ade', $this->etape($id));
    }

    public function test_le_pdf_est_obligatoire_verifie_et_limite_a_3_mo(): void
    {
        $this->actingAs($this->president);
        foreach ([
            null,
            $this->pdf(3 * 1024 * 1024 + 1),
            UploadedFile::fake()->createWithContent('demande.pdf', 'pas un pdf'),
            UploadedFile::fake()->createWithContent('demande.txt', '%PDF-1.4'),
        ] as $fichier) {
            Cache::flush();
            $this->postJson('/api/activites', $this->donnees(['demande_pdf' => $fichier]))->assertJsonValidationErrors('demande_pdf');
        }
        $this->assertDatabaseCount('activite', 0);
        $this->proposer(['demande_pdf' => $this->pdf(3 * 1024 * 1024)]);
    }

    public function test_les_envois_de_pdf_sont_limites_par_minute(): void
    {
        $this->proposer(['nom' => 'A']);
        $envoyer = fn () => $this->postJson('/api/activites', $this->donnees(['nom' => 'A']));
        $envoyer()->assertUnprocessable();
        $envoyer()->assertUnprocessable();
        $envoyer()->assertTooManyRequests();
    }

    public function test_seules_les_personnes_concernees_telechargent_la_demande(): void
    {
        $id = $this->proposer();
        $url = "/api/activites/{$id}/demande";
        $autreParrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);

        foreach ([$this->president, $this->parrain, $this->vieEtudiante] as $user) {
            $this->actingAs($user)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        foreach ([$this->ade, $autreParrain, $this->etudiant()] as $user) {
            $this->actingAs($user)->getJson($url)->assertForbidden();
        }
        $this->decider($autreParrain, $id)->assertForbidden();
        $this->decider($this->parrain, $id)->assertOk();
        $this->actingAs($this->ade)->get($url)->assertOk();
    }

    public function test_un_club_sans_parrain_ne_peut_pas_soumettre(): void
    {
        DB::table('club')->update(['id_utilisateur' => null]);
        $this->actingAs($this->president)->postJson('/api/activites', $this->donnees())->assertJsonValidationErrors('id_club');
    }

    public function test_le_president_du_club_ne_valide_pas_sa_demande_pour_l_ade(): void
    {
        $vice = $this->etudiant();
        DB::table('composer')->where('id_utilisateur', $this->ade->getKey())->update(['id_utilisateur' => $this->president->getKey()]);
        DB::table('composer')->insert(['id_ade' => DB::table('ade')->value('id_ade'), 'id_utilisateur' => $vice->getKey(), 'poste' => 'Vice-présidente']);
        $id = $this->proposer();
        $this->decider($this->parrain, $id)->assertOk();
        $this->decider($this->president, $id)->assertForbidden();
        $this->decider($vice, $id)->assertOk();
    }

    public function test_un_pdf_ajoute_a_une_ancienne_demande_la_laisse_a_la_vie_estudiantine(): void
    {
        $id = $this->proposer();
        DB::table('activity_requests')->delete();

        $this->actingAs($this->president)->putJson("/api/activites/{$id}", $this->donnees())->assertOk()
            ->assertJsonPath('activite.etape', 'responsable')
            ->assertJsonPath('activite.demande.nom', 'demande.pdf')
            ->assertJsonPath('activite.modifiable', false)
            ->assertJsonPath('activite.actions', ['annuler']);
        $this->assertSame(['annuler'], $this->actions($this->president, $id));
        $this->decider($this->parrain, $id)->assertForbidden();
        $this->decider($this->vieEtudiante, $id)->assertOk()->assertJsonPath('activite.statut', 'validee');
    }

    public function test_une_activite_de_l_ade_commence_a_la_vie_estudiantine(): void
    {
        $id = $this->actingAs($this->ade)->postJson('/api/activites', ['id_club' => null, 'id_ade' => DB::table('ade')->value('id_ade')] + $this->donnees(['budget' => 100]))
            ->assertCreated()->json('id');
        $this->assertSame('responsable', $this->etape($id));
        $this->decider($this->vieEtudiante, $id, ['statut' => 'transmise'])->assertOk();
        $this->decider($this->secretaire, $id)->assertOk()->assertJsonPath('activite.statut', 'validee');
    }
}
