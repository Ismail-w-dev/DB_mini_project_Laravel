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
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class NewYearTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $admin;

    private string $year;

    private string $next;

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
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $this->year = AnneeUniversitaire::current()->label();
        $this->next = (new AnneeUniversitaire(AnneeUniversitaire::current()->debut + 1))->label();
    }

    private function student(string $name, string $apogee, string $niveau, bool $account = true): ?User
    {
        $email = "{$name}.alaoui-etu@etu.univh2c.ma";
        StudentRoster::create(['email' => $email, 'prenom' => ucfirst($name), 'nom' => 'Alaoui', 'apogee' => $apogee, 'niveau' => $niveau, 'annee_universitaire' => $this->year]);
        if (! $account) {
            return null;
        }
        $user = User::factory()->create(['email' => $email, 'prenom' => ucfirst($name), 'nom' => 'Alaoui', 'password' => 'Secret!2026']);
        DB::table('etudiant')->insert(['id_utilisateur' => $user->id_utilisateur, 'apogee' => $apogee, 'niveau' => $niveau]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(string $lines, array $options = []): TestResponse
    {
        return $this->actingAs($this->admin)->post('/api/admin/roster/import', [
            'file' => UploadedFile::fake()->createWithContent('liste.csv', "email;nom;prenom;apogee;niveau\n".$lines),
            ...$options,
        ], ['Accept' => 'application/json']);
    }

    private function login(User $user): int
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $status = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Secret!2026'])->status();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $status;
    }

    public function test_a_new_year_keeps_accounts_resets_clubs_and_archives_the_missing(): void
    {
        $aya = $this->student('aya', '22000001', 'BDCC1');
        $omar = $this->student('omar', '22000002', 'BDCC2');
        $lina = $this->student('lina', '22000003', 'BDCC3');
        $moved = $this->student('sara', '22000004', 'CCN1');
        $moved->forceFill(['email' => 'sara.nouvelle-etu@etu.univh2c.ma'])->save();
        $this->student('jamais', '22000005', 'GIL1', account: false);
        $hash = $aya->password;

        $bureau = DB::table('bureau')->insertGetId(['id_club' => 1, 'statut_mandat' => 'actif', 'date_debut_mandat' => AnneeUniversitaire::current()->start()], 'id_bureau');
        DB::table('appartenir')->insert(['id_utilisateur' => $omar->id_utilisateur, 'id_bureau' => $bureau, 'fonction' => 'Président']);
        foreach ([[1, $aya], [2, $aya], [1, $omar], [1, $lina]] as [$club, $user]) {
            DB::table('adherer')->insert(['id_club' => $club, 'id_utilisateur' => $user->id_utilisateur, 'date_adhesion' => '2026-10-01']);
        }

        $file = "aya.alaoui-etu@etu.univh2c.ma;ALAOUI;AYA;22000001;BDCC2\n"
            ."omar.alaoui-etu@etu.univh2c.ma;alaoui;omar;22000002;BDCC3\n"
            ."sara.alaoui-etu@etu.univh2c.ma;Alaoui;Sara;22000004;CCN2\n"
            ."nour.tazi-etu@etu.univh2c.ma;TAZI;nour;22000009;GLSID1\n";
        $options = ['mode' => 'nouvelle_annee', 'annee' => $this->next];

        $this->import($file, [...$options, 'apercu' => '1'])->assertOk()
            ->assertJsonPath('resume.nouveaux', 1)
            ->assertJsonPath('resume.comptes_gardes', 3)
            ->assertJsonPath('resume.comptes_archives', 1)
            ->assertJsonPath('resume.departs_inattendus', 0)
            ->assertJsonPath('resume.adhesions', 4);
        $this->assertDatabaseCount('adherer', 4);
        $this->assertDatabaseCount('year_backups', 0);

        $this->import($file, $options)->assertConflict();
        $this->import($file, [...$options, 'departs' => 1])->assertOk();

        $this->assertDatabaseCount('adherer', 0);
        $this->assertDatabaseHas('bureau', ['id_bureau' => $bureau, 'statut_mandat' => 'termine']);
        $this->assertDatabaseHas('appartenir', ['id_bureau' => $bureau]);
        $this->assertDatabaseHas('etudiant', ['id_utilisateur' => $aya->id_utilisateur, 'niveau' => 'BDCC2']);
        $this->assertDatabaseHas('users', ['id_utilisateur' => $aya->id_utilisateur, 'prenom' => 'Aya', 'nom' => 'Alaoui', 'password' => $hash, 'archived_at' => null]);
        $this->assertDatabaseHas('student_roster', ['email' => 'nour.tazi-etu@etu.univh2c.ma', 'prenom' => 'Nour', 'nom' => 'Tazi', 'annee_universitaire' => $this->next]);
        $this->assertDatabaseMissing('student_roster', ['apogee' => '22000005']);

        $this->assertSame(200, $this->login($aya));
        $this->assertSame(200, $this->login($omar));
        $this->assertSame(200, $this->login($moved->fresh()));
        $this->assertSame(422, $this->login($lina));

        $this->import($file, [...$options, 'departs' => 0])->assertUnprocessable()->assertJsonValidationErrors('annee');
    }

    public function test_the_last_import_can_be_undone_without_losing_new_accounts(): void
    {
        $aya = $this->student('aya', '22000001', 'BDCC2');
        $lina = $this->student('lina', '22000003', 'BDCC1');
        $bureau = DB::table('bureau')->insertGetId(['id_club' => 1, 'statut_mandat' => 'actif', 'date_debut_mandat' => AnneeUniversitaire::current()->start()], 'id_bureau');
        DB::table('appartenir')->insert(['id_utilisateur' => $aya->id_utilisateur, 'id_bureau' => $bureau, 'fonction' => 'Président']);
        DB::table('adherer')->insert(['id_club' => 1, 'id_utilisateur' => $aya->id_utilisateur, 'date_adhesion' => '2026-10-01']);

        $this->import("aya.alaoui-etu@etu.univh2c.ma;Alaoui;Aya;22000001;BDCC3\nnour.tazi-etu@etu.univh2c.ma;Tazi;Nour;22000009;GLSID1\nidris.fassi-etu@etu.univh2c.ma;Fassi;Idris;22000010;GLSID1\n", [
            'mode' => 'nouvelle_annee', 'annee' => $this->next, 'departs' => 1,
        ])->assertOk()->assertJsonPath('resume.departs_inattendus', 1);
        $nour = User::factory()->create(['email' => 'nour.tazi-etu@etu.univh2c.ma']);
        DB::table('etudiant')->insert(['id_utilisateur' => $nour->id_utilisateur, 'apogee' => '22000009', 'niveau' => 'GLSID1']);

        $archives = $this->actingAs($this->admin)->getJson('/api/admin/archives')->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('etudiants.0.id', $lina->id_utilisateur)
            ->assertJsonPath('sauvegardes.0.restaurable', true);
        $backup = $archives->json('sauvegardes.0.id');
        $zip = $this->get("/api/admin/archives/sauvegardes/{$backup}")->assertOk()->assertHeader('Content-Type', 'application/zip');
        $this->assertStringNotContainsString($aya->password, (string) $zip->getContent());

        $this->postJson("/api/admin/archives/sauvegardes/{$backup}/annulation")->assertOk();
        $this->assertDatabaseHas('etudiant', ['id_utilisateur' => $aya->id_utilisateur, 'niveau' => 'BDCC2']);
        $this->assertDatabaseHas('bureau', ['id_bureau' => $bureau, 'statut_mandat' => 'actif', 'date_fin_mandat' => null]);
        $this->assertDatabaseHas('adherer', ['id_utilisateur' => $aya->id_utilisateur, 'id_club' => 1]);
        $this->assertDatabaseHas('users', ['id_utilisateur' => $lina->id_utilisateur, 'archived_at' => null]);
        $this->assertDatabaseHas('student_roster', ['apogee' => '22000009']);
        $this->assertDatabaseMissing('student_roster', ['apogee' => '22000010']);
        $this->postJson("/api/admin/archives/sauvegardes/{$backup}/annulation")->assertConflict();
        $this->assertSame(200, $this->login($lina));
    }

    public function test_an_archived_student_comes_back_with_the_same_password(): void
    {
        $lina = $this->student('lina', '22000003', 'BDCC1');
        $omar = $this->student('omar', '22000002', 'BDCC1');
        $this->import("nour.tazi-etu@etu.univh2c.ma;Tazi;Nour;22000009;GLSID1\n", ['mode' => 'nouvelle_annee', 'annee' => $this->next, 'departs' => 2])->assertOk();
        $this->assertSame(422, $this->login($lina));
        $this->postJson('/api/activation', ['email' => $lina->email])->assertOk();

        $this->actingAs($this->admin)->postJson("/api/admin/archives/etudiants/{$lina->id_utilisateur}/retour")->assertOk();
        $this->assertDatabaseHas('student_roster', ['apogee' => '22000003', 'annee_universitaire' => $this->next]);
        $this->assertSame(200, $this->login($lina));

        $this->import("omar.alaoui-etu@etu.univh2c.ma;Alaoui;Omar;22000002;BDCC2\n")->assertOk()->assertJsonPath('resume.comptes_retrouves', 1);
        $this->assertSame(200, $this->login($omar));
    }

    public function test_completing_the_list_never_touches_clubs_or_other_students(): void
    {
        $aya = $this->student('aya', '22000001', 'BDCC2');
        DB::table('adherer')->insert(['id_club' => 1, 'id_utilisateur' => $aya->id_utilisateur, 'date_adhesion' => '2026-10-01']);

        $this->import("nour.tazi-etu@etu.univh2c.ma;Tazi;Nour;22000009;GLSID1\n")->assertOk();

        $this->assertDatabaseCount('adherer', 1);
        $this->assertDatabaseCount('student_roster', 2);
        $this->assertDatabaseHas('users', ['id_utilisateur' => $aya->id_utilisateur, 'archived_at' => null]);
        $this->assertDatabaseHas('year_backups', ['type' => 'complement', 'annee' => $this->year]);
    }

    public function test_demo_accounts_survive_and_only_the_administration_can_use_archives(): void
    {
        $demo = User::factory()->create(['email' => 'etudiant@demo.enset.test']);
        DB::table('etudiant')->insert(['id_utilisateur' => $demo->id_utilisateur, 'apogee' => '22100037', 'niveau' => 'BDCC1']);
        $this->import("nour.tazi-etu@etu.univh2c.ma;Tazi;Nour;22000009;GLSID1\n", ['mode' => 'nouvelle_annee', 'annee' => $this->year, 'departs' => 0])->assertOk();
        $this->assertNull($demo->fresh()->archived_at);

        $this->actingAs($demo)->getJson('/api/admin/archives')->assertForbidden();
        $this->actingAs($demo)->postJson('/api/admin/archives/sauvegardes/1/annulation')->assertForbidden();
    }

    public function test_the_ade_president_must_stay_in_second_year(): void
    {
        $aya = $this->student('aya', '22000001', 'BDCC2');
        $omar = $this->student('omar', '22000002', 'BDCC1');
        $ade = DB::table('ade')->insertGetId(['annee_universitaire' => $this->year], 'id_ade');
        DB::table('composer')->insert([
            ['id_ade' => $ade, 'id_utilisateur' => $aya->id_utilisateur, 'poste' => 'Présidente'],
            ['id_ade' => $ade, 'id_utilisateur' => $omar->id_utilisateur, 'poste' => 'Trésorier'],
        ]);

        $this->actingAs($this->admin)->putJson("/api/admin/users/{$aya->id_utilisateur}/niveau", ['niveau' => 'BDCC1'])->assertUnprocessable();
        $this->import("aya.alaoui-etu@etu.univh2c.ma;Alaoui;Aya;22000001;BDCC1\nomar.alaoui-etu@etu.univh2c.ma;Alaoui;Omar;22000002;BDCC2\n")
            ->assertOk()
            ->assertJsonCount(1, 'retires')
            ->assertJsonPath('retires.0.nom', 'Aya Alaoui');
        $this->assertDatabaseMissing('composer', ['id_utilisateur' => $aya->id_utilisateur]);
        $this->assertDatabaseHas('composer', ['id_utilisateur' => $omar->id_utilisateur]);
    }
}
