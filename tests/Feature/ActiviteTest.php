<?php

namespace Tests\Feature;

use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ActiviteTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $responsable;

    private array $proposition;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->president = User::factory()->create();
        $this->responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->proposition = [
            'id_club' => 1, 'nom' => 'Atelier Git', 'description' => 'Initiation',
            'date_activite' => today()->addWeek()->toDateString(), 'lieu' => 'Amphi A',
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 200,
            'demande_pdf' => UploadedFile::fake()->createWithContent('demande.pdf', '%PDF-1.4 demande'),
        ];
        $parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN])->getKey();

        // Les tables métier de Supabase sont absentes des migrations.
        DB::statement('CREATE TABLE club (id_club INTEGER PRIMARY KEY, nom TEXT, id_utilisateur TEXT)');
        DB::statement('CREATE TABLE bureau (id_bureau INTEGER PRIMARY KEY, id_club INTEGER,
            statut_mandat TEXT, date_debut_mandat DATE, date_fin_mandat DATE)');
        DB::statement('CREATE TABLE appartenir (id_utilisateur TEXT, id_bureau INTEGER, fonction TEXT)');
        DB::statement('CREATE TABLE adherer (id_utilisateur TEXT, id_club INTEGER)');
        DB::statement('CREATE TABLE ade (id_ade INTEGER PRIMARY KEY, annee_universitaire TEXT, email_ade TEXT)');
        DB::statement('CREATE TABLE composer (id_ade INTEGER, id_utilisateur TEXT, poste TEXT)');
        DB::statement('CREATE TABLE activite (id_activite INTEGER PRIMARY KEY, nom TEXT, description TEXT,
            date_activite DATE, heure_debut TIME, heure_fin TIME, budget REAL, lieu TEXT, statut TEXT, id_ade INTEGER)');
        DB::statement('CREATE TABLE proposer (id_activite INTEGER, id_club INTEGER)');
        DB::statement('CREATE TABLE participer (id_utilisateur TEXT, id_activite INTEGER)');
        DB::statement('CREATE TABLE decider (id_decision INTEGER PRIMARY KEY, id_activite INTEGER,
            id_utilisateur TEXT, statut_validation TEXT, commentaire TEXT, date_decision DATETIME)');
        DB::statement('CREATE TABLE reservation (id_reservation INTEGER PRIMARY KEY, id_activite INTEGER,
            statut_reservation TEXT, date_reservation DATE, heure_debut TIME, heure_fin TIME)');
        DB::statement('CREATE TABLE porter_sur (id_reservation INTEGER, num_espace TEXT)');

        DB::table('club')->insert([['id_club' => 1, 'nom' => 'Info', 'id_utilisateur' => $parrain], ['id_club' => 2, 'nom' => 'Arts', 'id_utilisateur' => $parrain]]);
        DB::table('bureau')->insert([
            'id_bureau' => 1, 'id_club' => 1, 'statut_mandat' => 'actif',
            'date_debut_mandat' => today()->subMonth()->toDateString(),
        ]);
        DB::table('appartenir')->insert([
            'id_utilisateur' => $this->president->getKey(), 'id_bureau' => 1, 'fonction' => 'Président',
        ]);
    }

    /** The sponsor and the ADE have approved: CircuitActiviteTest covers their decisions. */
    private function amenerAuResponsable(int $id): void
    {
        DB::table('activity_requests')->where('id_activite', $id)->update(['etape' => 'responsable']);
    }

    private function proposer(array $overrides = []): int
    {
        Cache::flush(); // PDF uploads are limited to 3 per minute.

        return $this->actingAs($this->president)->postJson('/api/activites', $overrides + $this->proposition)
            ->assertCreated()->json('id');
    }

    public function test_proposer_modifier_et_valider_une_seule_fois(): void
    {
        $id = $this->proposer();
        $this->assertDatabaseHas('proposer', ['id_club' => 1, 'id_activite' => $id]);
        $this->getJson('/api/activites')->assertJsonPath('activites.0.modifiable', true);
        $modif = ['nom' => 'Atelier Git avancé', 'statut' => 'validee'] + $this->proposition;
        $this->putJson("/api/activites/$id", $modif)->assertOk();
        $this->assertDatabaseHas('activite', ['nom' => $modif['nom'], 'statut' => 'en_attente']);
        $url = "/api/activites/$id/decision";
        $this->postJson($url, ['statut' => 'validee'])->assertForbidden();
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson($url, ['statut' => 'validee'])->assertOk();
        $this->assertDatabaseHas('activite', ['id_activite' => $id, 'statut' => 'validee']);
        $this->assertDatabaseHas('decider', ['id_activite' => $id, 'id_utilisateur' => $this->responsable->getKey(), 'statut_validation' => 'validee']);
        $this->postJson($url, ['statut' => 'refusee', 'commentaire' => 'Tardif'])->assertConflict();
        $this->assertDatabaseCount('decider', 1);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->president->getKey()]);
        $this->assertDatabaseCount('admin_messages', 2);
        $this->actingAs($this->president)->putJson("/api/activites/$id", $modif)->assertConflict();
    }

    public function test_refus_avec_motif_et_visibilite(): void
    {
        $id = $this->proposer();
        $url = "/api/activites/$id/decision";
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson($url, ['statut' => 'refusee'])->assertJsonValidationErrors('commentaire');
        $this->postJson($url, ['statut' => 'refusee', 'commentaire' => 'Budget élevé'])->assertOk();
        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertJsonPath('activites.0.statut', 'refusee')->assertJsonPath('activites.0.commentaire', 'Budget élevé');
        $this->actingAs(User::factory()->create())->getJson('/api/activites')->assertJsonCount(0, 'activites');
    }

    public function test_presidence_et_mandat(): void
    {
        $this->actingAs($this->president)->postJson('/api/activites', ['id_club' => 2] + $this->proposition)->assertForbidden();
        DB::table('appartenir')->update(['fonction' => 'Vice-président']);
        $this->postJson('/api/activites', $this->proposition)->assertForbidden();
        DB::table('appartenir')->update(['fonction' => 'Président']);
        $this->assertDatabaseCount('activite', 0);
        DB::table('bureau')->update(['date_fin_mandat' => today()->subDay()->toDateString()]);
        $this->postJson('/api/activites', $this->proposition)->assertCreated();
        DB::table('bureau')->insert(['id_bureau' => 99, 'id_club' => 1, 'statut_mandat' => 'actif', 'date_debut_mandat' => today()->toDateString()]);
        DB::table('appartenir')->insert(['id_bureau' => 99, 'id_utilisateur' => User::factory()->create()->getKey(), 'fonction' => 'Président']);
        $this->getJson('/api/activites')->assertJsonPath('clubs', []);
    }

    public function test_acces_etudiant_et_administration(): void
    {
        $this->getJson('/api/activites')->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson('/api/activites')->assertForbidden();
        $id = $this->proposer();
        $membre = User::factory()->create();
        DB::table('adherer')->insert(['id_utilisateur' => $membre->getKey(), 'id_club' => 1]);
        $this->actingAs($membre)->getJson('/api/activites')
            ->assertJsonPath('is_student', true)
            ->assertJsonCount(0, 'activites');
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $url = "/api/activites/$id/decision";
        $this->actingAs($admin)->postJson($url, ['statut' => 'validee'])->assertForbidden();
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson($url, ['statut' => 'validee', 'commentaire' => 'Accord'])->assertOk();
        $this->actingAs($membre)->getJson('/api/activites')->assertJsonCount(1, 'activites')
            ->assertJsonMissingPath('activites.0.budget')->assertJsonMissingPath('activites.0.commentaire');
    }

    public function test_un_autre_president_ne_peut_pas_modifier_la_proposition(): void
    {
        $id = $this->proposer();
        DB::table('bureau')->update(['id_club' => 2]);
        $this->getJson('/api/activites')->assertJsonCount(0, 'activites');
        $this->putJson("/api/activites/$id", ['id_club' => 2] + $this->proposition)->assertForbidden();
    }

    public function test_validations_et_sanctions(): void
    {
        $this->actingAs($this->president)->postJson('/api/activites', [
            'heure_fin' => '08:00', 'budget' => -5, 'date_activite' => '2000-01-01',
        ] + $this->proposition)->assertJsonValidationErrors(['heure_fin', 'budget', 'date_activite']);
        $mesure = ['created_by' => $this->responsable->getKey(), 'reason' => 'Mesure test',
            'type' => 'restriction', 'capabilities' => ['propose_activity']];
        $sanction = ClubSanction::create(['club_id' => 1] + $mesure);
        $this->postJson('/api/activites', $this->proposition)->assertForbidden();
        $sanction->update(['revoked_at' => now()]);
        UserSanction::create(['user_id' => $this->president->getKey()] + $mesure);
        $this->postJson('/api/activites', $this->proposition)->assertForbidden();
    }

    public function test_proposition_sans_lieu_et_affichage_salle_reservee(): void
    {
        $id = $this->proposer(['lieu' => '']);
        $this->assertDatabaseHas('activite', ['id_activite' => $id, 'lieu' => null]);

        DB::table('reservation')->insert([
            'id_reservation' => 1,
            'id_activite' => $id,
            'statut_reservation' => 'en_attente',
            'date_reservation' => today()->addWeek()->toDateString(),
            'heure_debut' => '09:00',
            'heure_fin' => '11:00',
        ]);
        DB::table('porter_sur')->insert(['id_reservation' => 1, 'num_espace' => 'AMPHI-A']);

        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonPath('activites.0.lieu', null)
            ->assertJsonPath('activites.0.salle', 'AMPHI-A')
            ->assertJsonPath('activites.0.salle_demandee', true);

        DB::table('reservation')->where('id_reservation', 1)->update(['statut_reservation' => 'acceptee']);

        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonPath('activites.0.salle', 'AMPHI-A')
            ->assertJsonPath('activites.0.salle_demandee', false);
    }

    public function test_activites_ade_visibles_et_decidables_avec_notification(): void
    {
        $adeMember = User::factory()->create();
        DB::table('ade')->insert(['id_ade' => 1, 'annee_universitaire' => '2026-2027', 'email_ade' => 'ade@demo.enset.test']);
        DB::table('composer')->insert(['id_ade' => 1, 'id_utilisateur' => $adeMember->getKey(), 'poste' => 'Président']);
        DB::table('activite')->insert([
            'id_activite' => 99,
            'nom' => 'Forum des clubs',
            'description' => 'Présentation annuelle des clubs',
            'date_activite' => today()->addDays(10)->toDateString(),
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
            'budget' => 10000,
            'lieu' => null,
            'statut' => 'en_attente',
            'id_ade' => 1,
        ]);

        $this->actingAs($this->responsable)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonCount(1, 'activites')
            ->assertJsonPath('activites.0.club', 'ADE')
            ->assertJsonPath('activites.0.is_ade', true);

        $this->actingAs($this->responsable)->postJson('/api/activites/99/decision', ['statut' => 'validee'])
            ->assertOk();

        $this->assertDatabaseHas('activite', ['id_activite' => 99, 'statut' => 'validee']);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $adeMember->getKey()]);

        // Every regular student sees validated ADE campus-wide activities.
        $etudiant = User::factory()->create();
        $this->actingAs($etudiant)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonCount(1, 'activites')
            ->assertJsonPath('activites.0.club', 'ADE')
            ->assertJsonMissingPath('activites.0.budget');
    }

    public function test_co_organisation_conserve_tous_les_clubs_et_bloque_edition(): void
    {
        $id = $this->proposer();
        DB::table('proposer')->insert(['id_activite' => $id, 'id_club' => 2]);

        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonCount(1, 'activites')
            ->assertJsonPath('activites.0.club', 'Arts, Info')
            ->assertJsonPath('activites.0.modifiable', false);
    }

    public function test_etudiant_voit_activites_realisees_et_archivees(): void
    {
        $membre = User::factory()->create();
        DB::table('adherer')->insert(['id_utilisateur' => $membre->getKey(), 'id_club' => 1]);
        DB::table('activite')->insert([
            [
                'id_activite' => 50,
                'nom' => 'Atelier passé',
                'description' => 'Déjà réalisé',
                'date_activite' => today()->subWeek()->toDateString(),
                'heure_debut' => '10:00',
                'heure_fin' => '12:00',
                'budget' => 300,
                'lieu' => null,
                'statut' => 'realisee',
                'id_ade' => null,
            ],
            [
                'id_activite' => 51,
                'nom' => 'Activité refusée',
                'description' => 'Ne doit pas apparaître',
                'date_activite' => today()->addWeek()->toDateString(),
                'heure_debut' => '10:00',
                'heure_fin' => '12:00',
                'budget' => 300,
                'lieu' => null,
                'statut' => 'refusee',
                'id_ade' => null,
            ],
        ]);
        DB::table('proposer')->insert([
            ['id_activite' => 50, 'id_club' => 1],
            ['id_activite' => 51, 'id_club' => 1],
        ]);

        $this->actingAs($membre)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonCount(1, 'activites')
            ->assertJsonPath('activites.0.id_activite', 50)
            ->assertJsonPath('activites.0.statut', 'realisee');
    }

    public function test_routes_activites_sont_protegees_par_rate_limit(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/activites'));

        $this->assertNotEmpty($routes);
        foreach ($routes as $route) {
            $hasThrottle = collect($route->gatherMiddleware())
                ->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));
            $this->assertTrue($hasThrottle, "Missing throttle middleware on {$route->uri()}");
        }
    }

    public function test_regle_1_maximum_trois_activites_en_attente_par_club(): void
    {
        $premiere = $this->proposer(['nom' => 'Atelier 1']);
        $this->proposer(['nom' => 'Atelier 2']);
        $this->proposer(['nom' => 'Atelier 3']);

        $this->actingAs($this->president)->getJson('/api/activites')
            ->assertOk()
            ->assertJsonPath('clubs.0.en_attente', 3)
            ->assertJsonPath('clubs.0.limite_en_attente', 3);

        // 4e proposition bloquée
        Cache::flush();
        $this->actingAs($this->president)->postJson('/api/activites', ['nom' => 'Atelier 4'] + $this->proposition)
            ->assertUnprocessable()
            ->assertJsonPath('errors.id_club.0', 'Attendez une décision avant de proposer une autre activité.');

        // Modifier une activité déjà en attente reste permis
        $this->actingAs($this->president)->putJson("/api/activites/{$premiere}", ['nom' => 'Atelier 1 modifié'] + $this->proposition)
            ->assertOk();

        // Un autre club n'est pas limité par le club 1
        $autrePresident = User::factory()->create();
        DB::table('bureau')->insert([
            'id_bureau' => 2, 'id_club' => 2, 'statut_mandat' => 'actif',
            'date_debut_mandat' => today()->subMonth()->toDateString(),
        ]);
        DB::table('appartenir')->insert([
            'id_utilisateur' => $autrePresident->getKey(), 'id_bureau' => 2, 'fonction' => 'Président',
        ]);
        $this->actingAs($autrePresident)->postJson('/api/activites', ['id_club' => 2, 'nom' => 'Soirée Arts'] + $this->proposition)
            ->assertCreated();

        // Dès que le responsable décide, une place se libère
        $this->amenerAuResponsable($premiere);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$premiere}/decision", ['statut' => 'validee'])
            ->assertOk();

        Cache::flush();
        $this->actingAs($this->president)->postJson('/api/activites', ['nom' => 'Atelier 4'] + $this->proposition)
            ->assertCreated()
            ->assertJsonPath('en_attente', 3);
    }

    public function test_regle_2_resoumission_apres_refus_modif_obligatoire_et_troisieme_refus_definitif(): void
    {
        $atelier = ['nom' => 'Atelier Linux', 'budget' => 500] + $this->proposition;
        $id = $this->proposer($atelier);
        unset($atelier['demande_pdf']); // Kept from the first submission.

        // 1er refus
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$id}/decision", [
            'statut' => 'refusee',
            'commentaire' => 'Budget trop élevé.',
        ])->assertOk()->assertJsonPath('activite.refus_count', 1)->assertJsonPath('activite.refus_definitif', false);

        // Renvoi sans rien changer : bloqué (même avec espaces superflus ou format décimal équivalent)
        $this->actingAs($this->president)->postJson("/api/activites/{$id}/resoumission", ['budget' => '500.00', 'nom' => '  Atelier   Linux '] + $atelier)
            ->assertUnprocessable()
            ->assertJsonPath('errors.nom.0', 'Modifiez au moins un élément avant de soumettre à nouveau.');

        // Même si le club a déjà 3 autres demandes en attente, la resoumission après refus reste autorisée
        $this->proposer(['nom' => 'Autre 1']);
        $this->proposer(['nom' => 'Autre 2']);
        $this->proposer(['nom' => 'Autre 3']);

        // 1re resoumission avec budget réduit : acceptée
        $corrige1 = ['budget' => 300] + $atelier;
        $this->actingAs($this->president)->postJson("/api/activites/{$id}/resoumission", $corrige1)
            ->assertOk()
            ->assertJsonPath('activite.statut', 'en_attente')
            ->assertJsonPath('activite.resoumissions_restantes', 2);

        // 2e refus
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$id}/decision", [
            'statut' => 'refusee',
            'commentaire' => 'Encore trop cher.',
        ])->assertOk()->assertJsonPath('activite.refus_count', 2)->assertJsonPath('activite.refus_definitif', false);

        $index2 = $this->actingAs($this->president)->getJson("/api/activites?id={$id}")->assertOk();
        $index2->assertJsonPath('activites.0.resoumissions_restantes', 1);
        $this->assertContains('resoumettre', $index2->json('activites.0.actions'));

        // 2e resoumission : acceptée
        $corrige2 = ['budget' => 150] + $atelier;
        $this->actingAs($this->president)->postJson("/api/activites/{$id}/resoumission", $corrige2)
            ->assertOk()
            ->assertJsonPath('activite.statut', 'en_attente');

        // 3e refus : définitif
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$id}/decision", [
            'statut' => 'refusee',
            'commentaire' => 'Refus final.',
        ])->assertOk()
            ->assertJsonPath('activite.refus_count', 3)
            ->assertJsonPath('activite.refus_definitif', true)
            ->assertJsonPath('activite.resoumissions_restantes', 0);

        $index3 = $this->actingAs($this->president)->getJson("/api/activites?id={$id}")->assertOk();
        $index3->assertJsonPath('activites.0.refus_definitif', true)
            ->assertJsonPath('activites.0.resoumissions_restantes', 0);
        $this->assertNotContains('resoumettre', $index3->json('activites.0.actions'));

        // Tentative de 3e resoumission : bloquée définitivement
        $this->actingAs($this->president)->postJson("/api/activites/{$id}/resoumission", ['budget' => 50] + $atelier)
            ->assertConflict()
            ->assertJsonPath('message', 'Cette activité est refusée définitivement après 3 refus.');
    }

    public function test_regle_3_pas_de_doublon_meme_club_nom_et_date(): void
    {
        $date = today()->addWeek()->toDateString();
        $id = $this->proposer(['nom' => 'Atelier Linux', 'date_activite' => $date]);

        // Même club, même nom (insensible à la casse/espaces) et même date (en attente) : bloqué
        $this->actingAs($this->president)->postJson('/api/activites', ['nom' => '  atelier   linux ', 'date_activite' => $date] + $this->proposition)
            ->assertUnprocessable()
            ->assertJsonPath('errors.nom.0', 'Une activité avec ce nom est déjà en attente ou validée à cette date.');

        // Même nom à une autre date : accepté
        $this->proposer(['nom' => 'Atelier Linux', 'date_activite' => today()->addDays(10)->toDateString()]);

        // Un autre nom à la même date : accepté, mais renommer en doublon est bloqué
        $autre = $this->proposer(['nom' => 'Atelier Docker', 'date_activite' => $date]);
        $this->actingAs($this->president)->putJson("/api/activites/{$autre}", ['nom' => 'Atelier Linux', 'date_activite' => $date] + $this->proposition)
            ->assertUnprocessable()
            ->assertJsonPath('errors.nom.0', 'Une activité avec ce nom est déjà en attente ou validée à cette date.');

        // Validée à cette date : doublon toujours bloqué
        $this->amenerAuResponsable($id);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$id}/decision", ['statut' => 'validee'])->assertOk();
        Cache::flush();
        $this->actingAs($this->president)->postJson('/api/activites', ['nom' => 'Atelier Linux', 'date_activite' => $date] + $this->proposition)
            ->assertUnprocessable();

        // Autre club à la même date avec le même nom : autorisé
        $autrePresident = User::factory()->create();
        DB::table('bureau')->insert([
            'id_bureau' => 2, 'id_club' => 2, 'statut_mandat' => 'actif',
            'date_debut_mandat' => today()->subMonth()->toDateString(),
        ]);
        DB::table('appartenir')->insert([
            'id_utilisateur' => $autrePresident->getKey(), 'id_bureau' => 2, 'fonction' => 'Président',
        ]);
        $this->actingAs($autrePresident)->postJson('/api/activites', ['id_club' => 2, 'nom' => 'Atelier Linux', 'date_activite' => $date] + $this->proposition)
            ->assertCreated();

        // Une activité refusée ne bloque pas une nouvelle proposition du même nom à la même date
        $this->amenerAuResponsable($autre);
        $this->actingAs($this->responsable)->postJson("/api/activites/{$autre}/decision", ['statut' => 'refusee', 'commentaire' => 'Non'])->assertOk();
        $this->proposer(['nom' => 'Atelier Docker', 'date_activite' => $date]);
    }
}
