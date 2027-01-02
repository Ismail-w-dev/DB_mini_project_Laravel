<?php

namespace Tests\Feature\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Support\AdminRoles;
use App\Support\AnneeUniversitaire;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $directeur;

    private User $adjointe;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('etudiant', function (Blueprint $table) {
            $table->foreignUuid('id_utilisateur')->primary();
            $table->string('apogee', 50);
            $table->string('niveau', 50)->nullable();
        });
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->directeur = $this->admin(AdminRoles::DIRECTEUR);
        $this->adjointe = $this->admin(AdminRoles::ADJOINT_VIE_ETUDIANTE);
        $this->student = User::factory()->create([
            'prenom' => 'Salma',
            'nom' => 'Alaoui',
            'email' => 'salma.alaoui-etu@etu.univh2c.ma',
            'role' => User::ROLE_ETUDIANT,
        ]);
    }

    private function admin(string $role): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATION, 'admin_role' => $role]);
    }

    private function jpeg(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(20, 20));

        return 'data:image/jpeg;base64,'.base64_encode((string) ob_get_clean());
    }

    private function profile(User $target): string
    {
        return "/api/admin/users/{$target->id_utilisateur}/profile";
    }

    public function test_director_and_student_life_deputy_edit_name_phone_and_photo(): void
    {
        foreach ([[$this->directeur, 'Salma-Zahra'], [$this->adjointe, 'Salima']] as [$actor, $prenom]) {
            $this->actingAs($actor)->putJson($this->profile($this->student), [
                'prenom' => mb_strtolower($prenom),
                'nom' => 'el alaoui',
                'tel' => '0612345678',
                'photo' => $this->jpeg(),
            ])->assertOk();

            $this->assertSame([$prenom, 'El Alaoui', '0612345678'], array_values($this->student->fresh()->only(['prenom', 'nom', 'tel'])));

            $row = collect($this->getJson('/api/admin/users?q=salma.alaoui')->assertOk()->json('data'))->sole();
            $this->assertTrue($row['can_edit_profile']);
            $this->get($row['photo'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        }

        $log = AdminAuditLog::query()->where('action', 'user.profile_updated')->oldest('id')->firstOrFail();
        $this->assertSame('Alaoui', $log->metadata['from']['nom']);
        $this->assertSame('El Alaoui', $log->metadata['to']['nom']);
        $this->assertSame('updated', $log->metadata['photo']);
    }

    public function test_only_submitted_fields_change_and_null_removes_the_photo(): void
    {
        $this->actingAs($this->adjointe)->putJson($this->profile($this->student), ['photo' => $this->jpeg()])->assertOk();
        $this->putJson($this->profile($this->student), ['nom' => 'Bennani'])->assertOk();
        $this->assertDatabaseCount('user_photos', 1);
        $this->assertSame('Salma', $this->student->fresh()->prenom);

        $this->putJson($this->profile($this->student), ['photo' => null])->assertOk();
        $this->assertDatabaseCount('user_photos', 0);

        $this->putJson($this->profile($this->student), ['nom' => 'Bennani', 'photo' => null])->assertOk();
        $this->assertSame(3, AdminAuditLog::query()->count());
    }

    public function test_invalid_values_save_nothing(): void
    {
        $url = $this->profile($this->student);
        $this->actingAs($this->directeur)->putJson($url, ['nom' => 'Bennani', 'photo' => 'data:image/jpeg;base64,'.base64_encode('<svg/>')])
            ->assertUnprocessable()->assertJsonValidationErrors('photo');
        $this->putJson($url, ['prenom' => ''])->assertJsonValidationErrors('prenom');
        $this->putJson($url, ['nom' => 'X1'])->assertJsonValidationErrors('nom');
        $this->putJson($url, ['role' => User::ROLE_ADMINISTRATION, 'email' => 'autre@enset.test'])->assertOk();

        $this->assertSame(
            ['Alaoui', $this->student->email, User::ROLE_ETUDIANT],
            array_values($this->student->fresh()->only(['nom', 'email', 'role'])),
        );
        $this->assertDatabaseCount('admin_audit_logs', 0);
    }

    public function test_a_student_name_is_also_corrected_in_the_roster(): void
    {
        DB::table('student_roster')->insert([
            'email' => $this->student->email, 'prenom' => 'Salma', 'nom' => 'Alaoui', 'apogee' => '2201457',
            'niveau' => 'GLSID1', 'annee_universitaire' => '2026-2027', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->adjointe)->putJson($this->profile($this->student), ['nom' => 'Bennani'])->assertOk();

        $this->assertDatabaseHas('student_roster', ['email' => $this->student->email, 'prenom' => 'Salma', 'nom' => 'Bennani']);
    }

    public function test_the_level_changes_with_the_profile_and_follows_the_bureau_rules(): void
    {
        $url = $this->profile($this->student);
        $this->actingAs($this->adjointe)->putJson($url, ['niveau' => 'GLSID2'])->assertJsonValidationErrors('niveau');

        DB::table('etudiant')->insert(['id_utilisateur' => $this->student->id_utilisateur, 'apogee' => '2201457', 'niveau' => 'GLSID1']);
        DB::table('student_roster')->insert([
            'email' => $this->student->email, 'prenom' => 'Salma', 'nom' => 'Alaoui', 'apogee' => '2201457',
            'niveau' => 'GLSID1', 'annee_universitaire' => '2026-2027', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->putJson($url, ['nom' => 'Bennani', 'niveau' => 'GLSID2'])->assertOk();
        $this->assertDatabaseHas('etudiant', ['apogee' => '2201457', 'niveau' => 'GLSID2']);
        $this->assertDatabaseHas('student_roster', ['apogee' => '2201457', 'niveau' => 'GLSID2', 'nom' => 'Bennani']);
        $log = AdminAuditLog::query()->sole();
        $this->assertSame(['GLSID1', 'GLSID2'], [$log->metadata['from']['niveau'], $log->metadata['to']['niveau']]);

        Schema::create('ade', function (Blueprint $table) {
            $table->id('id_ade');
            $table->string('annee_universitaire');
        });
        Schema::create('composer', function (Blueprint $table) {
            $table->unsignedBigInteger('id_ade');
            $table->uuid('id_utilisateur');
            $table->string('poste');
        });
        DB::table('ade')->insert(['id_ade' => 1, 'annee_universitaire' => AnneeUniversitaire::current()->label()]);
        DB::table('composer')->insert(['id_ade' => 1, 'id_utilisateur' => $this->student->id_utilisateur, 'poste' => 'Trésorier']);

        $this->putJson($url, ['nom' => 'Tazi', 'niveau' => 'GLSID3'])->assertJsonValidationErrors('niveau');
        $this->assertSame('Bennani', $this->student->fresh()->nom);
        $this->assertDatabaseHas('etudiant', ['apogee' => '2201457', 'niveau' => 'GLSID2']);

        $parrain = User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]);
        $this->putJson($this->profile($parrain), ['niveau' => 'GLSID2'])->assertJsonValidationErrors('niveau');
    }

    public function test_other_roles_are_refused(): void
    {
        $others = [
            $this->student,
            User::factory()->create(['role' => User::ROLE_MARRAIN_PARRAIN]),
            $this->admin(AdminRoles::ADJOINT_FORMATION),
            $this->admin(AdminRoles::SECRETAIRE_GENERAL),
            $this->admin(AdminRoles::CHEF_SERVICE_FINANCIER),
        ];
        foreach ($others as $actor) {
            $this->actingAs($actor)->putJson($this->profile($this->student), ['nom' => 'Bennani'])->assertForbidden();
        }
        $this->assertSame('Alaoui', $this->student->fresh()->nom);
    }

    public function test_own_demo_and_administration_accounts_are_protected(): void
    {
        $demo = User::factory()->create(['email' => 'etudiant@demo.enset.test', 'role' => User::ROLE_ETUDIANT]);
        $data = ['nom' => 'Bennani'];

        $this->actingAs($this->adjointe)->putJson($this->profile($this->directeur), $data)->assertForbidden();
        $this->putJson($this->profile($this->adjointe), $data)->assertForbidden();
        $this->putJson($this->profile($demo), $data)->assertForbidden();

        $this->actingAs($this->directeur)->putJson($this->profile($this->directeur), $data)->assertForbidden();
        $this->putJson($this->profile($this->adjointe), $data)->assertOk();
    }

    public function test_the_account_list_adds_a_single_query_for_photos_whatever_its_size(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->adjointe)->getJson('/api/admin/users')->assertOk();

            return collect(DB::getQueryLog())->filter(fn (array $q) => ! str_contains($q['query'], 'sqlite_master'))->count();
        };
        $count();
        $few = $count();
        User::factory()->count(20)->create();

        $this->assertSame($few, $count());
    }
}
