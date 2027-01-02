<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Support\AdminRoles;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\CreeTablesMetier;
use Tests\TestCase;

class AdminRolesTest extends TestCase
{
    use CreeTablesMetier, RefreshDatabase;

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
    }

    private function adminWithRole(?string $adminRole, string $prenom, string $nom): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMINISTRATION,
            'admin_role' => $adminRole,
            'prenom' => $prenom,
            'nom' => $nom,
        ]);
    }

    public function test_directeur_and_legacy_null_admin_role_have_full_admin_access(): void
    {
        foreach ([AdminRoles::DIRECTEUR, null] as $role) {
            $user = $this->adminWithRole($role, 'Omar', 'Bouattane');

            $this->actingAs($user)->getJson('/api/user')
                ->assertOk()
                ->assertJsonPath('data.admin_role', AdminRoles::DIRECTEUR);

            $this->actingAs($user)->getJson('/api/admin/overview')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/roster')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/users')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/clubs')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/club-requests')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/messages')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/audit-logs')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/activity-reports')->assertOk();
        }
    }

    public function test_adjoint_vie_etudiante_can_manage_clubs_and_club_requests_but_not_roster_or_user_measures(): void
    {
        $nezha = $this->adminWithRole(AdminRoles::ADJOINT_VIE_ETUDIANTE, 'Nezha', 'Benmousa');

        $this->actingAs($nezha)->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('admin_role', AdminRoles::ADJOINT_VIE_ETUDIANTE)
            ->assertJsonPath('promotions', []);

        $this->actingAs($nezha)->getJson('/api/admin/clubs')->assertOk();
        $this->actingAs($nezha)->getJson('/api/admin/club-requests')->assertOk();
        $this->actingAs($nezha)->getJson('/api/admin/activity-reports')->assertOk();
        $this->actingAs($nezha)->getJson('/api/admin/messages')->assertOk();
        $this->actingAs($nezha)->getJson('/api/admin/audit-logs')->assertOk();
        $this->actingAs($nezha)->getJson('/api/trombinoscopes')
            ->assertOk()
            ->assertJsonPath('peut_gerer', true);

        // Scoped out of scolarité roster, user management, archives, and site-wide announcements.
        // She reads the account list only to correct profiles (see UserProfileTest).
        $this->actingAs($nezha)->getJson('/api/admin/roster')->assertForbidden();
        $this->actingAs($nezha)->getJson('/api/admin/users')->assertOk();
        $this->actingAs($nezha)->postJson("/api/admin/users/{$nezha->id_utilisateur}/sanctions")->assertForbidden();
        $this->actingAs($nezha)->getJson('/api/admin/archives')->assertForbidden();
        $this->actingAs($nezha)->postJson('/api/admin/announcement', [
            'title' => 'Test',
            'body' => 'Body content',
            'level' => 'info',
        ])->assertForbidden();
    }

    public function test_adjoint_formation_can_manage_roster_users_and_archives_but_not_clubs_or_club_requests(): void
    {
        $khalifa = $this->adminWithRole(AdminRoles::ADJOINT_FORMATION, 'Khalifa', 'Mansouri');

        $this->actingAs($khalifa)->getJson('/api/admin/roster')->assertOk();
        $this->actingAs($khalifa)->getJson('/api/admin/users')->assertOk();
        $this->actingAs($khalifa)->getJson('/api/admin/archives')->assertOk();
        $this->actingAs($khalifa)->getJson('/api/admin/messages')->assertOk();

        $this->actingAs($khalifa)->getJson('/api/admin/clubs')->assertForbidden();
        $this->actingAs($khalifa)->getJson('/api/admin/club-requests')->assertForbidden();
        $this->actingAs($khalifa)->getJson('/api/admin/activity-reports')->assertForbidden();
        $this->actingAs($khalifa)->postJson('/api/clubs', [
            'nom' => 'Club Interdit',
            'categorie' => 'Scientifique',
        ])->assertForbidden();
        $this->actingAs($khalifa)->getJson('/api/trombinoscopes')
            ->assertOk()
            ->assertJsonPath('peut_gerer', false);
        $this->actingAs($khalifa)->postJson('/api/ade', ['email' => 'ade@enset-media.ac.ma'])->assertForbidden();
    }

    public function test_secretaire_general_can_publish_announcements_and_manage_users_but_not_club_requests(): void
    {
        $bouchra = $this->adminWithRole(AdminRoles::SECRETAIRE_GENERAL, 'Bouchra', 'Himer');

        $this->actingAs($bouchra)->getJson('/api/admin/users')->assertOk();
        $this->actingAs($bouchra)->getJson('/api/admin/archives')->assertOk();
        $this->actingAs($bouchra)->getJson('/api/admin/activity-reports')->assertOk();
        $this->actingAs($bouchra)->postJson('/api/admin/announcement', [
            'title' => 'Maintenance réseau',
            'body' => 'Une maintenance est prévue ce samedi matin.',
            'level' => 'info',
        ])->assertCreated();

        $this->actingAs($bouchra)->getJson('/api/admin/roster')->assertForbidden();
        $this->actingAs($bouchra)->getJson('/api/admin/club-requests')->assertForbidden();
        $this->actingAs($bouchra)->getJson('/api/admin/clubs')->assertForbidden();
    }

    public function test_finance_partenariat_and_recherche_are_scoped_to_reports_messages_and_audit(): void
    {
        foreach ([
            [AdminRoles::CHEF_SERVICE_FINANCIER, 'Hajar', 'Madinzi'],
            [AdminRoles::ADJOINT_PARTENARIAT, 'Mohamed', 'Rafik'],
            [AdminRoles::ADJOINT_RECHERCHE, 'Abdelhadi', 'Raihani'],
        ] as [$role, $prenom, $nom]) {
            $user = $this->adminWithRole($role, $prenom, $nom);

            $this->actingAs($user)->getJson('/api/admin/activity-reports')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/messages')->assertOk();
            $this->actingAs($user)->getJson('/api/admin/audit-logs')->assertOk();

            $this->actingAs($user)->getJson('/api/admin/roster')->assertForbidden();
            $this->actingAs($user)->getJson('/api/admin/users')->assertForbidden();
            $this->actingAs($user)->getJson('/api/admin/clubs')->assertForbidden();
            $this->actingAs($user)->getJson('/api/admin/club-requests')->assertForbidden();
        }
    }
}
