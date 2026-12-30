<?php

namespace Tests\Feature\Clubs;

use App\Models\ClubBureauRequest;
use App\Models\ClubCreationRequest;
use App\Models\User;
use App\Notifications\AdminCommunicationMail;
use App\Support\AdminRoles;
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

    private User $directeur;

    private User $adjointVieEtudiante;

    private User $responsableVie;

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
        $this->directeur = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATION,
            'admin_role' => AdminRoles::DIRECTEUR,
            'prenom' => 'Omar',
            'nom' => 'Bouattane',
        ]);
        $this->adjointVieEtudiante = User::factory()->create([
            'role' => User::ROLE_ADMINISTRATION,
            'admin_role' => AdminRoles::ADJOINT_VIE_ETUDIANTE,
            'prenom' => 'Nezha',
            'nom' => 'Benmousa',
        ]);
        $this->responsableVie = User::factory()->create([
            'role' => User::ROLE_RESPONSABLE,
            'prenom' => 'Nadia',
            'nom' => 'Bensaid',
        ]);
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
                'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
                'description' => 'Un club dédié à la robotique et aux systèmes embarqués à ENSET.',
                'demande_pdf' => $this->fakePdf(),
                'trombinoscope' => json_encode([
                    ['user_id' => $student->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
                ]),
            ], ['Accept' => 'application/json'])->assertUnprocessable();
        }
    }

    public function test_two_step_club_creation_sponsor_accept_then_student_life_approval_workflow(): void
    {
        Notification::fake();

        $founder = $this->etudiant('BDCC2');
        $vp = $this->etudiant('CCN1');
        $treasurer = $this->etudiant('GLSID1');

        $this->actingAs($founder)->getJson('/api/club-requests/mine')
            ->assertOk()
            ->assertJsonPath('can_submit', true)
            ->assertJsonCount(2, 'sponsors');

        // 1. Founder submits request proposing a professor as sponsor + Demande PDF + Trombinoscope.
        $submit = $this->actingAs($founder)->post('/api/club-requests', [
            'nom' => 'Club IA & Cloud',
            'categorie' => 'Scientifique',
            'email_club' => 'ia.cloud@enset-media.ac.ma',
            'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
            'description' => 'Former les étudiants aux architectures cloud et à l’intelligence artificielle appliquée.',
            'demande_pdf' => $this->fakePdf(),
            'trombinoscope' => json_encode([
                ['user_id' => $founder->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
                ['user_id' => $vp->id_utilisateur, 'fonction' => 'Vice-président', 'photo' => $this->jpegDataUrl()],
                ['user_id' => $treasurer->id_utilisateur, 'fonction' => 'Trésorier', 'photo' => $this->jpegDataUrl()],
            ]),
        ], ['Accept' => 'application/json'])->assertCreated();

        $reqId = (int) $submit->json('data.id');
        $this->assertDatabaseHas('club_creation_requests', [
            'id' => $reqId,
            'statut' => ClubCreationRequest::STATUS_PENDING_SPONSOR,
            'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
        ]);
        $this->assertDatabaseMissing('club', ['nom' => 'Club IA & Cloud']);
        Notification::assertSentTo($this->sponsor, AdminCommunicationMail::class);

        // Student Life cannot approve before the proposed professor accepts sponsorship!
        $this->actingAs($this->adjointVieEtudiante)->postJson("/api/admin/club-requests/{$reqId}/approve", [
            'motif' => 'Tentative prématurée avant accord du parrain.',
        ])->assertConflict();

        // Another professor cannot accept sponsorship on behalf of the proposed professor.
        $this->actingAs($this->otherSponsor)->postJson("/api/club-requests/{$reqId}/sponsor-accept")
            ->assertForbidden();

        // 2. Proposed professor sees request, inspects PDF, and accepts sponsorship -> forwards to Student Life.
        $this->actingAs($this->sponsor)->getJson('/api/club-requests/sponsor')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reqId);

        $this->actingAs($this->sponsor)->get("/api/club-requests/{$reqId}/demande-pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

        $this->actingAs($this->sponsor)->postJson("/api/club-requests/{$reqId}/sponsor-accept")
            ->assertOk()
            ->assertJsonPath('data.statut', ClubCreationRequest::STATUS_PENDING)
            ->assertJsonPath('data.sponsor.id', $this->sponsor->id_utilisateur);

        // 3. Deputy Director for Student Life (Pr. Nezha Benmousa) receives demande + trombinoscope and approves.
        $this->actingAs($this->adjointVieEtudiante)->getJson('/api/admin/club-requests')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reqId)
            ->assertJsonCount(3, 'data.0.trombinoscope');

        $this->actingAs($this->adjointVieEtudiante)->get("/api/club-requests/{$reqId}/trombinoscope-pdf?download=1")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Approval automatically uses the accepted sponsor (no need to re-pass sponsor_id).
        $approve = $this->actingAs($this->adjointVieEtudiante)->postJson("/api/admin/club-requests/{$reqId}/approve", [
            'motif' => 'Projet structuré, équipe motivée et parrainage validé.',
            'signature' => $this->jpegDataUrl(),
        ])->assertOk()
            ->assertJsonPath('data.statut', ClubCreationRequest::STATUS_APPROVED)
            ->assertJsonPath('data.sponsor.id', $this->sponsor->id_utilisateur);

        $clubId = (int) $approve->json('data.created_club_id');
        $this->assertGreaterThan(0, $clubId);
        $this->assertDatabaseHas('club', ['id_club' => $clubId, 'nom' => 'Club IA & Cloud', 'id_utilisateur' => $this->sponsor->id_utilisateur]);
        $this->assertDatabaseHas('adherer', ['id_club' => $clubId, 'id_utilisateur' => $founder->id_utilisateur]);
        $this->assertDatabaseCount('user_photos', 3);

        // Public /api/trombinoscopes now includes the newly approved club & its 3 bureau members!
        $trombi = $this->actingAs($founder)->getJson('/api/trombinoscopes')->assertOk();
        $createdClubEntry = collect($trombi->json('clubs'))->firstWhere('id', $clubId);
        $this->assertNotNull($createdClubEntry);
        $this->assertCount(3, $createdClubEntry['bureau']);

        // Signed approval PDF is generated, viewable inline in-app, and downloadable.
        $pdfRes = $this->actingAs($this->adjointVieEtudiante)->get("/api/club-requests/{$reqId}/approval-pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->assertStringStartsWith('%PDF-', (string) $pdfRes->getContent());

        // 4. One-click Send delivers email with PDF attachment + in-app message.
        $this->actingAs($this->adjointVieEtudiante)->postJson("/api/admin/club-requests/{$reqId}/send-approval")
            ->assertOk()
            ->assertJsonPath('data.statut', ClubCreationRequest::STATUS_APPROVED);

        $this->assertNotNull(ClubCreationRequest::find($reqId)->approval_sent_at);
        $this->assertDatabaseHas('admin_message_attachments', ['mime_type' => 'application/pdf']);
        $this->assertStringStartsWith('%PDF-', base64_decode((string) DB::table('admin_message_attachments')->value('content'), true));
        Notification::assertSentTo($founder, AdminCommunicationMail::class);
    }

    public function test_sponsor_can_refuse_sponsorship_and_responsable_vie_estudiantine_can_decide_after_sponsor_accepts(): void
    {
        Notification::fake();

        $founderA = $this->etudiant('GLSID2');
        $reqRefused = (int) $this->actingAs($founderA)->post('/api/club-requests', [
            'nom' => 'Club Refus Parrain',
            'categorie' => 'Culturel',
            'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
            'description' => 'Proposition de club culturel pour tester le refus du parrain proposé.',
            'demande_pdf' => $this->fakePdf(),
            'trombinoscope' => json_encode([
                ['user_id' => $founderA->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
            ]),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->sponsor)->postJson("/api/club-requests/{$reqRefused}/sponsor-refuse", [
            'motif' => 'Je parraine déjà deux clubs cette année universitaire.',
        ])->assertOk()->assertJsonPath('data.statut', ClubCreationRequest::STATUS_REJECTED_SPONSOR);
        $this->assertDatabaseMissing('club', ['nom' => 'Club Refus Parrain']);

        // Second request: sponsor accepts, then Responsable Vie Estudiantine refuses with reason via /api/club-requests/...
        $founderB = $this->etudiant('CCN2');
        $reqB = (int) $this->actingAs($founderB)->post('/api/club-requests', [
            'nom' => 'Club Refus Vie Etudiante',
            'categorie' => 'Culturel',
            'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
            'description' => 'Proposition de club culturel pour tester le refus par la Vie étudiante.',
            'demande_pdf' => $this->fakePdf(),
            'trombinoscope' => json_encode([
                ['user_id' => $founderB->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->jpegDataUrl()],
            ]),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $this->actingAs($this->sponsor)->postJson("/api/club-requests/{$reqB}/sponsor-accept")->assertOk();

        $this->actingAs($this->responsableVie)->getJson('/api/club-requests/review')
            ->assertOk()
            ->assertJsonPath('data.0.id', $reqB);

        $this->actingAs($this->responsableVie)->postJson("/api/club-requests/{$reqB}/refuse", [
            'motif' => 'Un club similaire couvre déjà cette thématique.',
        ])->assertOk()->assertJsonPath('data.statut', ClubCreationRequest::STATUS_REJECTED);

        $this->assertDatabaseMissing('club', ['nom' => 'Club Refus Vie Etudiante']);
        Notification::assertSentTo($founderB, AdminCommunicationMail::class);
    }

    public function test_president_proposes_bureau_change_and_administration_approval_updates_public_bureau(): void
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

        // Direct manual bureau editing remains strictly Admin-only (forbidden for President, Sponsor & Responsable Vie).
        $this->actingAs($president)->putJson("/api/clubs/1/mandats/{$bureauId}/membres", [
            'id_utilisateur' => $ordinaryMember->id_utilisateur,
            'fonction' => 'Secrétaire général',
        ])->assertForbidden();
        $this->actingAs($this->sponsor)->putJson("/api/clubs/1/mandats/{$bureauId}/membres", [
            'id_utilisateur' => $ordinaryMember->id_utilisateur,
            'fonction' => 'Secrétaire général',
        ])->assertForbidden();
        $this->actingAs($this->responsableVie)->putJson("/api/clubs/1/mandats/{$bureauId}/membres", [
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

        // President submits bureau change (trombinoscope alone) to the administration.
        $reqId = (int) $this->actingAs($president)->postJson('/api/clubs/1/bureau-requests', $payload)
            ->assertCreated()
            ->json('id');
        Notification::assertSentTo($this->adjointVieEtudiante, AdminCommunicationMail::class);
        Notification::assertNotSentTo($this->responsableVie, AdminCommunicationMail::class);

        // Other sponsor cannot decide; club president cannot self-approve.
        $this->actingAs($this->otherSponsor)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Tentative'])->assertNotFound();
        $this->actingAs($president)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Auto-validation'])->assertForbidden();

        $this->actingAs($this->sponsor)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Avis du parrain'])->assertForbidden();
        $this->actingAs($this->responsableVie)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", ['motif' => 'Avis du responsable'])->assertForbidden();

        // The administration approves -> bureau & public /trombinoscopes update automatically!
        $this->actingAs($this->adjointVieEtudiante)->postJson("/api/clubs/1/bureau-requests/{$reqId}/approve", [
            'motif' => 'Nouvelle équipe validée.',
        ])->assertOk();
        Notification::assertSentTo($this->sponsor, AdminCommunicationMail::class);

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
