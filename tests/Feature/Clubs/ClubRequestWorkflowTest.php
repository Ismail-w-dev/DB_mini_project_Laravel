<?php

namespace Tests\Feature\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\ClubCreationRequest;
use App\Models\User;
use App\Notifications\AdminCommunicationMail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class ClubRequestWorkflowTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $admin;

    private User $sponsor;

    private User $otherSponsor;

    private string $tinyJpegBase64;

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
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION, 'prenom' => 'Karim', 'nom' => 'Ouahbi']);
        $this->sponsor = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN, 'prenom' => 'Samira', 'nom' => 'El Idrissi']);
        $this->otherSponsor = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN, 'prenom' => 'Hassan', 'nom' => 'Kabbaj']);
        DB::table('marrain_parrain')->insert([
            ['id_utilisateur' => $this->sponsor->id_utilisateur, 'departement' => 'Génie informatique'],
            ['id_utilisateur' => $this->otherSponsor->id_utilisateur, 'departement' => 'Génie mécanique'],
        ]);

        // Minimal valid 1x1 JPEG for photo & optional signature tests (works without GD).
        $this->tinyJpegBase64 = '/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
    }

    private function jpegDataUrl(): string
    {
        return 'data:image/jpeg;base64,'.$this->tinyJpegBase64;
    }

    private function fakePdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('demande-club.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    }

    public function test_only_second_year_engineering_students_can_submit_club_creation_request(): void
    {
        foreach (['BDCC1', 'BDCC3', 'SDIA1', 'SDIA2', 'LE-SEG2'] as $niveau) {
            $student = $this->etudiant($niveau);
            $this->actingAs($student)->getJson('/api/club-requests/mine')
                ->assertOk()
                ->assertJsonPath('can_submit', false);

            $this->actingAs($student)->post('/api/club-requests', [
                'nom' => 'Club Robotique',
                'categorie' => 'Scientifique',
                'description' => 'Un club dédié à la robotique et aux systèmes embarqués à ENSET.',
                'demande_pdf' => $this->fakePdf(),
                'trombinoscope' => json_encode([
                    ['user_id' => $student->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
                ]),
            ], ['Accept' => 'application/json'])->assertUnprocessable();
        }
    }

    public function test_full_club_creation_approval_signed_pdf_and_one_click_send_workflow(): void
    {
        Notification::fake();

        $founder = $this->etudiant('BDCC2');
        $vp = $this->etudiant('CCN1');
        $treasurer = $this->etudiant('GLSID1');

        $this->actingAs($founder)->getJson('/api/club-requests/mine')
            ->assertOk()
            ->assertJsonPath('can_submit', true);

        // 1. Founder submits PDF demande + interactive trombinoscope at once.
        $submit = $this->actingAs($founder)->post('/api/club-requests', [
            'nom' => 'Club IA & Cloud',
            'categorie' => 'Scientifique',
            'email_club' => 'ia.cloud@enset-media.ac.ma',
            'description' => 'Former les étudiants aux architectures cloud et à l’intelligence artificielle appliquée.',
            'demande_pdf' => $this->fakePdf(),
            'trombinoscope' => json_encode([
                ['user_id' => $founder->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
                ['user_id' => $vp->id_utilisateur, 'fonction' => 'Vice-président', 'photo' => $this->jpegDataUrl()],
                ['user_id' => $treasurer->id_utilisateur, 'fonction' => 'Trésorier', 'photo' => $this->jpegDataUrl()],
            ]),
        ], ['Accept' => 'application/json'])->assertCreated();

        $reqId = (int) $submit->json('data.id');
        $this->assertDatabaseHas('club_creation_requests', ['id' => $reqId, 'statut' => ClubCreationRequest::STATUS_PENDING]);
        $this->assertDatabaseMissing('club', ['nom' => 'Club IA & Cloud']);

        // 2. Admin receives demande + trombinoscope together and can preview inline PDF.
        $this->actingAs($this->admin)->getJson('/api/admin/club-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reqId)
            ->assertJsonCount(3, 'data.0.trombinoscope');

        $this->actingAs($this->admin)->get("/api/club-requests/{$reqId}/demande-pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->actingAs($this->admin)->get("/api/club-requests/{$reqId}/trombinoscope-pdf?download=1")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // 3. Approval requires both motif and mandatory Marraine/Parrain.
        $this->actingAs($this->admin)->postJson("/api/admin/club-requests/{$reqId}/approve", [
            'motif' => 'Projet solide et conforme au règlement.',
        ])->assertUnprocessable()->assertJsonValidationErrors('sponsor_id');

        // 4. Admin approves with motif + sponsor + optional signature image -> creates club, bureau, photos, and signed PDF.
        $approve = $this->actingAs($this->admin)->postJson("/api/admin/club-requests/{$reqId}/approve", [
            'motif' => 'Projet structuré, équipe motivée et conforme au règlement intérieur.',
            'sponsor_id' => $this->sponsor->id_utilisateur,
            'signature' => $this->jpegDataUrl(),
        ])->assertOk()
            ->assertJsonPath('data.statut', ClubCreationRequest::STATUS_APPROVED)
            ->assertJsonPath('data.sponsor.id', $this->sponsor->id_utilisateur);

        $clubId = (int) $approve->json('data.created_club_id');
        $this->assertGreaterThan(0, $clubId);
        $this->assertDatabaseHas('club', ['id_club' => $clubId, 'nom' => 'Club IA & Cloud', 'id_utilisateur' => $this->sponsor->id_utilisateur]);
        $this->assertDatabaseCount('user_photos', 3);

        // Public /api/trombinoscopes now includes the newly approved club & its 3 bureau members!
        $trombi = $this->actingAs($founder)->getJson('/api/trombinoscopes')->assertOk();
        $createdClubEntry = collect($trombi->json('clubs'))->firstWhere('id', $clubId);
        $this->assertNotNull($createdClubEntry);
        $this->assertCount(3, $createdClubEntry['bureau']);

        // Signed approval PDF is generated, viewable inline in-app, and downloadable.
        $pdfRes = $this->actingAs($this->admin)->get("/api/club-requests/{$reqId}/approval-pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());

        // 5. Admin clicks one-click Send -> sends email with PDF attachment + in-app message.
        $this->actingAs($this->admin)->postJson("/api/admin/club-requests/{$reqId}/send-approval")
            ->assertOk()
            ->assertJsonPath('data.statut', ClubCreationRequest::STATUS_APPROVED);

        $this->assertNotNull(ClubCreationRequest::find($reqId)->approval_sent_at);
        $this->assertDatabaseHas('admin_message_attachments', ['mime_type' => 'application/pdf']);
        Notification::assertSentTo($founder, AdminCommunicationMail::class);
    }

    public function test_admin_can_refuse_club_creation_request_with_motif(): void
    {
        Notification::fake();

        $founder = $this->etudiant('GLSID2');
        $reqId = (int) $this->actingAs($founder)->post('/api/club-requests', [
            'nom' => 'Club Test Refus',
            'categorie' => 'Culturel',
            'description' => 'Proposition de club culturel pour tester le refus motivé.',
            'demande_pdf' => $this->fakePdf(),
            'trombinoscope' => json_encode([
                ['user_id' => $founder->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
            ]),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->admin)->postJson("/api/admin/club-requests/{$reqId}/refuse", [
            'motif' => 'Un club similaire couvre déjà cette thématique.',
        ])->assertOk()->assertJsonPath('data.statut', ClubCreationRequest::STATUS_REJECTED);

        $this->assertDatabaseMissing('club', ['nom' => 'Club Test Refus']);
        Notification::assertSentTo($founder, AdminCommunicationMail::class);
    }

    public function test_president_proposes_bureau_change_and_sponsor_approval_updates_public_bureau(): void
    {
        Notification::fake();

        // Assign sponsor to existing club #1 and create active bureau with president + old treasurer.
        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => $this->sponsor->id_utilisateur]);
        $president = $this->presidentDe(1);
        $oldTreasurer = $this->etudiant('CCN1');
        $newTreasurer = $this->etudiant('GIL1');
        $ordinaryMember = $this->etudiant('BDCC1');
        $bureauId = (int) DB::table('bureau')->where('id_club', 1)->value('id_bureau');
        DB::table('adherer')->insert([
            ['id_club' => 1, 'id_utilisateur' => $president->id_utilisateur, 'date_adhesion' => '2026-10-01'],
            ['id_club' => 1, 'id_utilisateur' => $oldTreasurer->id_utilisateur, 'date_adhesion' => '2026-10-01'],
            ['id_club' => 1, 'id_utilisateur' => $ordinaryMember->id_utilisateur, 'date_adhesion' => '2026-10-01'],
        ]);
        DB::table('appartenir')->insert([
            'id_bureau' => $bureauId,
            'id_utilisateur' => $oldTreasurer->id_utilisateur,
            'fonction' => 'Trésorier',
        ]);

        // Direct manual bureau editing remains strictly Admin-only (forbidden for President & Sponsor).
        $this->actingAs($president)->putJson("/api/clubs/1/mandats/{$bureauId}/membres", [
            'id_utilisateur' => $ordinaryMember->id_utilisateur,
            'fonction' => 'Secrétaire général',
        ])->assertForbidden();
        $this->actingAs($this->sponsor)->putJson("/api/clubs/1/mandats/{$bureauId}/membres", [
            'id_utilisateur' => $ordinaryMember->id_utilisateur,
            'fonction' => 'Secrétaire général',
        ])->assertForbidden();

        // Non-president member cannot submit a bureau change request.
        $payload = [
            'note' => 'Remplacement du trésorier suite à indisponibilité.',
            'trombinoscope' => [
                ['user_id' => $president->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
                ['user_id' => $newTreasurer->id_utilisateur, 'fonction' => 'Trésorier', 'photo' => $this->jpegDataUrl()],
            ],
        ];
        $this->actingAs($ordinaryMember)->postJson('/api/clubs/1/bureau-requests', $payload)->assertForbidden();
        $this->actingAs($this->sponsor)->postJson('/api/clubs/1/bureau-requests', $payload)->assertForbidden();

        // President submits bureau change (trombinoscope alone) to Marraine/Parrain.
        $reqId = (int) $this->actingAs($president)->postJson('/api/clubs/1/bureau-requests', $payload)
            ->assertCreated()
            ->json('id');
        Notification::assertSentTo($this->sponsor, AdminCommunicationMail::class);

        // Other sponsor cannot decide; club president cannot self-approve.
        $this->actingAs($this->otherSponsor)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Tentative'])->assertNotFound();
        $this->actingAs($president)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Auto-validation'])->assertForbidden();

        // Assigned Marraine/Parrain approves -> bureau & public /trombinoscopes update automatically!
        $this->actingAs($this->sponsor)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", [
            'motif' => 'Nouvelle équipe validée.',
        ])->assertOk();

        $this->assertDatabaseHas('club_bureau_requests', ['id' => $reqId, 'statut' => ClubBureauRequest::STATUS_APPROVED]);
        $this->assertDatabaseMissing('appartenir', ['id_bureau' => $bureauId, 'id_utilisateur' => $oldTreasurer->id_utilisateur]);
        $this->assertDatabaseHas('appartenir', ['id_bureau' => $bureauId, 'id_utilisateur' => $newTreasurer->id_utilisateur, 'fonction' => 'Trésorier']);
        $this->assertDatabaseHas('adherer', ['id_club' => 1, 'id_utilisateur' => $newTreasurer->id_utilisateur]);

        $trombi = $this->actingAs($president)->getJson('/api/trombinoscopes')->assertOk();
        $club1 = collect($trombi->json('clubs'))->firstWhere('id', 1);
        $ids = array_column($club1['bureau'], 'id');
        $this->assertContains($newTreasurer->id_utilisateur, $ids);
        $this->assertNotContains($oldTreasurer->id_utilisateur, $ids);
    }
}
