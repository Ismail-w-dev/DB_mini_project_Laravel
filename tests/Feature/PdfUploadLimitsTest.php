<?php

namespace Tests\Feature;

use App\Http\Controllers\Clubs\ClubCreationRequestController;
use App\Models\User;
use App\Support\MessageAttachments;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class PdfUploadLimitsTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $sponsor;

    private string $tinyJpeg;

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
        $this->sponsor = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN, 'prenom' => 'Samira', 'nom' => 'El Idrissi']);
        DB::table('marrain_parrain')->insert([
            'id_utilisateur' => $this->sponsor->id_utilisateur,
            'departement' => 'Génie informatique',
        ]);
        $this->tinyJpeg = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA=';
    }

    private function pdfOfSize(int $bytes, string $name = 'doc.pdf'): UploadedFile
    {
        $header = "%PDF-1.4\n";
        $footer = "\n%%EOF";
        $pad = max(0, $bytes - strlen($header) - strlen($footer));

        return UploadedFile::fake()->createWithContent($name, $header.str_repeat('a', $pad).$footer);
    }

    public function test_club_creation_rejects_pdf_over_3mb_and_accepts_2_5mb_pdf(): void
    {
        $student = $this->etudiant('BDCC2');
        $basePayload = [
            'nom' => 'Club Limite PDF',
            'categorie' => 'Scientifique',
            'proposed_sponsor_id' => $this->sponsor->id_utilisateur,
            'description' => 'Vérification de la taille maximale des fichiers PDF à 3 Mo.',
            'trombinoscope' => json_encode([
                ['user_id' => $student->id_utilisateur, 'fonction' => 'Président', 'photo' => $this->tinyJpeg],
            ]),
        ];

        // Over 3 MB -> 422
        $this->actingAs($student)->post('/api/club-requests', [
            ...$basePayload,
            'demande_pdf' => $this->pdfOfSize(ClubCreationRequestController::MAX_PDF_BYTES + 1024, 'trop-gros.pdf'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('demande_pdf');

        // 2.5 MB -> 201 Created (fits within 3 MB cap)
        $this->actingAs($student)->post('/api/club-requests', [
            ...$basePayload,
            'demande_pdf' => $this->pdfOfSize((int) (2.5 * 1024 * 1024), 'valide-2-5mb.pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();
    }

    public function test_pdf_uploads_are_rate_limited_to_3_per_minute_while_text_messages_are_unaffected(): void
    {
        $sender = $this->etudiant('BDCC2');
        $recipient = $this->etudiant('CCN2');

        $conversationId = (int) $this->actingAs($sender)
            ->postJson('/api/chat/conversations', [
                'target_type' => 'user',
                'target_id' => $recipient->id_utilisateur,
            ])
            ->assertCreated()
            ->json('conversation.id');

        // Clear any leftover limiter keys for clean assertion.
        RateLimiter::clear('pdf-min|'.$sender->id_utilisateur);

        // Over 3 MB PDF attachment in chat -> 422 (counts as 1st PDF upload attempt)
        $this->actingAs($sender)->post("/api/chat/conversations/{$conversationId}/messages", [
            'body' => 'Trop grand',
            'attachments' => [$this->pdfOfSize(MessageAttachments::MAX_FILE_BYTES + 1024, 'oversize.pdf')],
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // 2 more valid PDF uploads succeed (total 3 in 1 minute)
        for ($i = 1; $i <= 2; $i++) {
            $this->actingAs($sender)->post("/api/chat/conversations/{$conversationId}/messages", [
                'body' => "PDF #{$i}",
                'attachments' => [$this->pdfOfSize(2048, "ok-{$i}.pdf")],
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        // 4th PDF upload within the same minute -> 429 Too Many Requests!
        $this->actingAs($sender)->post("/api/chat/conversations/{$conversationId}/messages", [
            'body' => 'PDF #4 bloqué',
            'attachments' => [$this->pdfOfSize(2048, 'blocked.pdf')],
        ], ['Accept' => 'application/json'])->assertTooManyRequests();

        // Text-only chat messages remain allowed even while PDF uploads are throttled!
        $this->actingAs($sender)->postJson("/api/chat/conversations/{$conversationId}/messages", [
            'body' => 'Message texte normal',
        ])->assertCreated();
    }
}
