<?php

namespace Tests\Feature\Clubs;

use App\Models\ClubSanction;
use App\Models\User;
use App\Support\AnneeUniversitaire;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClubTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;

    private User $sponsor;

    private User $otherSponsor;

    private User $student;

    private User $other;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();
        $this->createDomainTables();
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->staff = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $this->sponsor = $this->sponsor();
        $this->otherSponsor = $this->sponsor();
        $this->student = User::factory()->create(['role' => User::ROLE_ETUDIANT]);
        $this->other = User::factory()->create(['role' => User::ROLE_ETUDIANT]);
    }

    public function test_staff_assign_a_sponsor_and_a_sponsor_creates_their_own_club(): void
    {
        $this->actingAs($this->staff)->postJson('/api/clubs', $this->payload('Robotique'))
            ->assertUnprocessable()->assertJsonValidationErrors('id_parrain');
        $this->actingAs($this->staff)->postJson('/api/clubs', [...$this->payload('Robotique'), 'id_parrain' => $this->sponsor->id_utilisateur])
            ->assertCreated();

        // A sponsor cannot give the new club to someone else.
        $id = $this->actingAs($this->sponsor)->postJson('/api/clubs', [...$this->payload('Théâtre'), 'id_parrain' => $this->otherSponsor->id_utilisateur])
            ->assertCreated()->json('id');
        $this->assertDatabaseHas('club', ['id_club' => $id, 'id_utilisateur' => $this->sponsor->id_utilisateur]);
        $this->actingAs($this->sponsor)->putJson("/api/clubs/{$id}/parrain", ['id_parrain' => $this->otherSponsor->id_utilisateur])->assertForbidden();

        $this->actingAs($this->sponsor)->postJson('/api/clubs', $this->payload('THÉÂTRE'))->assertUnprocessable();
        $this->actingAs($this->student)->postJson('/api/clubs', $this->payload('Pirate'))->assertForbidden();
    }

    public function test_clubs_are_only_visible_to_their_people(): void
    {
        $id = $this->club();

        $this->actingAs($this->otherSponsor)->getJson("/api/clubs/{$id}")->assertNotFound();
        $this->actingAs($this->student)->getJson("/api/clubs/{$id}")->assertNotFound();
        $this->actingAs($this->student)->getJson('/api/clubs')->assertOk()->assertJsonCount(0, 'data');

        $this->join($id, $this->student);
        $this->join($id, $this->other);
        $this->actingAs($this->student)->getJson("/api/clubs/{$id}")->assertOk()
            ->assertJsonPath('abilities.manage_members', false)
            ->assertJsonMissingPath('membres.0.email');
    }

    public function test_bureau_members_must_be_club_members_and_offices_are_unique(): void
    {
        $id = $this->club();
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertUnprocessable();
        $bureau = DB::table('bureau')->value('id_bureau');
        $url = "/api/clubs/{$id}/mandats/{$bureau}/membres";
        $president = ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'président'];

        $this->actingAs($this->sponsor)->putJson($url, $president)->assertUnprocessable();
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/membres", ['id_utilisateur' => $this->student->id_utilisateur])->assertCreated();
        $this->actingAs($this->sponsor)->putJson($url, $president)->assertOk();
        $this->assertDatabaseHas('appartenir', ['fonction' => 'Président']);

        // The president manages members, but not the bureau.
        $this->actingAs($this->student)->postJson("/api/clubs/{$id}/membres", ['id_utilisateur' => $this->other->id_utilisateur])->assertCreated();
        $this->actingAs($this->student)->putJson($url, ['id_utilisateur' => $this->other->id_utilisateur, 'fonction' => 'Trésorier'])->assertForbidden();
        $this->actingAs($this->sponsor)->putJson($url, ['id_utilisateur' => $this->other->id_utilisateur, 'fonction' => 'Président'])->assertUnprocessable();

        $member = "/api/clubs/{$id}/membres/{$this->student->id_utilisateur}";
        $this->actingAs($this->sponsor)->deleteJson($member)->assertUnprocessable();
        $this->actingAs($this->sponsor)->deleteJson("{$url}/{$this->student->id_utilisateur}")->assertOk();
        $this->actingAs($this->sponsor)->deleteJson($member)->assertOk();
    }

    public function test_opening_a_new_year_closes_the_old_mandate_which_becomes_read_only(): void
    {
        $id = $this->club();
        $this->join($id, $this->student);
        $last = new AnneeUniversitaire(AnneeUniversitaire::current()->debut - 1);
        $old = DB::table('bureau')->insertGetId(['date_debut_mandat' => $last->start(), 'date_fin_mandat' => null, 'statut_mandat' => 'actif', 'id_club' => $id], 'id_bureau');

        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertCreated();

        $this->assertDatabaseHas('bureau', ['id_bureau' => $old, 'statut_mandat' => 'termine', 'date_fin_mandat' => $last->end()]);
        $this->actingAs($this->staff)->putJson("/api/clubs/{$id}/mandats/{$old}/membres", ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'Trésorier'])
            ->assertUnprocessable();
    }

    public function test_club_sanctions_stop_the_club_but_not_the_staff(): void
    {
        $id = $this->club();
        ClubSanction::create(['club_id' => $id, 'created_by' => $this->staff->id_utilisateur, 'type' => 'restriction',
            'capabilities' => ['recruit_members'], 'reason' => 'Test restriction']);
        $add = ['id_utilisateur' => $this->student->id_utilisateur];

        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/membres", $add)->assertForbidden();
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/membres", $add)->assertCreated();
    }

    public function test_search_needs_three_characters_and_deletion_keeps_history(): void
    {
        $id = $this->club();
        $this->actingAs($this->sponsor)->getJson("/api/clubs/{$id}/candidats?q=ab")->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->sponsor)->getJson("/api/clubs/{$id}/candidats?q=".urlencode($this->student->email))->assertOk()->assertJsonCount(1, 'data');

        $this->actingAs($this->sponsor)->deleteJson("/api/clubs/{$id}")->assertForbidden();
        DB::table('proposer')->insert(['id_club' => $id, 'id_activite' => 1]);
        $this->actingAs($this->staff)->deleteJson("/api/clubs/{$id}")->assertUnprocessable();
        DB::table('proposer')->delete();
        $this->actingAs($this->staff)->deleteJson("/api/clubs/{$id}")->assertOk();
        $this->assertDatabaseCount('club', 0);
    }

    private function sponsor(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);
        DB::table('marrain_parrain')->insert(['id_utilisateur' => $user->id_utilisateur, 'departement' => 'Informatique']);

        return $user;
    }

    /** @return array<string, string> */
    private function payload(string $name): array
    {
        return ['nom' => $name, 'categorie' => 'Culturel', 'email_club' => 'club@enset.test', 'date_creation' => '2020-01-15'];
    }

    private function club(): int
    {
        return DB::table('club')->insertGetId([...$this->payload('Club Test'), 'id_utilisateur' => $this->sponsor->id_utilisateur], 'id_club');
    }

    private function join(int $club, User $user): void
    {
        DB::table('adherer')->insert(['id_club' => $club, 'id_utilisateur' => $user->id_utilisateur, 'date_adhesion' => today()->toDateString()]);
    }

    /** The live tables were created in Supabase; this is the subset the club pages use. */
    private function createDomainTables(): void
    {
        $tables = [
            'etudiant' => function (Blueprint $t) {
                $t->uuid('id_utilisateur')->primary();
                $t->string('apogee');
                $t->string('niveau')->nullable();
            },
            'marrain_parrain' => function (Blueprint $t) {
                $t->uuid('id_utilisateur')->primary();
                $t->string('departement')->nullable();
            },
            'club' => function (Blueprint $t) {
                $t->increments('id_club');
                $t->string('nom');
                $t->date('date_creation');
                $t->string('categorie');
                $t->string('logo')->nullable();
                $t->string('email_club');
                $t->uuid('id_utilisateur');
            },
            'adherer' => function (Blueprint $t) {
                $t->integer('id_club');
                $t->uuid('id_utilisateur');
                $t->date('date_adhesion');
                $t->primary(['id_club', 'id_utilisateur']);
            },
            'bureau' => function (Blueprint $t) {
                $t->increments('id_bureau');
                $t->string('date_debut_mandat');
                $t->string('date_fin_mandat')->nullable();
                $t->string('statut_mandat');
                $t->integer('id_club');
            },
            'appartenir' => function (Blueprint $t) {
                $t->uuid('id_utilisateur');
                $t->integer('id_bureau');
                $t->string('fonction');
                $t->primary(['id_utilisateur', 'id_bureau']);
            },
            'proposer' => function (Blueprint $t) {
                $t->integer('id_club');
                $t->integer('id_activite');
            },
            'effectuer' => function (Blueprint $t) {
                $t->integer('id_club');
                $t->integer('id_reservation');
            },
        ];

        foreach ($tables as $name => $define) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, $define);
            }
        }
    }
}
