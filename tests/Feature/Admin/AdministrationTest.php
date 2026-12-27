<?php

namespace Tests\Feature\Admin;

use App\Enums\SanctionCapability;
use App\Models\User;
use App\Notifications\AdminCommunicationMail;
use App\Support\AnneeUniversitaire;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();

        if (! Schema::hasTable('etudiant')) {
            Schema::create('etudiant', function (Blueprint $table) {
                $table->foreignUuid('id_utilisateur')->primary();
                $table->string('apogee', 50);
                $table->string('niveau', 50)->nullable();
            });
        }

        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->admin = User::factory()->create([
            'prenom' => 'Karim',
            'nom' => 'Ouahbi',
            'email' => 'admin@enset.test',
            'role' => User::ROLE_ADMINISTRATION,
        ]);

        $this->student = User::factory()->create([
            'prenom' => 'Salma',
            'nom' => 'Alaoui',
            'email' => 'salma.alaoui-etu@etu.univh2c.ma',
            'role' => User::ROLE_ETUDIANT,
        ]);
    }

    public function test_only_administration_role_can_access_admin_endpoints(): void
    {
        $responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);

        foreach ([$this->student, $responsable, $parrain] as $nonAdmin) {
            $this->actingAs($nonAdmin)->getJson('/api/admin/overview')->assertForbidden();
            $this->actingAs($nonAdmin)->getJson('/api/admin/users')->assertForbidden();
            $this->actingAs($nonAdmin)->postJson('/api/admin/messages', [
                'audience_type' => 'all',
                'sender_name' => 'Direction ENSET',
                'category' => 'officiel',
                'subject' => 'Test',
                'body' => 'Message non autorisé.',
            ])->assertForbidden();
        }

        $this->actingAs($this->admin)->getJson('/api/admin/overview')->assertOk();
    }

    public function test_administration_cannot_suspend_self_or_other_administrators(): void
    {
        $otherAdmin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);

        foreach ([$this->admin, $otherAdmin] as $protected) {
            $this->actingAs($this->admin)
                ->postJson("/api/admin/users/{$protected->id_utilisateur}/sanctions", [
                    'type' => 'suspension',
                    'duration' => '24h',
                    'reason' => 'Test protection administrateur',
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('user');
        }
    }

    public function test_user_temporary_and_permanent_suspension_blocks_access_and_sends_coupled_notice(): void
    {
        // Student logs in first and holds an active session.
        $this->postJson('/api/login', ['email' => $this->student->email, 'password' => 'password'])->assertOk();
        $this->getJson('/api/user')->assertOk();
        $studentSession = session()->all();

        // Admin suspends student for 24h.
        $this->app['auth']->forgetGuards();
        $res = $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/sanctions", [
                'type' => 'suspension',
                'duration' => '24h',
                'reason' => 'Comportement non conforme au règlement intérieur.',
            ])
            ->assertCreated();

        $sanctionId = $res->json('data.id');

        // Coupled email + in-app message were both created.
        Notification::assertSentTo($this->student, AdminCommunicationMail::class);
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->student->id_utilisateur]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.suspended', 'target_id' => $this->student->id_utilisateur]);

        // Active authenticated session is immediately blocked with account_suspended.
        $this->app['auth']->forgetGuards();
        $this->withSession($studentSession)
            ->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('code', 'account_suspended');

        // Suspended student cannot log in either.
        $this->postJson('/api/login', ['email' => $this->student->email, 'password' => 'password'])
            ->assertForbidden();

        // After 25 hours, temporary suspension expires automatically.
        $this->flushSession();
        $this->travel(25)->hours();
        $this->postJson('/api/login', ['email' => $this->student->email, 'password' => 'password'])->assertOk();

        // Permanent suspension can be lifted by admin.
        $this->app['auth']->forgetGuards();
        $permId = $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/sanctions", [
                'type' => 'suspension',
                'duration' => 'permanent',
                'reason' => 'Suspension définitive de test.',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($this->admin)
            ->deleteJson("/api/admin/user-sanctions/{$permId}")
            ->assertOk();

        $this->postJson('/api/logout');
        $this->postJson('/api/login', ['email' => $this->student->email, 'password' => 'password'])->assertOk();
        $this->assertNotSame($sanctionId, $permId);
    }

    public function test_granular_user_restriction_disallows_specific_capability_only(): void
    {
        $sanctionId = $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/sanctions", [
                'type' => 'restriction',
                'capabilities' => [SanctionCapability::EditProfile->value, SanctionCapability::ProposeActivity->value],
                'duration' => '7d',
                'reason' => 'Enquête administrative en cours.',
            ])
            ->assertCreated()
            ->json('data.id');

        // Student can STILL log in and read /api/user (which exposes active_restrictions).
        $this->actingAs($this->student)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.active_restrictions.0.key', SanctionCapability::EditProfile->value);

        // Specifically disallowed from editing profile or requesting email change.
        $this->actingAs($this->student)
            ->putJson('/api/account/profile', [
                'prenom' => 'Autre', 'nom' => 'Nom', 'current_password' => 'password',
            ])
            ->assertForbidden();

        $this->actingAs($this->student)
            ->postJson('/api/account/email', [
                'email' => 'salma.autre-etu@etu.univh2c.ma', 'current_password' => 'password',
            ])
            ->assertForbidden();

        // Revoking the restriction restores access immediately.
        $this->actingAs($this->admin)->deleteJson("/api/admin/user-sanctions/{$sanctionId}")->assertOk();

        $this->actingAs($this->student)
            ->putJson('/api/account/profile', [
                ...$this->student->only('prenom', 'nom'), 'tel' => '06 11 22 33 44', 'current_password' => 'password',
            ])
            ->assertOk();
    }

    public function test_coupled_broadcast_email_and_in_app_messaging_with_professional_sender_and_inbox(): void
    {
        $otherStudent = User::factory()->create([
            'email' => 'youssef.tazi-etu@etu.univh2c.ma',
            'role' => User::ROLE_ETUDIANT,
        ]);

        // Broadcast to everyone under an institutional display name.
        $this->actingAs($this->admin)
            ->postJson('/api/admin/messages', [
                'audience_type' => 'all',
                'sender_name' => 'Direction de l’ENSET Mohammedia',
                'category' => 'officiel',
                'subject' => 'Rentrée universitaire et clubs',
                'body' => 'Bienvenue à tous les étudiants pour cette nouvelle année.',
            ])
            ->assertCreated()
            ->assertJsonPath('data.recipients_count', 3);

        // Email was automatically dispatched with the professional sender display name.
        Notification::assertSentTo($this->student, AdminCommunicationMail::class, function (AdminCommunicationMail $mail) {
            $rendered = $mail->toMail($this->student);

            return $rendered->from[1] === 'Direction de l’ENSET Mohammedia'
                && str_contains($rendered->subject, 'Rentrée universitaire et clubs');
        });
        Notification::assertSentTo($otherStudent, AdminCommunicationMail::class);

        // Student sees the unread message in their in-app inbox.
        $inbox = $this->actingAs($this->student)
            ->getJson('/api/messages')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.sender_name', 'Direction de l’ENSET Mohammedia');

        $recipientRowId = $inbox->json('data.0.id');

        // IDOR protection: another student cannot mark someone else's message row as read.
        $this->actingAs($otherStudent)->postJson("/api/messages/{$recipientRowId}/read")->assertNotFound();

        // Owner marks it read -> unread count drops to 0 and admin sees read_count = 1.
        $this->actingAs($this->student)->postJson("/api/messages/{$recipientRowId}/read")->assertOk();
        $this->actingAs($this->student)->getJson('/api/messages')->assertJsonPath('unread_count', 0);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/messages')
            ->assertOk()
            ->assertJsonPath('data.0.read_count', 1)
            ->assertJsonPath('data.0.recipients_count', 3);
    }

    public function test_club_suspension_restriction_and_stakeholder_notification(): void
    {
        Schema::create('club', function (Blueprint $table) {
            $table->id('id_club');
            $table->string('nom');
            $table->string('categorie')->nullable();
            $table->string('email_club')->nullable();
            $table->date('date_creation')->nullable();
            $table->uuid('id_utilisateur')->nullable();
        });
        Schema::create('adherer', function (Blueprint $table) {
            $table->unsignedBigInteger('id_club');
            $table->uuid('id_utilisateur');
        });

        $parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN, 'email' => 'parrain@enset.test']);
        $clubId = DB::table('club')->insertGetId([
            'nom' => 'Club Robotique',
            'categorie' => 'Scientifique',
            'id_utilisateur' => $parrain->id_utilisateur,
        ], 'id_club');
        DB::table('adherer')->insert(['id_club' => $clubId, 'id_utilisateur' => $this->student->id_utilisateur]);

        $sanctionId = $this->actingAs($this->admin)
            ->postJson("/api/admin/clubs/{$clubId}/sanctions", [
                'type' => 'restriction',
                'capabilities' => [SanctionCapability::BookRoom->value],
                'duration' => '72h',
                'reason' => 'Salle laissée non rangée après atelier.',
            ])
            ->assertCreated()
            ->json('data.id');

        Notification::assertSentTo($parrain, AdminCommunicationMail::class);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/clubs')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'restricted')
            ->assertJsonPath('data.0.sanctions.0.capabilities.0', SanctionCapability::BookRoom->value);

        $this->actingAs($this->admin)->deleteJson("/api/admin/club-sanctions/{$sanctionId}")->assertOk();
        $this->actingAs($this->admin)->getJson('/api/admin/clubs')->assertJsonPath('data.0.status', 'active');
    }

    public function test_admin_can_verify_email_trigger_reset_publish_announcement_and_view_audit_logs(): void
    {
        $unverified = User::factory()->unverified()->create(['email' => 'nouveau.etu-etu@etu.univh2c.ma']);

        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$unverified->id_utilisateur}/verify-email")
            ->assertOk();
        $this->assertTrue($unverified->fresh()->hasVerifiedEmail());

        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/force-password-reset")
            ->assertOk();
        Notification::assertSentTo($this->student, ResetPassword::class);

        $this->actingAs($this->admin)
            ->postJson('/api/admin/announcement', [
                'title' => 'Période d’examens',
                'body' => 'Suspension temporaire des événements festifs.',
                'level' => 'warning',
            ])
            ->assertCreated();

        $this->actingAs($this->student)
            ->getJson('/api/announcement')
            ->assertOk()
            ->assertJsonPath('data.title', 'Période d’examens');

        $this->actingAs($this->admin)->deleteJson('/api/admin/announcement')->assertOk();
        $this->actingAs($this->student)->getJson('/api/announcement')->assertJsonPath('data', null);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/audit-logs')
            ->assertOk()
            ->assertJsonFragment(['action' => 'user.email_verified_by_admin'])
            ->assertJsonFragment(['action' => 'announcement.published']);
    }

    public function test_forced_reset_says_so_when_a_link_was_just_sent_instead_of_claiming_success(): void
    {
        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/force-password-reset")
            ->assertOk();
        Notification::assertSentToTimes($this->student, ResetPassword::class, 1);

        // Within the broker's throttle window no e-mail would go out, so the admin must be told.
        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/force-password-reset")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user');
        Notification::assertSentToTimes($this->student, ResetPassword::class, 1);

        $this->travel(config('auth.passwords.users.throttle') + 1)->seconds();

        $this->actingAs($this->admin)
            ->postJson("/api/admin/users/{$this->student->id_utilisateur}/force-password-reset")
            ->assertOk();
        Notification::assertSentToTimes($this->student, ResetPassword::class, 2);
    }

    public function test_user_directory_lists_every_account_regardless_of_the_table_filters(): void
    {
        User::factory()->count(3)->create(['role' => User::ROLE_ETUDIANT]);

        $this->actingAs($this->admin)
            ->getJson('/api/admin/users/directory')
            ->assertOk()
            ->assertJsonCount(User::count(), 'data')
            ->assertJsonFragment(['id' => $this->student->id_utilisateur, 'email' => $this->student->email]);

        $this->actingAs($this->student)->getJson('/api/admin/users/directory')->assertForbidden();
    }

    public function test_reading_admin_lists_does_not_use_up_the_message_or_account_limits(): void
    {
        // More reads than the old shared 60-per-minute counter allowed.
        for ($i = 0; $i < 70; $i++) {
            $this->actingAs($this->admin)->getJson('/api/admin/audit-logs')->assertOk();
        }

        $this->actingAs($this->admin)
            ->postJson('/api/admin/messages', [
                'audience_type' => 'user',
                'audience_target' => $this->student->id_utilisateur,
                'sender_name' => 'Direction ENSET',
                'category' => 'officiel',
                'subject' => 'Rappel',
                'body' => 'Message envoyé après de nombreuses lectures.',
            ])
            ->assertSuccessful();

        $this->actingAs($this->admin)
            ->putJson('/api/account/profile', [])
            ->assertStatus(422);
    }

    public function test_admin_can_update_student_niveau_and_is_blocked_for_active_bureau_members(): void
    {
        DB::table('etudiant')->insert([
            'id_utilisateur' => $this->student->id_utilisateur,
            'apogee' => '21123456',
            'niveau' => 'BDCC1',
        ]);

        // Non-admin cannot change student niveau.
        $this->actingAs($this->student)
            ->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'BDCC2'])
            ->assertForbidden();

        // Excluded or invalid level rejected.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'Doctorat'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('niveau');

        // Valid promotion succeeds and logs an audit entry.
        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'BDCC2'])
            ->assertOk()
            ->assertJsonPath('niveau', 'BDCC2');
        $this->assertDatabaseHas('etudiant', ['id_utilisateur' => $this->student->id_utilisateur, 'niveau' => 'BDCC2']);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'user.niveau_updated', 'target_id' => $this->student->id_utilisateur]);

        // Moving an active club bureau member to final year is blocked until removed from the bureau.
        Schema::create('club', function (Blueprint $table) {
            $table->id('id_club');
            $table->string('nom');
        });
        Schema::create('bureau', function (Blueprint $table) {
            $table->id('id_bureau');
            $table->unsignedBigInteger('id_club');
            $table->string('statut_mandat');
            $table->string('date_debut_mandat');
            $table->string('date_fin_mandat')->nullable();
        });
        Schema::create('appartenir', function (Blueprint $table) {
            $table->uuid('id_utilisateur');
            $table->unsignedBigInteger('id_bureau');
            $table->string('fonction');
        });
        $clubId = DB::table('club')->insertGetId(['nom' => 'Club Info'], 'id_club');
        $bureauId = DB::table('bureau')->insertGetId([
            'id_club' => $clubId,
            'statut_mandat' => 'actif',
            'date_debut_mandat' => AnneeUniversitaire::current()->start(),
        ], 'id_bureau');
        DB::table('appartenir')->insert([
            'id_utilisateur' => $this->student->id_utilisateur,
            'id_bureau' => $bureauId,
            'fonction' => 'Président',
        ]);

        $this->actingAs($this->admin)
            ->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'BDCC3'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('niveau');
    }

    public function test_admin_official_message_supports_attachments_with_idor_protection(): void
    {
        $outsider = User::factory()->create(['email' => 'outsider.student-etu@etu.univh2c.ma', 'role' => User::ROLE_ETUDIANT]);
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $png = UploadedFile::fake()->createWithContent('affiche.png', $pngBytes);
        $pdf = UploadedFile::fake()->createWithContent('note.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");

        $this->actingAs($this->admin)->post('/api/admin/messages', [
            'audience_type' => 'user',
            'audience_target' => $this->student->id_utilisateur,
            'sender_name' => 'Direction ENSET',
            'category' => 'officiel',
            'subject' => 'Note importante avec pièces jointes',
            'body' => 'Veuillez consulter les fichiers joints.',
            'attachments' => [$png, $pdf],
        ], ['Accept' => 'application/json'])->assertCreated();

        Notification::assertSentTo($this->student, AdminCommunicationMail::class, function (AdminCommunicationMail $mail) {
            return count($mail->toMail($this->student)->rawAttachments) === 2;
        });

        $inbox = $this->actingAs($this->student)->getJson('/api/messages')->assertOk();
        $attachments = $inbox->json('data.0.attachments');
        $this->assertCount(2, $attachments);

        $imageUrl = $attachments[0]['preview_url'];
        $pdfUrl = $attachments[1]['url'];

        // Recipient can preview image inline and download PDF.
        $this->actingAs($this->student)->get($imageUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->student)->get($pdfUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Another student cannot access the recipient's attachments (IDOR protection).
        $this->actingAs($outsider)->get($imageUrl)->assertNotFound();
        $this->actingAs($outsider)->get($pdfUrl)->assertNotFound();

        // SVG and spoofed files are rejected.
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $fakePng = UploadedFile::fake()->createWithContent('fake.png', '<script>alert(1)</script>');
        $this->actingAs($this->admin)->post('/api/admin/messages', [
            'audience_type' => 'user',
            'audience_target' => $this->student->id_utilisateur,
            'sender_name' => 'Direction ENSET',
            'category' => 'officiel',
            'subject' => 'Test rejet',
            'body' => 'Corps valide du message.',
            'attachments' => [$svg],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->actingAs($this->admin)->post('/api/admin/messages', [
            'audience_type' => 'user',
            'audience_target' => $this->student->id_utilisateur,
            'sender_name' => 'Direction ENSET',
            'category' => 'officiel',
            'subject' => 'Test rejet',
            'body' => 'Corps valide du message.',
            'attachments' => [$fakePng],
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }
}
