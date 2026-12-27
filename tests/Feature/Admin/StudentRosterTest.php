<?php

namespace Tests\Feature\Admin;

use App\Models\StudentRoster;
use App\Models\User;
use App\Support\AnneeUniversitaire;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class StudentRosterTest extends TestCase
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
                $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('apogee', 50)->unique();
                $table->string('niveau', 50)->nullable();
            });
        }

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

    public function test_only_administration_can_manage_roster(): void
    {
        $responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
        $parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);

        foreach ([$this->student, $responsable, $parrain] as $actor) {
            $this->actingAs($actor)->getJson('/api/admin/roster')->assertForbidden();
            $this->actingAs($actor)->get('/api/admin/roster/template')->assertForbidden();
            $this->actingAs($actor)->postJson('/api/admin/roster', [
                'email' => 'youssef.tazi-etu@etu.univh2c.ma',
                'apogee' => '23004455',
                'niveau' => 'BDCC1',
            ])->assertForbidden();
        }
    }

    public function test_admin_can_import_csv_and_the_list_distinguishes_active_accounts(): void
    {
        $csv = "\xEF\xBB\xBF"
            ."email;apogee;niveau\n"
            ."Amina.Chakir-etu@etu.univh2c.ma;23001122;bdcc2\n"
            ."Youssef.Bennani-etu@etu.univh2c.ma;24003344;SDIA1\n";

        $file = UploadedFile::fake()->createWithContent('scolarite.csv', $csv);

        $this->actingAs($this->admin)->post('/api/admin/roster/import', [
            'file' => $file,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resume.lignes', 2)
            ->assertJsonPath('resume.nouveaux', 2);

        $this->assertDatabaseHas('student_roster', [
            'email' => 'amina.chakir-etu@etu.univh2c.ma',
            'apogee' => '23001122',
            'niveau' => 'BDCC2',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'roster.imported']);

        $amina = User::factory()->create(['email' => 'amina.chakir-etu@etu.univh2c.ma']);
        DB::table('etudiant')->insert(['id_utilisateur' => $amina->id_utilisateur, 'apogee' => '23001122', 'niveau' => 'BDCC2']);

        // Listing filter distinguishes registered vs pending.
        $this->actingAs($this->admin)->getJson('/api/admin/roster?status=registered')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.registered', 1)
            ->assertJsonPath('summary.pending', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'amina.chakir-etu@etu.univh2c.ma');
    }

    public function test_admin_can_import_valid_xlsx_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'roster_');
        $xlsxPath = $path.'.xlsx';
        rename($path, $xlsxPath);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/></Types>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>email</t></si><si><t>apogee</t></si><si><t>niveau</t></si><si><t>nada.berrada-etu@etu.univh2c.ma</t></si><si><t>GLSID2</t></si></sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row><row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2"><v>22005566.0</v></c><c r="C2" t="s"><v>4</v></c></row></sheetData></worksheet>');
        $zip->close();

        try {
            $file = new UploadedFile($xlsxPath, 'liste.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

            $this->actingAs($this->admin)->post('/api/admin/roster/import', [
                'file' => $file,
            ], ['Accept' => 'application/json'])
                ->assertOk()
                ->assertJsonPath('resume.nouveaux', 1);

            $this->assertDatabaseHas('student_roster', [
                'email' => 'nada.berrada-etu@etu.univh2c.ma',
                'apogee' => '22005566',
                'niveau' => 'GLSID2',
            ]);
        } finally {
            @unlink($xlsxPath);
        }
    }

    public function test_invalid_roster_imports_are_rejected_atomically(): void
    {
        // Missing columns.
        $missingCols = UploadedFile::fake()->createWithContent('bad1.csv', "mail,code\na.b-etu@etu.univh2c.ma,22001122\n");
        $this->actingAs($this->admin)->post('/api/admin/roster/import', ['file' => $missingCols], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        // Invalid level (Doctorat), fake Apogee, duplicate email, invalid email.
        $badRows = "email,apogee,niveau\n"
            ."salma.alaoui-etu@etu.univh2c.ma,12345678,Doctorat\n"
            ."salma.alaoui-etu@etu.univh2c.ma,23001122,BDCC2\n"
            ."bad@gmail.com,23001122,BDCC2\n";
        $badFile = UploadedFile::fake()->createWithContent('bad2.csv', $badRows);
        $this->actingAs($this->admin)->post('/api/admin/roster/import', ['file' => $badFile], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        // Unsupported extension.
        $txt = UploadedFile::fake()->createWithContent('bad.txt', "email,apogee,niveau\n");
        $this->actingAs($this->admin)->post('/api/admin/roster/import', ['file' => $txt], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('student_roster', 0);
    }

    public function test_reimport_syncs_existing_student_and_removes_them_from_the_bureau_in_their_final_year(): void
    {
        DB::table('etudiant')->insert([
            'id_utilisateur' => $this->student->id_utilisateur,
            'apogee' => '22009988',
            'niveau' => 'BDCC2',
        ]);
        StudentRoster::create([
            'email' => $this->student->email,
            'apogee' => '22009988',
            'niveau' => 'BDCC2',
            'annee_universitaire' => '2025-2026',
        ]);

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

        $clubId = DB::table('club')->insertGetId(['nom' => 'Club Cyber'], 'id_club');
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

        $csv = "email,apogee,niveau\n{$this->student->email},22009988,BDCC3\n";
        $file = UploadedFile::fake()->createWithContent('promotion.csv', $csv);

        $this->actingAs($this->admin)->post('/api/admin/roster/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resume.comptes_modifies', 1)
            ->assertJsonCount(1, 'retires')
            ->assertJsonPath('retires.0.lieu', 'Club Cyber');
        $this->assertDatabaseCount('appartenir', 0);

        $this->assertDatabaseHas('etudiant', [
            'id_utilisateur' => $this->student->id_utilisateur,
            'niveau' => 'BDCC3',
        ]);
    }

    public function test_admin_can_manually_add_delete_and_download_template(): void
    {
        $this->actingAs($this->admin)->get('/api/admin/roster/template')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $id = $this->actingAs($this->admin)->postJson('/api/admin/roster', [
            'email' => 'omar.idrissi-etu@etu.univh2c.ma',
            'apogee' => '23007788',
            'niveau' => 'CCN2',
        ])->assertCreated()->json('data.id');

        $this->actingAs($this->admin)->deleteJson("/api/admin/roster/{$id}")->assertOk();
        $this->assertDatabaseCount('student_roster', 0);
    }

    public function test_official_names_are_imported_kept_and_synced_to_the_account(): void
    {
        DB::table('etudiant')->insert(['id_utilisateur' => $this->student->id_utilisateur, 'apogee' => '22009988', 'niveau' => 'BDCC1']);
        $import = fn (string $csv) => $this->actingAs($this->admin)->post('/api/admin/roster/import', [
            'file' => UploadedFile::fake()->createWithContent('noms.csv', $csv),
        ], ['Accept' => 'application/json'])->assertOk();

        $import("email;Nom;Prénom;apogee;niveau\n{$this->student->email};EL ALAOUI;Salmâ;22009988;BDCC1\n")
            ->assertJsonPath('resume.comptes_modifies', 1);
        $this->assertDatabaseHas('users', ['email' => $this->student->email, 'nom' => 'El Alaoui', 'prenom' => 'Salmâ']);

        $import("email;apogee;niveau\n{$this->student->email};22009988;BDCC2\n");
        $this->assertDatabaseHas('student_roster', ['email' => $this->student->email, 'nom' => 'El Alaoui', 'niveau' => 'BDCC2']);
    }

    public function test_overview_counts_active_accounts_per_level_and_the_list_filters_by_filiere(): void
    {
        StudentRoster::create(['email' => $this->student->email, 'apogee' => '22009988', 'niveau' => 'BDCC1']);
        DB::table('etudiant')->insert(['id_utilisateur' => $this->student->id_utilisateur, 'apogee' => '22009988', 'niveau' => 'BDCC1']);
        StudentRoster::create(['email' => 'aya.tazi-etu@etu.univh2c.ma', 'apogee' => '22009989', 'niveau' => 'BDCC1']);
        StudentRoster::create(['email' => 'nora.fassi-etu@etu.univh2c.ma', 'apogee' => '22009990', 'niveau' => 'LE-SEG1']);

        $promotions = $this->actingAs($this->admin)->getJson('/api/admin/overview')->assertOk()->json('promotions');
        $this->assertEqualsCanonicalizing([
            ['niveau' => 'BDCC1', 'total' => 2, 'registered' => 1],
            ['niveau' => 'LE-SEG1', 'total' => 1, 'registered' => 0],
        ], $promotions);

        $this->getJson('/api/admin/roster?filiere=BDCC')->assertJsonCount(2, 'data')->assertJsonPath('data.0.nom', 'Alaoui');
        $this->getJson('/api/admin/roster?filiere=LE-SEG')->assertJsonCount(1, 'data');
        $this->getJson('/api/admin/roster?filiere=INCONNUE')->assertJsonCount(0, 'data');
    }

    public function test_roster_index_excludes_unverified_and_archived_accounts_from_registered_count(): void
    {
        $unverified = User::factory()->unverified()->create(['email' => 'karim.bennani-etu@etu.univh2c.ma']);
        DB::table('etudiant')->insert(['id_utilisateur' => $unverified->id_utilisateur, 'apogee' => '22008811', 'niveau' => 'BDCC1']);
        StudentRoster::create(['email' => $unverified->email, 'prenom' => 'Karim', 'nom' => 'Bennani', 'apogee' => '22008811', 'niveau' => 'BDCC1']);

        $archived = User::factory()->create(['email' => 'sara.idrissi-etu@etu.univh2c.ma']);
        $archived->forceFill(['archived_at' => now()])->save();
        DB::table('etudiant')->insert(['id_utilisateur' => $archived->id_utilisateur, 'apogee' => '22008812', 'niveau' => 'BDCC1']);
        StudentRoster::create(['email' => $archived->email, 'prenom' => 'Sara', 'nom' => 'Idrissi', 'apogee' => '22008812', 'niveau' => 'BDCC1']);

        $this->actingAs($this->admin)->getJson('/api/admin/roster')
            ->assertOk()
            ->assertJsonPath('summary.total', 2)
            ->assertJsonPath('summary.registered', 0)
            ->assertJsonPath('summary.pending', 2);
        $this->actingAs($this->admin)->getJson('/api/admin/roster?status=registered')->assertJsonCount(0, 'data');
        $this->actingAs($this->admin)->getJson('/api/admin/roster?status=pending')->assertJsonCount(2, 'data');
    }

    public function test_scientific_notation_apogee_from_excel_is_normalized(): void
    {
        $csv = "Nom,Prenom,email,niveau,apogee\n"
            ."bouziti,Abdelbasset,abdelbasset.bouziti-etu@etu.univh2c.ma,BDCC1,2.4001231E7\n"
            ."dakir,amine,amine.dakir2-etu@etu.univh2c.ma,CCN1,2.4001232E+07\n"
            ."BOUELKHEIR,Ayoub,ayoub.bouelkheir-etu@etu.univh2c.ma,BDCC1,2.4E7\n";

        $file = UploadedFile::fake()->createWithContent('excel-export.csv', $csv);

        $this->actingAs($this->admin)
            ->post('/api/admin/roster/import', ['file' => $file], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('resume.nouveaux', 3);

        $this->assertDatabaseHas('student_roster', ['email' => 'abdelbasset.bouziti-etu@etu.univh2c.ma', 'apogee' => '24001231']);
        $this->assertDatabaseHas('student_roster', ['email' => 'amine.dakir2-etu@etu.univh2c.ma', 'apogee' => '24001232']);
        $this->assertDatabaseHas('student_roster', ['email' => 'ayoub.bouelkheir-etu@etu.univh2c.ma', 'apogee' => '24000000']);
    }
}
