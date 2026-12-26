<?php

namespace Tests\Feature;

use App\Http\Controllers\Activites\CompteRenduController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;
use ZipArchive;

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

    private function fakePdfBytes(): string
    {
        return "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    }

    private function fakeXlsxBytes(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'enset_xlsx_');
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook/>');
        $zip->close();
        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }

    public function test_president_envoie_pdf_et_excel_a_l_administration_avec_controles_et_telechargement(): void
    {
        $pdfBytes = $this->fakePdfBytes();
        $xlsxBytes = $this->fakeXlsxBytes();

        // Upcoming activity: upload cannot be sent yet.
        $future = $this->activite(['statut' => 'validee', 'date_activite' => today()->addDays(5)->toDateString()]);
        $this->actingAs($this->president)->getJson("/api/activites/{$future}/compte-rendu")
            ->assertOk()
            ->assertJsonPath('terminee', false)
            ->assertJsonPath('can_submit', false)
            ->assertJsonPath('limits.pdf_max_bytes', CompteRenduController::MAX_PDF_BYTES)
            ->assertJsonPath('limits.excel_max_bytes', CompteRenduController::MAX_EXCEL_BYTES);

        $this->actingAs($this->president)->post("/api/activites/{$future}/compte-rendu", [
            'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('compte-rendu.pdf', $pdfBytes),
            'presence_excel' => UploadedFile::fake()->createWithContent('presences.xlsx', $xlsxBytes),
        ], ['Accept' => 'application/json'])->assertConflict();

        // Ended activity.
        $passee = $this->activite([
            'nom' => 'Hackathon IA',
            'statut' => 'validee',
            'date_activite' => today()->subDay()->toDateString(),
            'heure_debut' => '09:00',
            'heure_fin' => '17:00',
        ]);

        // Unauthorized roles rejected (403).
        $otherPresident = $this->presidentDe(2);
        $student = $this->etudiant();
        foreach ([$otherPresident, $student, $this->responsable, $this->admin] as $unauthorized) {
            $this->actingAs($unauthorized)->post("/api/activites/{$passee}/compte-rendu", [
                'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('compte-rendu.pdf', $pdfBytes),
                'presence_excel' => UploadedFile::fake()->createWithContent('presences.xlsx', $xlsxBytes),
            ], ['Accept' => 'application/json'])->assertForbidden();
        }

        // Missing files on initial submit rejected (422).
        $this->artisan('cache:clear');
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['compte_rendu_pdf', 'presence_excel']);

        // Oversized PDF (> 2 MB) and Excel (> 1 MB) rejected (422).
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('gros.pdf', '%PDF-1.4'.str_repeat('a', CompteRenduController::MAX_PDF_BYTES)),
            'presence_excel' => UploadedFile::fake()->createWithContent('gros.xlsx', "PK\x03\x04".str_repeat('b', CompteRenduController::MAX_EXCEL_BYTES)),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['compte_rendu_pdf', 'presence_excel']);

        // Spoofed/fake PDF and fake XLSX rejected (422).
        $this->artisan('cache:clear');
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('faux.pdf', 'pas un vrai pdf'),
            'presence_excel' => UploadedFile::fake()->createWithContent('faux.xlsx', 'pas un vrai xlsx'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['compte_rendu_pdf']);

        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('compte-rendu.pdf', $pdfBytes),
            'presence_excel' => UploadedFile::fake()->createWithContent('faux.xlsx', 'pas un vrai xlsx'),
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['presence_excel']);

        // Reset upload throttle before verifying valid submission + partial update + archive lock.
        $this->artisan('cache:clear');

        $res = $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'compte_rendu_pdf' => UploadedFile::fake()->createWithContent('rapport-hackathon.pdf', $pdfBytes),
            'presence_excel' => UploadedFile::fake()->createWithContent('liste-presents.xlsx', $xlsxBytes),
            'notes' => 'Très bonne participation des étudiants.',
            'actual_cost' => 1450.5,
        ], ['Accept' => 'application/json'])->assertCreated();

        $res->assertJsonPath('report.pdf_name', 'rapport-hackathon.pdf')
            ->assertJsonPath('report.excel_name', 'liste-presents.xlsx')
            ->assertJsonPath('report.actual_cost', 1450.5)
            ->assertJsonMissingPath('report.pdf_content')
            ->assertJsonMissingPath('report.excel_content');

        // Notification sent to Administration with both filenames.
        $this->assertDatabaseHas('admin_message_recipients', ['recipient_id' => $this->admin->getKey()]);
        $msg = DB::table('admin_messages')->latest('id')->first();
        $this->assertStringContainsString('Hackathon IA', (string) $msg->subject);
        $this->assertStringContainsString('rapport-hackathon.pdf', (string) $msg->body);
        $this->assertStringContainsString('liste-presents.xlsx', (string) $msg->body);

        // Audit log recorded with file metadata.
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'activite.compte_rendu_envoye',
            'target_type' => 'activite',
            'target_id' => (string) $passee,
        ]);

        // Activity index exposes metadata only (no raw content).
        $this->actingAs($this->president)->getJson("/api/activites?id={$passee}")
            ->assertOk()
            ->assertJsonPath('activites.0.compte_rendu_attendu', false)
            ->assertJsonPath('activites.0.compte_rendu.pdf_name', 'rapport-hackathon.pdf')
            ->assertJsonPath('activites.0.compte_rendu.excel_name', 'liste-presents.xlsx');

        // Admin reports list returns metadata only (no raw content).
        $this->actingAs($this->admin)->getJson('/api/admin/activity-reports')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.activite_nom', 'Hackathon IA')
            ->assertJsonPath('data.0.pdf_name', 'rapport-hackathon.pdf')
            ->assertJsonPath('data.0.excel_name', 'liste-presents.xlsx')
            ->assertJsonMissingPath('data.0.pdf_content')
            ->assertJsonMissingPath('data.0.excel_content');

        // Admin downloads both files with exact binary match and security headers.
        $pdfDownload = $this->actingAs($this->admin)->get("/api/activites/{$passee}/compte-rendu/fichiers/pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($pdfBytes, $pdfDownload->getContent());

        $excelDownload = $this->actingAs($this->admin)->get("/api/activites/{$passee}/compte-rendu/fichiers/excel")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($xlsxBytes, $excelDownload->getContent());

        // Unauthorized student cannot download the files (403).
        $this->actingAs($student)->get("/api/activites/{$passee}/compte-rendu/fichiers/pdf")->assertForbidden();
        $this->actingAs($student)->get("/api/activites/{$passee}/compte-rendu/fichiers/excel")->assertForbidden();

        // Partial update: replace only Excel with a valid UTF-8 CSV while keeping existing PDF.
        $csvBytes = "Apogee,Nom,Prenom\n22100001,Amrani,Salma\n";
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'presence_excel' => UploadedFile::fake()->createWithContent('presents-maj.csv', $csvBytes),
            'notes' => 'Liste mise à jour.',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('report.pdf_name', 'rapport-hackathon.pdf')
            ->assertJsonPath('report.excel_name', 'presents-maj.csv');

        $csvDownload = $this->actingAs($this->admin)->get("/api/activites/{$passee}/compte-rendu/fichiers/excel")
            ->assertOk();
        $this->assertSame($csvBytes, $csvDownload->getContent());

        // Archiving locks further uploads (409) while downloads remain accessible (200).
        $this->artisan('cache:clear');
        DB::table('activite')->where('id_activite', $passee)->update(['statut' => 'archivee']);
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'notes' => 'Tentative après archivage.',
        ], ['Accept' => 'application/json'])->assertConflict();

        $this->actingAs($this->admin)->get("/api/activites/{$passee}/compte-rendu/fichiers/pdf")->assertOk();
    }

    public function test_upload_compte_rendu_est_limite_par_rate_limiter(): void
    {
        $passee = $this->activite([
            'nom' => 'Atelier Limite',
            'statut' => 'validee',
            'date_activite' => today()->subDay()->toDateString(),
            'heure_debut' => '09:00',
            'heure_fin' => '11:00',
        ]);

        $pdf = fn () => UploadedFile::fake()->createWithContent('rapport.pdf', $this->fakePdfBytes());
        $csv = fn () => UploadedFile::fake()->createWithContent('presents.csv', "Apogee,Nom\n1,Test\n");

        // 2 uploads/minute allowed, 3rd upload returns 429.
        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'compte_rendu_pdf' => $pdf(),
            'presence_excel' => $csv(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'presence_excel' => $csv(),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($this->president)->post("/api/activites/{$passee}/compte-rendu", [
            'presence_excel' => $csv(),
        ], ['Accept' => 'application/json'])->assertStatus(429);
    }
}
