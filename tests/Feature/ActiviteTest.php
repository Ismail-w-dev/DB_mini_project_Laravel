<?php

namespace Tests\Feature;

use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ActiviteTest extends TestCase
{
    use RefreshDatabase;

    private User $president;

    private User $responsable;

    private array $proposition;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->president = User::factory()->create();
        $this->responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->proposition = [
            'id_club' => 1, 'nom' => 'Atelier Git', 'description' => 'Initiation',
            'date_activite' => today()->addWeek()->toDateString(), 'lieu' => 'Amphi A',
            'heure_debut' => '09:00', 'heure_fin' => '11:00', 'budget' => 200,
        ];

        // Les tables métier de Supabase sont absentes des migrations.
        DB::statement('CREATE TABLE club (id_club INTEGER PRIMARY KEY, nom TEXT, id_utilisateur TEXT)');
        DB::statement('CREATE TABLE bureau (id_bureau INTEGER PRIMARY KEY, id_club INTEGER,
            statut_mandat TEXT, date_debut_mandat DATE, date_fin_mandat DATE)');
        DB::statement('CREATE TABLE appartenir (id_utilisateur TEXT, id_bureau INTEGER, fonction TEXT)');
        DB::statement('CREATE TABLE adherer (id_utilisateur TEXT, id_club INTEGER)');
        DB::statement('CREATE TABLE activite (id_activite INTEGER PRIMARY KEY, nom TEXT, description TEXT,
            date_activite DATE, heure_debut TIME, heure_fin TIME, budget REAL, lieu TEXT, statut TEXT)');
        DB::statement('CREATE TABLE proposer (id_activite INTEGER, id_club INTEGER)');
        DB::statement('CREATE TABLE decider (id_decision INTEGER PRIMARY KEY, id_activite INTEGER,
            id_utilisateur TEXT, statut_validation TEXT, commentaire TEXT, date_decision DATETIME)');

        DB::table('club')->insert([['id_club' => 1, 'nom' => 'Info'], ['id_club' => 2, 'nom' => 'Arts']]);
        DB::table('bureau')->insert([
            'id_bureau' => 1, 'id_club' => 1, 'statut_mandat' => 'actif',
            'date_debut_mandat' => today()->subMonth()->toDateString(),
        ]);
        DB::table('appartenir')->insert([
            'id_utilisateur' => $this->president->getKey(), 'id_bureau' => 1, 'fonction' => 'Président',
        ]);
    }

    private function proposer(): int
    {
        return $this->actingAs($this->president)->postJson('/api/activites', $this->proposition)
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
        $this->actingAs($this->responsable)->postJson($url, ['statut' => 'validee'])->assertOk();
        $this->assertDatabaseHas('activite', ['id_activite' => $id, 'statut' => 'validee']);
        $this->assertDatabaseHas('decider', ['id_activite' => $id, 'id_utilisateur' => $this->responsable->getKey(), 'statut_validation' => 'validee']);
        $this->postJson($url, ['statut' => 'refusee', 'commentaire' => 'Tardif'])->assertConflict();
        $this->assertDatabaseCount('decider', 1);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->president->getKey()]);
        $this->assertDatabaseCount('admin_messages', 1);
        $this->actingAs($this->president)->putJson("/api/activites/$id", $modif)->assertConflict();
    }

    public function test_refus_avec_motif_et_visibilite(): void
    {
        $id = $this->proposer();
        $url = "/api/activites/$id/decision";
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
        DB::table('bureau')->update(['date_fin_mandat' => today()->subDay()->toDateString()]);
        $this->postJson('/api/activites', $this->proposition)->assertForbidden();
        $this->assertDatabaseCount('activite', 0);
    }

    public function test_acces_etudiant_et_administration(): void
    {
        $this->getJson('/api/activites')->assertUnauthorized();
        $this->actingAs(User::factory()->unverified()->create())->getJson('/api/activites')->assertForbidden();
        $id = $this->proposer();
        $membre = User::factory()->create();
        DB::table('adherer')->insert(['id_utilisateur' => $membre->getKey(), 'id_club' => 1]);
        $this->actingAs($membre)->getJson('/api/activites')->assertJsonCount(0, 'activites');
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $url = "/api/activites/$id/decision";
        $this->actingAs($admin)->postJson($url, ['statut' => 'validee'])->assertForbidden();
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
}
