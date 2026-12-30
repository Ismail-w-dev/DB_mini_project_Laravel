<?php

namespace Tests\Feature\Clubs;

use App\Models\ClubCreationRequest;
use App\Models\User;
use App\Services\Stockage\EspaceBase;
use App\Support\Fonctions;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class PresidenceTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $admin;

    private User $parrain;

    private User $president;

    private int $bureau;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('etudiant', function (Blueprint $table) {
            $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
            $table->string('apogee', 50)->unique();
            $table->string('niveau', 50)->nullable();
        });
        $this->creerTablesMetier();
        $this->withHeader('Origin', 'http://localhost:5173');
        Notification::fake();

        $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $this->parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);
        DB::table('marrain_parrain')->insert(['id_utilisateur' => $this->parrain->getKey(), 'departement' => 'Info']);
        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => $this->parrain->getKey()]);
        $this->president = $this->presidentDe(1);
        $this->bureau = (int) DB::table('bureau')->where('id_club', 1)->value('id_bureau');
        DB::table('adherer')->insert(['id_club' => 1, 'id_utilisateur' => $this->president->getKey(), 'date_adhesion' => '2026-10-01']);
    }

    private function proposer()
    {
        return $this->actingAs($this->president)->post('/api/activites', [
            'id_club' => 1, 'nom' => 'Atelier Git', 'description' => 'Initiation', 'date_activite' => today()->addMonth()->toDateString(),
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 200,
            'demande_pdf' => UploadedFile::fake()->createWithContent('demande.pdf', '%PDF-1.4 test'),
        ], ['Accept' => 'application/json']);
    }

    private function cloturer(): void
    {
        $this->actingAs($this->admin)->postJson("/api/clubs/1/mandats/{$this->bureau}/cloture")->assertOk();
    }

    public function test_le_compte_du_president_affiche_sa_fonction_et_son_club(): void
    {
        $this->actingAs($this->president)->getJson('/api/user')->assertOk()
            ->assertJsonPath('data.postes.0.nom', 'Info')
            ->assertJsonPath('data.postes.0.president', true)
            ->assertJsonPath('data.postes.0.ouvert', true);
        $this->actingAs($this->admin)->getJson('/api/user')->assertJsonPath('data.postes', []);
    }

    public function test_un_president_ecarte_suit_ses_demandes_sans_pouvoir_en_proposer(): void
    {
        $this->proposer()->assertCreated();
        $this->cloturer();
        $this->actingAs($this->admin)->deleteJson("/api/clubs/1/roles/{$this->president->getKey()}")->assertOk();

        $this->actingAs($this->president)->getJson('/api/user')->assertJsonPath('data.postes.0.ouvert', false);
        $this->getJson('/api/trombinoscopes')->assertJsonPath('clubs.1.mandat_ouvert', false)->assertJsonPath('clubs.1.bureau', []);
        $this->proposer()->assertForbidden();

        $suivi = $this->getJson('/api/activites')->assertOk()
            ->assertJsonPath('clubs', [])
            ->assertJsonPath('mandats_fermes.0.nom', 'Info')
            ->assertJsonPath('activites.0.etape', 'parrain')
            ->assertJsonPath('activites.0.demande', null);
        $this->assertSame([], $suivi->json('activites.0.actions'));
        $this->assertArrayNotHasKey('budget', $suivi->json('activites.0'));
    }

    public function test_rouvrir_en_reprenant_le_bureau_rend_ses_droits_au_president_apres_une_remise_a_zero(): void
    {
        $this->cloturer();
        DB::table('adherer')->delete();

        $this->actingAs($this->admin)->postJson('/api/clubs/1/mandats', ['reprendre' => true])->assertCreated();
        $this->assertDatabaseHas('appartenir', ['id_bureau' => $this->bureau, 'id_utilisateur' => $this->president->getKey()]);
        $this->assertDatabaseHas('adherer', ['id_club' => 1, 'id_utilisateur' => $this->president->getKey()]);
        $this->proposer()->assertCreated();
    }

    public function test_rouvrir_un_club_ne_touche_pas_au_bureau_des_autres_clubs(): void
    {
        $autre = $this->presidentDe(2);
        DB::table('etudiant')->where('id_utilisateur', $autre->getKey())->update(['niveau' => 'Bac+3']);
        $this->cloturer();

        $this->actingAs($this->admin)->postJson('/api/clubs/1/mandats', ['reprendre' => true])->assertCreated();
        $this->assertDatabaseHas('appartenir', ['id_utilisateur' => $autre->getKey()]);
    }

    public function test_les_variantes_de_president_sont_reconnues(): void
    {
        foreach (['Président', 'présidente', 'Président du club', 'Président(e)', 'Président·e', 'Présidente du bureau', 'Président de l’ADE'] as $fonction) {
            $this->assertTrue(Fonctions::estPresident($fonction), $fonction);
        }
        foreach (['Président d’honneur', 'Ancien président', 'Co-président', 'Vice-président', 'Vice président', null, ''] as $fonction) {
            $this->assertFalse(Fonctions::estPresident($fonction), (string) $fonction);
        }

        $autre = $this->etudiant('BDCC2');
        DB::table('adherer')->insert(['id_club' => 1, 'id_utilisateur' => $autre->getKey(), 'date_adhesion' => '2026-10-01']);
        $this->actingAs($this->admin)
            ->putJson("/api/clubs/1/mandats/{$this->bureau}/membres", ['id_utilisateur' => $autre->getKey(), 'fonction' => 'Président du club'])
            ->assertUnprocessable()->assertJsonValidationErrors('fonction');
    }

    public function test_un_president_voit_aussi_les_activites_publiques_sans_les_budgets_des_autres(): void
    {
        DB::table('adherer')->insert(['id_club' => 2, 'id_utilisateur' => $this->president->getKey(), 'date_adhesion' => '2026-10-01']);
        $sienne = $this->activite(['nom' => 'Sienne'], 1);
        $publique = $this->activite(['nom' => 'Publique'], 2);
        $this->activite(['nom' => 'Secrète', 'statut' => 'en_attente'], 2);

        $liste = collect($this->actingAs($this->president)->getJson('/api/activites')->json('activites'))->keyBy('id_activite');
        $this->assertEqualsCanonicalizing([$sienne, $publique], $liste->keys()->all());
        $this->assertArrayHasKey('budget', $liste[$sienne]);
        $this->assertArrayNotHasKey('budget', $liste[$publique]);
        $this->assertNotContains('participants', $liste[$publique]['actions']);
    }

    public function test_les_listes_de_demandes_ne_lisent_jamais_les_pdf(): void
    {
        ClubCreationRequest::create([
            'applicant_id' => $this->president->getKey(), 'nom' => 'Club Photo', 'categorie' => 'Culturel', 'description' => 'Photo',
            'demande_pdf_name' => 'a.pdf', 'demande_pdf_size' => 4, 'demande_pdf_content' => base64_encode('%PDF-'),
            'trombinoscope' => [], 'statut' => 'en_attente', 'proposed_sponsor_id' => $this->parrain->getKey(),
        ]);
        $requetes = [];
        DB::listen(static function ($requete) use (&$requetes): void {
            $requetes[] = $requete->sql;
        });

        $this->actingAs($this->admin)->getJson('/api/admin/club-requests')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->president)->getJson('/api/club-requests/mine')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->parrain)->getJson('/api/club-requests/sponsor')->assertOk()->assertJsonCount(1, 'data');

        $lectures = array_filter($requetes, static fn (string $sql): bool => str_contains($sql, 'from "club_creation_requests"') && ! str_contains($sql, 'exists') && ! str_contains($sql, 'count('));
        $this->assertNotEmpty($lectures);
        foreach ($lectures as $sql) {
            $this->assertStringNotContainsString('demande_pdf_content', $sql);
            $this->assertStringNotContainsString('select *', $sql);
        }
    }

    public function test_les_envois_s_arretent_avant_la_limite_de_la_base(): void
    {
        $this->mock(EspaceBase::class, function ($mock): void {
            $mock->shouldReceive('accepte')->andReturnFalse();
        });

        $this->proposer()->assertUnprocessable()->assertJsonValidationErrors('stockage');
        $this->assertDatabaseCount('activite', 0);
    }

    public function test_les_apercus_pdf_ne_recoivent_qu_un_seul_en_tete_de_cadre(): void
    {
        $demande = ClubCreationRequest::create([
            'applicant_id' => $this->president->getKey(), 'nom' => 'Club Photo', 'categorie' => 'Culturel', 'description' => 'Photo',
            'demande_pdf_name' => 'a.pdf', 'demande_pdf_size' => 5, 'demande_pdf_content' => base64_encode('%PDF-'), 'trombinoscope' => [], 'statut' => 'en_attente',
        ]);

        $reponse = $this->actingAs($this->admin)->get("/api/club-requests/{$demande->id}/demande-pdf")->assertOk();
        $this->assertSame(['SAMEORIGIN'], $reponse->headers->all('X-Frame-Options'));
        $this->assertCount(1, $reponse->headers->all('Content-Security-Policy'));
    }

    public function test_la_commande_explique_pourquoi_un_president_n_a_pas_ses_droits(): void
    {
        DB::table('club')->where('id_club', 2)->delete();
        $this->artisan('clubs:presidences')->assertSuccessful();

        DB::table('bureau')->where('id_bureau', $this->bureau)->update(['statut_mandat' => 'Actif']);
        DB::table('appartenir')->where('id_bureau', $this->bureau)->update(['fonction' => 'Président du club']);
        $this->artisan('clubs:presidences')->assertFailed();
        $this->artisan('clubs:presidences', ['--corriger' => true])->assertSuccessful();
        $this->proposer()->assertCreated();
    }
}
