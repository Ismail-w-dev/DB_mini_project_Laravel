<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class CompteRenduTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $president;

    private User $responsable;

    private User $admin;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();
        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        DB::statement('CREATE TABLE IF NOT EXISTS etudiant (id_utilisateur TEXT PRIMARY KEY, apogee TEXT, niveau TEXT)');
        $this->creerTablesMetier();

        $this->president = $this->presidentDe(1);
        $this->responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
    }

    public function test_president_envoie_compte_rendu_et_liste_des_presents_a_l_administration(): void
    {
        // Upcoming activity: report cannot be sent yet.
        $future = $this->activite(['statut' => 'validee', 'date_activite' => today()->addDays(5)->toDateString()]);
        $this->actingAs($this->president)->getJson("/api/activites/{$future}/compte-rendu")
            ->assertOk()
            ->assertJsonPath('terminee', false)
            ->assertJsonPath('can_submit', false);

        $this->actingAs($this->president)->postJson("/api/activites/{$future}/compte-rendu", [
            'summary' => 'Compte rendu envoyé trop tôt avant la fin de activité.',
            'present_student_ids' => [],
        ])->assertConflict();

        // Ended activity: president can submit the report and list of present students.
        $passee = $this->activite([
            'nom' => 'Hackathon IA',
            'statut' => 'validee',
            'date_activite' => today()->subDay()->toDateString(),
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
        ]);

        $present1 = $this->etudiant();
        $absent = $this->etudiant();
        $walkIn = $this->etudiant();

        DB::table('etudiant')->where('id_utilisateur', $present1->getKey())->update(['apogee' => '22100001', 'niveau' => '2e année cycle ingénieur']);
        DB::table('etudiant')->where('id_utilisateur', $absent->getKey())->update(['apogee' => '22100002', 'niveau' => '1re année cycle ingénieur']);
        DB::table('etudiant')->where('id_utilisateur', $walkIn->getKey())->update(['apogee' => '22100003', 'niveau' => '2e année cycle ingénieur']);
        DB::table('participer')->insert([
            ['id_activite' => $passee, 'id_utilisateur' => $present1->getKey()],
            ['id_activite' => $passee, 'id_utilisateur' => $absent->getKey()],
        ]);

        // Activity index flags that a compte rendu is expected.
        $listBefore = $this->actingAs($this->president)->getJson("/api/activites?id={$passee}")->assertOk();
        $listBefore->assertJsonPath('activites.0.compte_rendu_attendu', true)
            ->assertJsonPath('activites.0.compte_rendu', null);
        $this->assertContains('compte_rendu', $listBefore->json('activites.0.actions'));

        // Other roles cannot submit the club's report.
        $otherPresident = $this->presidentDe(2);
        foreach ([$otherPresident, $present1, $this->responsable, $this->admin] as $unauthorized) {
            $this->actingAs($unauthorized)->postJson("/api/activites/{$passee}/compte-rendu", [
                'summary' => 'Tentative non autorisée de dépôt de compte rendu.',
                'present_student_ids' => [$present1->getKey()],
            ])->assertForbidden();
        }

        // Candidate search finds walk-in student by Apogée or name.
        $this->actingAs($this->president)->getJson("/api/activites/{$passee}/compte-rendu/candidats?q=22100003")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $walkIn->getKey());

        // Validation enforces min length on summary.
        $this->actingAs($this->president)->postJson("/api/activites/{$passee}/compte-rendu", [
            'summary' => 'Trop court',
            'present_student_ids' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('summary');

        // President submits full compte rendu + present students (present1 + walkIn, excluding absent).
        $res = $this->actingAs($this->president)->postJson("/api/activites/{$passee}/compte-rendu", [
            'summary' => 'Excellente participation des étudiants tout au long de la journée de hackathon.',
            'outcomes' => '5 prototypes fonctionnels présentés devant le jury.',
            'issues' => 'Prévoir plus de multiprises électriques la prochaine fois.',
            'actual_cost' => 1450.5,
            'present_student_ids' => [$present1->getKey(), $walkIn->getKey()],
        ])->assertCreated();

        $res->assertJsonPath('report.present_count', 2)
            ->assertJsonPath('report.actual_cost', 1450.5);

        // Participation table is synced to match the exact present students.
        $this->assertEqualsCanonicalizing(
            [$present1->getKey(), $walkIn->getKey()],
            DB::table('participer')->where('id_activite', $passee)->pluck('id_utilisateur')->all(),
        );

        // Administration receives an official notification with summary + student list.
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->admin->getKey()]);
        $msg = DB::table('admin_messages')->latest('id')->first();
        $this->assertStringContainsString('Hackathon IA', (string) $msg->subject);
        $this->assertStringContainsString($present1->prenom.' '.$present1->nom, (string) $msg->body);
        $this->assertStringContainsString($walkIn->prenom.' '.$walkIn->nom, (string) $msg->body);
        $this->assertStringNotContainsString($absent->prenom.' '.$absent->nom, (string) $msg->body);

        // Audit log recorded.
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'activite.compte_rendu_envoye',
            'target_type' => 'activite',
            'target_id' => (string) $passee,
        ]);

        // Activity list now shows the submitted status; Administration can read it in both /activites and /admin/activity-reports.
        $this->actingAs($this->president)->getJson("/api/activites?id={$passee}")
            ->assertOk()
            ->assertJsonPath('activites.0.compte_rendu_attendu', false)
            ->assertJsonPath('activites.0.compte_rendu.present_count', 2);

        $this->actingAs($this->admin)->getJson('/api/admin/activity-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.activite_nom', 'Hackathon IA')
            ->assertJsonPath('data.0.present_count', 2);

        // Updating before archive works (200), then archiving locks further edits (409) while keeping read access.
        $this->actingAs($this->president)->postJson("/api/activites/{$passee}/compte-rendu", [
            'summary' => 'Version mise à jour du compte rendu avec précision sur le jury et les récompenses.',
            'present_student_ids' => [$present1->getKey()],
        ])->assertOk()->assertJsonPath('report.present_count', 1);

        DB::table('activite')->where('id_activite', $passee)->update(['statut' => 'archivee']);
        $this->actingAs($this->president)->postJson("/api/activites/{$passee}/compte-rendu", [
            'summary' => 'Tentative après archivage qui doit être refusée par le serveur.',
            'present_student_ids' => [$present1->getKey()],
        ])->assertConflict();

        $this->actingAs($this->admin)->getJson("/api/activites/{$passee}/compte-rendu")
            ->assertOk()
            ->assertJsonPath('can_submit', false)
            ->assertJsonPath('report.present_count', 1);
    }
}
