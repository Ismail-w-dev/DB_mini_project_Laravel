<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSanction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $admin;

    private User $responsable;

    private User $parrain1;

    private User $parrain2;

    private User $president1;

    private User $president2;

    private User $etudiant;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
        DB::statement('CREATE TABLE IF NOT EXISTS etudiant (id_utilisateur TEXT PRIMARY KEY, apogee TEXT, niveau TEXT)');
        $this->creerTablesMetier();

        $this->admin = User::factory()->create([
            'prenom' => 'Karim',
            'nom' => 'Ouahbi',
            'role' => User::ROLE_ADMINISTRATION,
        ]);
        $this->responsable = User::factory()->create([
            'prenom' => 'Nadia',
            'nom' => 'Bensaid',
            'role' => User::ROLE_RESPONSABLE,
        ]);
        $this->parrain1 = User::factory()->create([
            'prenom' => 'Samira',
            'nom' => 'Idrissi',
            'role' => User::ROLE_MARRAIN_PARRAIN,
        ]);
        $this->parrain2 = User::factory()->create([
            'prenom' => 'Hassan',
            'nom' => 'Kabbaj',
            'role' => User::ROLE_MARRAIN_PARRAIN,
        ]);

        DB::table('club')->where('id_club', 1)->update(['id_utilisateur' => $this->parrain1->getKey()]);
        DB::table('club')->where('id_club', 2)->update(['id_utilisateur' => $this->parrain2->getKey()]);

        $this->president1 = $this->presidentDe(1);
        $this->president2 = $this->presidentDe(2);
        $this->etudiant = $this->etudiant();
    }

    public function test_administration_est_anonyme_pour_les_autres_utilisateurs(): void
    {
        // Contacts for a student must include "Administration" and NEVER leak the admin's personal name or UUID.
        $contacts = $this->actingAs($this->etudiant)->getJson('/api/chat/contacts')->assertOk();
        $contacts->assertJsonPath('data.0.type', 'administration')
            ->assertJsonPath('data.0.name', 'Administration')
            ->assertDontSee('Karim')
            ->assertDontSee('Ouahbi')
            ->assertDontSee($this->admin->getKey());

        // Attempting to target an individual admin user UUID directly is strictly forbidden.
        $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->admin->getKey(),
        ])->assertForbidden();

        // Opening the anonymous Administration conversation succeeds and sends a message.
        $convId = $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'administration',
            'body' => 'Bonjour Administration',
        ])->assertCreated()->json('conversation.id');

        // Administration sees the thread (with unread flag) and replies.
        $this->actingAs($this->admin)->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('data.0.id', $convId)
            ->assertJsonPath('data.0.counterpart.id', $this->etudiant->getKey());

        $this->actingAs($this->admin)->postJson("/api/chat/conversations/{$convId}/messages", [
            'body' => 'Bonjour, nous avons bien reçu votre demande.',
        ])->assertCreated();

        // When the student reads the thread, admin personal identity NEVER appears — only "Administration".
        $this->actingAs($this->etudiant)->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.unread_chat_count', 1);

        $thread = $this->actingAs($this->etudiant)->getJson("/api/chat/conversations/{$convId}/messages")
            ->assertOk()
            ->assertJsonPath('conversation.counterpart.name', 'Administration')
            ->assertJsonPath('messages.1.sender_name', 'Administration')
            ->assertJsonPath('messages.1.sender_id', null)
            ->assertJsonPath('unread_count', 0);

        $thread->assertDontSee('Karim')->assertDontSee('Ouahbi')->assertDontSee($this->admin->getKey());
    }

    public function test_president_et_marrain_parrain_ne_peuvent_contacter_que_leur_binome(): void
    {
        // Club 1 president sees parrain1 in contacts, NOT parrain2.
        $pres1Contacts = $this->actingAs($this->president1)->getJson('/api/chat/contacts')->assertOk();
        $ids1 = collect($pres1Contacts->json('data'))->pluck('id')->all();
        $this->assertContains($this->parrain1->getKey(), $ids1);
        $this->assertNotContains($this->parrain2->getKey(), $ids1);

        // Club 1 president CAN contact parrain1, CANNOT contact parrain2.
        $convId = $this->actingAs($this->president1)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->parrain1->getKey(),
            'body' => 'Bonjour marraine',
        ])->assertCreated()->json('conversation.id');

        $this->actingAs($this->president1)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->parrain2->getKey(),
        ])->assertForbidden();

        // Regular non-president student CANNOT contact any marrain/parrain.
        $studentContacts = collect($this->actingAs($this->etudiant)->getJson('/api/chat/contacts')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertNotContains($this->parrain1->getKey(), $studentContacts);
        $this->assertNotContains($this->parrain2->getKey(), $studentContacts);

        $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->parrain1->getKey(),
        ])->assertForbidden();

        // Symmetrically: parrain1 sees president1, NOT president2 and NOT regular student.
        $parrainContacts = collect($this->actingAs($this->parrain1)->getJson('/api/chat/contacts')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertContains($this->president1->getKey(), $parrainContacts);
        $this->assertContains($this->responsable->getKey(), $parrainContacts);
        $this->assertContains('administration', $parrainContacts);
        $this->assertNotContains($this->president2->getKey(), $parrainContacts);
        $this->assertNotContains($this->etudiant->getKey(), $parrainContacts);

        // parrain1 CAN reply to president1, CANNOT start a chat with president2 or regular student.
        $this->actingAs($this->parrain1)->postJson("/api/chat/conversations/{$convId}/messages", [
            'body' => 'Bonjour président',
        ])->assertCreated();

        $this->actingAs($this->parrain1)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->president2->getKey(),
        ])->assertForbidden();

        $this->actingAs($this->parrain1)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->etudiant->getKey(),
        ])->assertForbidden();

        // The outgoing president keeps the contact until a new bureau is installed.
        DB::table('bureau')->where('id_club', 1)->update(['statut_mandat' => 'termine']);
        $this->actingAs($this->president1)->postJson("/api/chat/conversations/{$convId}/messages", [
            'body' => 'Message du président sortant',
        ])->assertCreated();
        $this->presidentDe(1);
        $this->actingAs($this->president1)->postJson("/api/chat/conversations/{$convId}/messages", [
            'body' => 'Message après mandat',
        ])->assertForbidden();
    }

    public function test_etudiants_et_responsable_peuvent_discuter_et_conversations_sont_isolees(): void
    {
        $autreEtudiant = $this->etudiant();

        // Any student can message another student and the Responsable.
        $convId = $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $autreEtudiant->getKey(),
            'body' => 'Salut !',
        ])->assertCreated()->json('conversation.id');

        // Re-opening the same pair returns the exact same conversation (no duplicates).
        $this->actingAs($autreEtudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->etudiant->getKey(),
        ])->assertOk()->assertJsonPath('conversation.id', $convId);

        // An outsider cannot read or post in someone else's conversation.
        $this->actingAs($this->president2)->getJson("/api/chat/conversations/{$convId}/messages")->assertForbidden();
        $this->actingAs($this->president2)->postJson("/api/chat/conversations/{$convId}/messages", ['body' => 'Intrusion'])->assertForbidden();

        // Student can also contact Responsable.
        $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $this->responsable->getKey(),
            'body' => 'Question sur le forum',
        ])->assertCreated();

        // Suspended users cannot be contacted.
        $suspendu = $this->etudiant();
        UserSanction::create([
            'user_id' => $suspendu->getKey(),
            'created_by' => $this->admin->getKey(),
            'type' => UserSanction::TYPE_SUSPENSION,
            'reason' => 'Test',
        ]);
        $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $suspendu->getKey(),
        ])->assertForbidden();
    }

    public function test_chat_supports_image_and_pdf_attachments_and_blocks_outsiders_and_invalid_files(): void
    {
        $autreEtudiant = $this->etudiant();
        $convId = $this->actingAs($this->etudiant)->postJson('/api/chat/conversations', [
            'target_type' => 'user',
            'target_id' => $autreEtudiant->getKey(),
        ])->assertCreated()->json('conversation.id');

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $png = UploadedFile::fake()->createWithContent('photo.png', $pngBytes);
        $pdf = UploadedFile::fake()->createWithContent('doc.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n");

        // Image-only message is allowed.
        $imgMsg = $this->actingAs($this->etudiant)->post("/api/chat/conversations/{$convId}/messages", [
            'attachments' => [$png],
        ], ['Accept' => 'application/json'])->assertCreated()->json('message');
        $this->assertCount(1, $imgMsg['attachments']);
        $this->assertTrue($imgMsg['attachments'][0]['is_image']);

        // Conversation preview reflects the image attachment.
        $convs = $this->actingAs($autreEtudiant)->getJson('/api/chat/conversations')->assertOk();
        $this->assertStringContainsString('Image', (string) $convs->json('data.0.last_message.body'));

        // Text + PDF message is allowed.
        $pdfMsg = $this->actingAs($this->etudiant)->post("/api/chat/conversations/{$convId}/messages", [
            'body' => 'Voici le document',
            'attachments' => [$pdf],
        ], ['Accept' => 'application/json'])->assertCreated()->json('message');
        $this->assertCount(1, $pdfMsg['attachments']);

        // Counterpart can view image inline and download PDF.
        $this->actingAs($autreEtudiant)->get($imgMsg['attachments'][0]['preview_url'])
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'");
        $this->actingAs($autreEtudiant)->get($pdfMsg['attachments'][0]['url'])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Outsider cannot access chat attachments.
        $this->actingAs($this->president2)->get($imgMsg['attachments'][0]['preview_url'])->assertForbidden();
        $this->actingAs($this->president2)->get($pdfMsg['attachments'][0]['url'])->assertForbidden();

        // Empty message without attachments is rejected.
        $this->actingAs($this->etudiant)->postJson("/api/chat/conversations/{$convId}/messages", ['body' => '   '])
            ->assertUnprocessable();

        // SVG, spoofed JPEG, and >3 files are rejected.
        $svg = UploadedFile::fake()->createWithContent('bad.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $this->actingAs($this->etudiant)->post("/api/chat/conversations/{$convId}/messages", [
            'attachments' => [$svg],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $fakeJpg = UploadedFile::fake()->createWithContent('bad.jpg', '<svg/>');
        $this->actingAs($this->etudiant)->post("/api/chat/conversations/{$convId}/messages", [
            'attachments' => [$fakeJpg],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $four = array_map(fn ($i) => UploadedFile::fake()->createWithContent("f{$i}.txt", "hello {$i}"), range(1, 4));
        $this->actingAs($this->etudiant)->post("/api/chat/conversations/{$convId}/messages", [
            'attachments' => $four,
        ], ['Accept' => 'application/json'])->assertUnprocessable();
    }
}
