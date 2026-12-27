<?php

namespace Tests\Feature;

use App\Models\StudentRoster;
use App\Models\User;
use App\Support\EmailMask;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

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
    }

    public function test_responses_include_security_headers(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
    }

    public function test_demo_accounts_cannot_request_or_complete_password_reset(): void
    {
        Notification::fake();
        $demo = User::factory()->create([
            'email' => 'responsable@demo.enset.test',
            'role' => User::ROLE_RESPONSABLE,
        ]);

        // Same 200 response as any account, but no reset email or token is created.
        $this->postJson('/api/forgot-password', ['email' => 'RESPONSABLE@DEMO.ENSET.TEST'])->assertOk();
        Notification::assertNothingSent();

        // Even if a token existed directly in the broker, reset must be refused.
        $token = Password::createToken($demo);
        $this->postJson('/api/reset-password', [
            'email' => 'responsable@demo.enset.test',
            'token' => $token,
            'password' => 'NewPassword!123',
            'password_confirmation' => 'NewPassword!123',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->assertTrue(Hash::check('password', $demo->fresh()->password));
    }

    public function test_login_blocks_password_spraying_from_one_ip(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->postJson('/api/login', [
                'email' => "student{$i}@example.com",
                'password' => 'CommonPassword123',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'student31@example.com',
            'password' => 'CommonPassword123',
        ])->assertTooManyRequests();
    }

    public function test_login_blocks_distributed_brute_force_on_one_account(): void
    {
        config(['trustedproxy.proxies' => '*']);
        $user = User::factory()->create();

        for ($i = 1; $i <= 15; $i++) {
            $this->postJson(
                '/api/login',
                ['email' => $user->email, 'password' => "wrong{$i}"],
                ['X-Forwarded-For' => "198.51.100.{$i}"]
            )->assertUnprocessable();
        }

        $this->postJson(
            '/api/login',
            ['email' => $user->email, 'password' => 'password'],
            ['X-Forwarded-For' => '198.51.100.99']
        )->assertTooManyRequests();
    }

    public function test_names_reject_markdown_and_html_injection_and_phone_requires_digits(): void
    {
        StudentRoster::create([
            'email' => 'salma.alaoui-etu@etu.univh2c.ma',
            'apogee' => '22000123',
            'niveau' => 'BDCC2',
            'annee_universitaire' => '2026-2027',
        ]);

        $this->postJson('/api/register', [
            'email' => 'salma.alaoui-etu@etu.univh2c.ma',
            'tel' => '---------',
            'password' => 'Securite!2026',
            'password_confirmation' => 'Securite!2026',
        ])->assertUnprocessable()->assertJsonValidationErrors(['tel']);

        $user = User::factory()->create(['email' => 'profile.check-etu@etu.univh2c.ma']);
        $this->actingAs($user)->putJson('/api/account/profile', [
            'prenom' => '[Verifier ici](https://evil.example)',
            'nom' => '<script>alert(1)</script>',
            'tel' => '---------',
            'current_password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors(['prenom', 'nom', 'tel']);

        // Valid accented, hyphenated, and apostrophe names succeed and auto-capitalize.
        $this->actingAs($user)->putJson('/api/account/profile', [
            'prenom' => 'fatima-zahra',
            'nom' => "m'barek élodie",
            'tel' => '+212 6 12 34 56 78',
            'current_password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.prenom', 'Fatima-Zahra')
            ->assertJsonPath('data.nom', "M'Barek Élodie");
    }

    public function test_masked_email_format_hides_local_part(): void
    {
        $this->assertSame('a*************@demo.enset.test', EmailMask::format('administration@demo.enset.test'));
        $this->assertSame('s***************@etu.univh2c.ma', EmailMask::format('salma.alaoui-etu@etu.univh2c.ma'));
    }

    public function test_dashboard_rejects_unauthenticated_unverified_and_out_of_range_years(): void
    {
        $this->getJson('/api/dashboard')->assertUnauthorized();

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->getJson('/api/dashboard')->assertForbidden();

        $verified = User::factory()->create();
        foreach (['0000-0001', '1800-1801', '2200-2201', '2026-2028', 'abc'] as $badYear) {
            $this->actingAs($verified)
                ->getJson("/api/dashboard?annee={$badYear}")
                ->assertUnprocessable()
                ->assertJsonValidationErrors('annee');
        }
    }

    public function test_password_reset_invalidates_other_active_sessions(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->getJson('/api/user')->assertOk();
        $otherSession = session()->all();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $token = Notification::sent($user, ResetPassword::class)->sole()->token;

        $this->postJson('/api/reset-password', [
            'email' => $user->email,
            'token' => $token,
            'password' => 'Nouveau!2026',
            'password_confirmation' => 'Nouveau!2026',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withSession($otherSession)->getJson('/api/user')->assertUnauthorized();
    }
}
