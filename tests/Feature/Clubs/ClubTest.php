<?php

namespace Tests\Feature\Clubs;

use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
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

    public function test_only_administration_can_create_edit_delete_clubs_and_assign_sponsors(): void
    {
        $responsable = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);

        $this->actingAs($this->staff)->postJson('/api/clubs', $this->payload('Robotique'))
            ->assertUnprocessable()->assertJsonValidationErrors('id_parrain');
        $id = $this->actingAs($this->staff)->postJson('/api/clubs', [...$this->payload('Robotique'), 'id_parrain' => $this->sponsor->id_utilisateur])
            ->assertCreated()->json('id');
        $this->assertDatabaseHas('club', ['id_club' => $id, 'id_utilisateur' => $this->sponsor->id_utilisateur]);

        // Duplicate name rejected (case/accent-insensitive).
        $this->actingAs($this->staff)->postJson('/api/clubs', [...$this->payload('ROBOTIQUE'), 'id_parrain' => $this->sponsor->id_utilisateur])
            ->assertUnprocessable();

        // Sponsors, responsables, and students (even club members) CANNOT create, edit, assign sponsor, or delete clubs.
        $this->join($id, $this->student);
        foreach ([$this->sponsor, $responsable, $this->student] as $actor) {
            $this->actingAs($actor)->postJson('/api/clubs', [...$this->payload('Théâtre'), 'id_parrain' => $this->sponsor->id_utilisateur])->assertForbidden();
            $this->actingAs($actor)->putJson("/api/clubs/{$id}", $this->payload('Pirate'))->assertForbidden();
            $this->actingAs($actor)->putJson("/api/clubs/{$id}/parrain", ['id_parrain' => $this->otherSponsor->id_utilisateur])->assertForbidden();
            $this->actingAs($actor)->deleteJson("/api/clubs/{$id}")->assertForbidden();
        }
    }

    public function test_clubs_are_only_visible_to_their_people(): void
    {
        $id = $this->club();

        $this->actingAs($this->otherSponsor)->getJson("/api/clubs/{$id}")->assertNotFound();
        $this->actingAs($this->otherSponsor)->getJson('/api/clubs')->assertOk()->assertJsonCount(0, 'data');

        $this->join($id, $this->student);
        $this->join($id, $this->other);
        $this->actingAs($this->student)->getJson("/api/clubs/{$id}")->assertOk()
            ->assertJsonPath('est_membre', true)
            ->assertJsonCount(2, 'membres')
            ->assertJsonPath('abilities.manage_members', false)
            ->assertJsonMissingPath('membres.0.email');
    }

    public function test_bureau_members_must_be_club_members_and_offices_are_unique(): void
    {
        $id = $this->club();
        $this->level($this->student, 'BDCC2');
        $this->level($this->other, 'BDCC1');
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertForbidden();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertUnprocessable();
        $bureau = DB::table('bureau')->value('id_bureau');
        $url = "/api/clubs/{$id}/mandats/{$bureau}/membres";
        $president = ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'président'];

        // Sponsor cannot assign bureau roles; only Administration can.
        $this->actingAs($this->staff)->putJson($url, $president)->assertUnprocessable();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/membres", ['id_utilisateur' => $this->student->id_utilisateur])->assertCreated();
        $this->actingAs($this->sponsor)->putJson($url, $president)->assertForbidden();
        $this->actingAs($this->staff)->putJson($url, $president)->assertOk();
        $this->assertDatabaseHas('appartenir', ['fonction' => 'Président']);

        // The president manages members, but not the bureau.
        $this->actingAs($this->student)->postJson("/api/clubs/{$id}/membres", ['id_utilisateur' => $this->other->id_utilisateur])->assertCreated();
        $this->actingAs($this->student)->putJson($url, ['id_utilisateur' => $this->other->id_utilisateur, 'fonction' => 'Trésorier'])->assertForbidden();
        $this->actingAs($this->staff)->putJson($url, ['id_utilisateur' => $this->other->id_utilisateur, 'fonction' => 'Président'])->assertUnprocessable();

        $member = "/api/clubs/{$id}/membres/{$this->student->id_utilisateur}";
        $this->actingAs($this->staff)->deleteJson($member)->assertUnprocessable();
        $this->actingAs($this->sponsor)->deleteJson("{$url}/{$this->student->id_utilisateur}")->assertForbidden();
        $this->actingAs($this->staff)->deleteJson("{$url}/{$this->student->id_utilisateur}")->assertOk();
        $this->actingAs($this->staff)->deleteJson($member)->assertOk();
    }

    public function test_a_student_can_discover_other_clubs_without_seeing_their_members(): void
    {
        $id = $this->club();
        $this->join($id, $this->other);

        $this->actingAs($this->student)->getJson('/api/clubs')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.est_membre', false);
        $this->actingAs($this->student)->getJson("/api/clubs/{$id}")->assertOk()
            ->assertJsonPath('est_membre', false)
            ->assertJsonPath('membres_total', 1)
            ->assertJsonCount(0, 'membres')
            ->assertJsonMissingPath('parrain.email');
        $this->actingAs($this->student)->getJson('/api/clubs/999')->assertNotFound();
    }

    public function test_only_a_second_year_student_can_preside_and_an_unknown_level_is_refused(): void
    {
        $id = $this->club();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
        $url = "/api/clubs/{$id}/mandats/".DB::table('bureau')->value('id_bureau').'/membres';
        $this->join($id, $this->student);
        $seat = fn (string $fonction) => $this->actingAs($this->staff)->putJson($url, ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => $fonction]);

        $seat('Trésorier')->assertUnprocessable();
        $this->level($this->student, 'BDCC1');
        $seat('Trésorier')->assertOk();
        $seat('Présidente')->assertUnprocessable();
        DB::table('etudiant')->update(['niveau' => 'SDIA1']);
        $seat('Président')->assertUnprocessable();
        DB::table('etudiant')->update(['niveau' => 'LE-SEG2']);
        $seat('Trésorier')->assertOk();
        $seat('Président')->assertUnprocessable();
        DB::table('etudiant')->update(['niveau' => 'GLSID2']);
        $seat('Président')->assertOk();

        $this->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'LE-SEG2'])->assertUnprocessable();
        $this->putJson("/api/admin/users/{$this->student->id_utilisateur}/niveau", ['niveau' => 'GLSID1'])->assertUnprocessable();
    }

    public function test_reopening_a_mandate_drops_members_who_moved_to_their_last_year(): void
    {
        $id = $this->club();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
        $bureau = DB::table('bureau')->value('id_bureau');
        $this->join($id, $this->student);
        $this->level($this->student, 'BDCC2');
        $this->putJson("/api/clubs/{$id}/mandats/{$bureau}/membres", ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'Président'])->assertOk();
        $this->postJson("/api/clubs/{$id}/mandats/{$bureau}/cloture")->assertOk();
        DB::table('etudiant')->update(['niveau' => 'BDCC3']);

        $this->postJson("/api/clubs/{$id}/mandats", ['reprendre' => true])->assertCreated();
        $this->assertDatabaseCount('appartenir', 0);
    }

    public function test_club_announcements_reach_members_only(): void
    {
        $id = $this->club();
        $this->join($id, $this->student);
        $text = ['titre' => 'Réunion', 'contenu' => 'Lundi à 18h, salle 12.'];

        $this->actingAs($this->student)->postJson("/api/clubs/{$id}/annonces", $text)->assertForbidden();
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/annonces", $text)->assertCreated();
        $this->actingAs($this->student)->getJson("/api/clubs/{$id}")->assertJsonPath('annonces.0.titre', 'Réunion');
        $this->actingAs($this->other)->getJson("/api/clubs/{$id}")->assertJsonCount(0, 'annonces');

        $note = DB::table('club_announcements')->value('id');
        $this->actingAs($this->student)->deleteJson("/api/clubs/{$id}/annonces/{$note}")->assertForbidden();
        $this->actingAs($this->sponsor)->deleteJson("/api/clubs/{$id}/annonces/{$note}")->assertOk();
    }

    private function level(User $user, string $niveau): void
    {
        DB::table('etudiant')->insert(['id_utilisateur' => $user->id_utilisateur, 'apogee' => (string) random_int(20000000, 29999999), 'niveau' => $niveau]);
    }

    public function test_final_year_suspended_and_multi_club_bureau_members_are_rejected(): void
    {
        $clubA = $this->club();
        $clubB = DB::table('club')->insertGetId([...$this->payload('Club B'), 'id_utilisateur' => $this->sponsor->id_utilisateur], 'id_club');

        $this->actingAs($this->staff)->postJson("/api/clubs/{$clubA}/mandats")->assertCreated();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$clubB}/mandats")->assertCreated();
        $bureauA = DB::table('bureau')->where('id_club', $clubA)->value('id_bureau');
        $bureauB = DB::table('bureau')->where('id_club', $clubB)->value('id_bureau');

        foreach (['BDCC3', 'GLSID3', 'SDIA2', 'LE-SEG3'] as $finalLevel) {
            $senior = User::factory()->create(['role' => User::ROLE_ETUDIANT]);
            DB::table('etudiant')->insert(['id_utilisateur' => $senior->id_utilisateur, 'apogee' => (string) random_int(20000000, 29999999), 'niveau' => $finalLevel]);
            $this->join($clubA, $senior);

            $this->actingAs($this->staff)
                ->putJson("/api/clubs/{$clubA}/mandats/{$bureauA}/membres", ['id_utilisateur' => $senior->id_utilisateur, 'fonction' => 'Président'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('id_utilisateur');

            $this->actingAs($this->staff)
                ->putJson("/api/clubs/{$clubA}/mandats/{$bureauA}/membres", ['id_utilisateur' => $senior->id_utilisateur, 'fonction' => 'Trésorier'])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('id_utilisateur');
        }

        // Suspended student cannot sit on a club bureau.
        $suspended = User::factory()->create(['role' => User::ROLE_ETUDIANT]);
        DB::table('etudiant')->insert(['id_utilisateur' => $suspended->id_utilisateur, 'apogee' => '21999111', 'niveau' => 'BDCC2']);
        $this->join($clubA, $suspended);
        UserSanction::create([
            'user_id' => $suspended->id_utilisateur,
            'created_by' => $this->staff->id_utilisateur,
            'type' => UserSanction::TYPE_SUSPENSION,
            'reason' => 'Test suspension',
        ]);
        $this->actingAs($this->staff)
            ->putJson("/api/clubs/{$clubA}/mandats/{$bureauA}/membres", ['id_utilisateur' => $suspended->id_utilisateur, 'fonction' => 'Trésorier'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_utilisateur');

        // Eligible student in Club A's active bureau cannot join Club B's active bureau.
        DB::table('etudiant')->insert(['id_utilisateur' => $this->student->id_utilisateur, 'apogee' => '21888111', 'niveau' => 'BDCC2']);
        $this->join($clubA, $this->student);
        $this->join($clubB, $this->student);
        $this->actingAs($this->staff)
            ->putJson("/api/clubs/{$clubA}/mandats/{$bureauA}/membres", ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'Président'])
            ->assertOk();
        $this->actingAs($this->staff)
            ->putJson("/api/clubs/{$clubB}/mandats/{$bureauB}/membres", ['id_utilisateur' => $this->student->id_utilisateur, 'fonction' => 'Trésorier'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_utilisateur');

        // Club B show endpoint flags this student as ineligible for bureau.
        $showB = $this->actingAs($this->staff)->getJson("/api/clubs/{$clubB}")->assertOk();
        $memberB = collect($showB->json('membres'))->firstWhere('id', $this->student->id_utilisateur);
        $this->assertFalse($memberB['eligible_bureau']);
        $this->assertSame('Club Test', $memberB['other_bureau_club']);
    }

    public function test_opening_a_new_year_closes_the_old_mandate_which_becomes_read_only(): void
    {
        $id = $this->club();
        $this->join($id, $this->student);
        $last = new AnneeUniversitaire(AnneeUniversitaire::current()->debut - 1);
        $old = DB::table('bureau')->insertGetId(['date_debut_mandat' => $last->start(), 'date_fin_mandat' => null, 'statut_mandat' => 'actif', 'id_club' => $id], 'id_bureau');

        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertCreated();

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
        $this->actingAs($this->sponsor)->postJson("/api/clubs/{$id}/mandats")->assertForbidden();
        $this->actingAs($this->staff)->postJson("/api/clubs/{$id}/mandats")->assertCreated();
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
