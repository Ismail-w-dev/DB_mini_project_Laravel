<?php

namespace Tests\Feature\Clubs;

use App\Models\StudentRoster;
use App\Models\User;
use App\Notifications\ActivateAccount;
use App\Support\XlsxWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class MemberImportTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

    private User $president;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('etudiant', function (Blueprint $table) {
            $table->foreignUuid('id_utilisateur')->primary();
            $table->string('apogee', 50)->unique();
            $table->string('niveau', 50)->nullable();
        });
        $this->creerTablesMetier();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->president = $this->presidentDe(1);
        $this->president->update(['prenom' => 'Karim', 'nom' => 'Rami']);
    }

    private function named(string $prenom, string $nom, string $apogee): User
    {
        $user = User::factory()->create(['prenom' => $prenom, 'nom' => $nom]);
        DB::table('etudiant')->insert(['id_utilisateur' => $user->id_utilisateur, 'apogee' => $apogee, 'niveau' => 'BDCC1']);

        return $user;
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function upload(array $rows, bool $preview = false, ?User $actor = null, int $club = 1): TestResponse
    {
        return $this->actingAs($actor ?? $this->president)->post("/api/clubs/{$club}/membres/import", [
            'file' => UploadedFile::fake()->createWithContent('stand.xlsx', XlsxWriter::make($rows)),
            'apercu' => $preview ? '1' : '0',
        ], ['Accept' => 'application/json']);
    }

    public function test_the_president_imports_the_hall_file(): void
    {
        $salma = $this->named('Salma', 'El Alaoui', '22000001');
        $this->named('Omar', 'Tazi', '22000002');
        $second = $this->named('Omar', 'Tazi', '22000003');
        $hind = $this->named('Hind', 'Benali', '22000004');
        StudentRoster::create(['email' => 'nora.fassi-etu@etu.univh2c.ma', 'prenom' => 'Nora', 'nom' => 'Fassi', 'apogee' => '22000005', 'niveau' => 'GIL1']);

        $rows = [
            ['Inscriptions du club', '', ''],
            ['Nom', 'Prénom', 'Apogée'],
            ['EL ALAOUI', 'salma', ''],
            ['Tazi', 'Omar', ''],
            ['Tazi', 'Omar', '22000003'],
            ['fassi', 'NORA', ''],
            ['Inconnu', 'Personne', ''],
            ['Benali', 'Hind', '22000001'],
            ['El-Alaoui', 'Salma', '22000001'],
        ];

        $this->upload($rows, preview: true)->assertOk()
            ->assertJsonPath('resume', ['ajoute' => 2, 'homonyme' => 1, 'en_attente' => 1, 'introuvable' => 2, 'doublon' => 1])
            ->assertJsonMissingPath('lignes.0.apogee');
        $this->assertDatabaseCount('adherer', 0);

        $this->upload($rows)->assertOk();
        $this->assertEqualsCanonicalizing([$salma->id_utilisateur, $second->id_utilisateur], DB::table('adherer')->where('id_club', 1)->pluck('id_utilisateur')->all());
        $this->assertDatabaseMissing('adherer', ['id_utilisateur' => $hind->id_utilisateur]);
        $this->assertDatabaseHas('club_pending_members', ['club_id' => 1, 'apogee' => '22000005']);

        $this->upload($rows)->assertOk()->assertJsonPath('resume.deja', 3);
        $this->assertDatabaseCount('adherer', 2);
    }

    public function test_a_student_waiting_for_activation_joins_every_club_when_activating(): void
    {
        Notification::fake();
        $email = 'nora.fassi-etu@etu.univh2c.ma';
        StudentRoster::create(['email' => $email, 'prenom' => 'Nora', 'nom' => 'Fassi', 'apogee' => '22000005', 'niveau' => 'GIL1']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        foreach ([1, 2] as $club) {
            $this->upload([['Nom et prénom'], ['Fassi Nora']], actor: $admin, club: $club)->assertOk()->assertJsonPath('resume.en_attente', 1);
        }
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->postJson('/api/activation', ['email' => $email])->assertOk();
        $path = null;
        Notification::assertSentOnDemand(ActivateAccount::class, function (ActivateAccount $mail) use (&$path) {
            $path = Str::after($mail->url, '/activer-compte');

            return true;
        });
        $id = $this->postJson('/api/activation'.$path, ['password' => 'Securite!2026'])->assertCreated()->json('data.id');

        $this->assertEqualsCanonicalizing([1, 2], DB::table('adherer')->where('id_utilisateur', $id)->pluck('id_club')->all());
        $this->assertDatabaseCount('club_pending_members', 0);
    }

    public function test_only_people_who_manage_members_can_import(): void
    {
        $student = $this->named('Salma', 'Alaoui', '22000001');

        $this->upload([['Nom', 'Prénom'], ['Alaoui', 'Salma']], actor: $student)->assertNotFound();
        $this->upload([['Nom', 'Prénom'], ['Alaoui', 'Salma']], club: 2)->assertNotFound();
        DB::table('adherer')->insert(['id_club' => 1, 'id_utilisateur' => $student->id_utilisateur]);
        $this->upload([['Nom', 'Prénom'], ['Alaoui', 'Salma']], actor: $student)->assertForbidden();
        $this->upload([['Classe'], ['BDCC1']])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->actingAs($this->president)->get('/api/clubs/1/membres/modele')->assertOk();
    }

    public function test_shared_particle_or_first_name_alone_never_matches_wrong_apogee(): void
    {
        $salma = $this->named('Salma', 'El Alaoui', '22000011');
        $mohamed = $this->named('Mohamed', 'Tazi', '22000012');

        $rows = [
            ['Nom', 'Prénom', 'Apogée'],
            ['El Idrissi', 'Karim', '22000011'],
            ['Benali', 'Mohamed', '22000012'],
        ];

        $this->upload($rows, preview: true)->assertOk()
            ->assertJsonPath('resume', ['introuvable' => 2]);
        $this->upload($rows)->assertOk();
        $this->assertDatabaseMissing('adherer', ['id_utilisateur' => $salma->id_utilisateur]);
        $this->assertDatabaseMissing('adherer', ['id_utilisateur' => $mohamed->id_utilisateur]);
    }
}
