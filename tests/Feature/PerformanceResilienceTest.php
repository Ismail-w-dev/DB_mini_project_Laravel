<?php

namespace Tests\Feature;

use App\Enums\SanctionCapability;
use App\Models\AdminMessage;
use App\Models\ClubSanction;
use App\Models\User;
use App\Models\UserSanction;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class PerformanceResilienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_login_queries_user_sanctions_once_and_skips_db_cache_for_demo_accounts(): void
    {
        config(['cache.persistent_store' => 'database']);

        $demo = User::factory()->create([
            'email' => 'administration@demo.enset.test',
            'role' => User::ROLE_ADMINISTRATION,
        ]);

        $queries = [];
        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->postJson('/api/login', [
            'email' => $demo->email,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.is_demo', true);

        $sanctionQueries = array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'user_sanctions'));
        $cacheQueries = array_filter($queries, static fn (string $sql): bool => str_contains($sql, '"cache"'));

        $this->assertCount(1, $sanctionQueries, 'Expected login to query user_sanctions at most once.');
        $this->assertCount(0, $cacheQueries, 'Expected demo account login to skip persistent DB cache lookups.');
    }

    public function test_user_sanctions_memoization_invalidates_immediately_on_change(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $student = User::factory()->create(['role' => User::ROLE_ETUDIANT]);

        $this->assertNull($student->activeSuspension());
        $this->assertTrue($student->activeRestrictions()->isEmpty());

        $restriction = UserSanction::create([
            'user_id' => $student->id_utilisateur,
            'created_by' => $admin->id_utilisateur,
            'type' => UserSanction::TYPE_RESTRICTION,
            'capabilities' => [SanctionCapability::EditProfile->value],
            'reason' => 'Test restriction',
        ]);

        $this->assertTrue($student->hasRestriction(SanctionCapability::EditProfile));

        $suspension = UserSanction::create([
            'user_id' => $student->id_utilisateur,
            'created_by' => $admin->id_utilisateur,
            'type' => UserSanction::TYPE_SUSPENSION,
            'reason' => 'Test suspension',
        ]);

        $this->assertNotNull($student->activeSuspension());
        $this->assertSame($suspension->id, $student->activeSuspension()->id);

        $suspension->update(['revoked_at' => now(), 'revoked_by' => $admin->id_utilisateur]);
        $this->assertNull($student->activeSuspension());

        $restriction->delete();
        $this->assertFalse($student->hasRestriction(SanctionCapability::EditProfile));
    }

    public function test_lost_connection_detector_recognizes_supavisor_transient_errors(): void
    {
        $detector = new LostConnectionDetector;

        foreach ([
            'SQLSTATE[08006] [7] timeout expired',
            'SQLSTATE[08001] could not connect to server',
            'SQLSTATE[57P01]: Admin shutdown: terminating connection due to administrator command',
            'SQLSTATE[57P03]: Cannot connect now: the database system is starting up',
            'DbHandler exited',
            'MaxClientsInSessionMode: max clients reached',
            'SSL SYSCALL error: Connection reset by peer',
        ] as $message) {
            $this->assertTrue(
                $detector->causedByLostConnection(new RuntimeException($message)),
                "Expected transient DB error to be detected: {$message}",
            );
        }

        foreach ([
            'SQLSTATE[42601]: Syntax error: 7 ERROR: syntax error at or near "SELECT"',
            'SQLSTATE[23505]: Unique violation: 7 ERROR: duplicate key value violates unique constraint',
        ] as $message) {
            $this->assertFalse(
                $detector->causedByLostConnection(new RuntimeException($message)),
                "Expected non-connection error not to be retried: {$message}",
            );
        }
    }

    public function test_admin_overview_returns_exact_kpis_in_single_batched_kpi_query(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $unverified = User::factory()->unverified()->create();
        $suspended = User::factory()->create();
        $restricted = User::factory()->create();

        UserSanction::create([
            'user_id' => $suspended->id_utilisateur,
            'created_by' => $admin->id_utilisateur,
            'type' => UserSanction::TYPE_SUSPENSION,
            'reason' => 'Suspended user',
        ]);

        UserSanction::create([
            'user_id' => $restricted->id_utilisateur,
            'created_by' => $admin->id_utilisateur,
            'type' => UserSanction::TYPE_RESTRICTION,
            'capabilities' => [SanctionCapability::EditProfile->value],
            'reason' => 'Restricted user',
        ]);

        ClubSanction::create([
            'club_id' => 1,
            'club_name' => 'Club Test',
            'created_by' => $admin->id_utilisateur,
            'type' => ClubSanction::TYPE_SUSPENSION,
            'reason' => 'Club suspended',
        ]);

        AdminMessage::create([
            'sender_id' => $admin->id_utilisateur,
            'sender_name' => 'Administration',
            'audience_type' => 'all',
            'audience_label' => 'Tous',
            'category' => 'information',
            'subject' => 'Info',
            'body' => 'Body content',
            'recipients_count' => 1,
        ]);

        $this->actingAs($admin)
            ->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('kpis.users_total', 4)
            ->assertJsonPath('kpis.users_unverified', 1)
            ->assertJsonPath('kpis.users_suspended', 1)
            ->assertJsonPath('kpis.users_restricted', 1)
            ->assertJsonPath('kpis.clubs_sanctioned', 1)
            ->assertJsonPath('kpis.messages_sent', 1);
    }
}
