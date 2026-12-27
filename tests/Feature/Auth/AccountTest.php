<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\AccountAlert;
use App\Notifications\ConfirmNewEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_EMAIL = 'salma.nouveau-etu@etu.univh2c.ma';

    private User $user;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();

        // etudiant was created directly in Supabase, so no migration creates it here.
        if (! Schema::hasTable('etudiant')) {
            Schema::create('etudiant', function (Blueprint $table) {
                $table->foreignUuid('id_utilisateur')->primary();
                $table->string('apogee', 50);
                $table->string('niveau', 50)->nullable();
            });
        }

        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->user = User::factory()->create(['email' => 'salma.alaoui-etu@etu.univh2c.ma']);
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => User::ROLE_RESPONSABLE]);
    }

    private function requestEmailChange(string $email = self::NEW_EMAIL): string
    {
        $this->postJson('/api/account/email', ['email' => $email, 'current_password' => 'password'])->assertOk();

        $token = null;
        Notification::assertSentOnDemand(ConfirmNewEmail::class, function ($mail, $channels, AnonymousNotifiable $to) use ($email, &$token) {
            if ($to->routes['mail'] !== $email) {
                return false;
            }
            $token = Str::afterLast($mail->toMail($to)->actionUrl, '/');

            return true;
        });

        return $token;
    }

    public function test_every_change_needs_the_current_password(): void
    {
        $this->actingAs($this->user);
        $wrong = ['current_password' => 'faux'];

        $this->putJson('/api/account/profile', ['prenom' => 'Salma', 'nom' => 'Benali', ...$wrong])->assertJsonValidationErrors('current_password');
        $this->postJson('/api/account/email', ['email' => self::NEW_EMAIL, ...$wrong])->assertJsonValidationErrors('current_password');
        $this->putJson('/api/account/profile', ['prenom' => 'Salma', 'nom' => 'Benali'])->assertJsonValidationErrors('current_password');

        Notification::assertNothingSent();
        $this->assertSame($this->user->only('prenom', 'email', 'password'), $this->user->fresh()->only('prenom', 'email', 'password'));
    }

    public function test_guessing_the_current_password_is_blocked_after_five_failures(): void
    {
        $this->actingAs($this->staff());
        $data = ['prenom' => 'Salma', 'nom' => 'Benali'];

        foreach (range(1, 5) as $attempt) {
            $this->putJson('/api/account/profile', [...$data, 'current_password' => 'faux'])->assertUnprocessable();
        }
        $this->putJson('/api/account/profile', [...$data, 'current_password' => 'password'])->assertTooManyRequests();

        $this->travel(16)->minutes();
        $this->putJson('/api/account/profile', [...$data, 'current_password' => 'password'])->assertOk();
    }

    public function test_a_student_cannot_change_the_official_name_but_can_change_the_phone(): void
    {
        $this->user->update(['prenom' => 'Lina', 'nom' => 'McDonald']);
        $this->actingAs($this->user);
        $names = $this->user->only('prenom', 'nom');

        $this->putJson('/api/account/profile', ['prenom' => 'Sara', 'nom' => 'Tazi', 'tel' => '', 'current_password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('prenom');
        $this->putJson('/api/account/profile', [...$names, 'tel' => '06 11 22 33 44', 'current_password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.nom', 'McDonald')
            ->assertJsonPath('data.tel', '06 11 22 33 44');
    }

    public function test_profile_can_be_changed_but_not_the_role(): void
    {
        $this->actingAs($this->staff())
            ->putJson('/api/account/profile', [
                'prenom' => 'lina', 'nom' => 'el mansouri', 'tel' => '', 'role' => 'administration', 'current_password' => 'password',
            ])
            ->assertOk()
            ->assertJsonPath('data.prenom', 'Lina')
            ->assertJsonPath('data.nom', 'El Mansouri')
            ->assertJsonPath('data.tel', null)
            ->assertJsonPath('data.role', User::ROLE_RESPONSABLE);
    }

    public function test_profile_names_reject_digits_trolls_and_malformed_values(): void
    {
        $this->actingAs($this->user);

        foreach (['Salma2', '12345', 'A', 'Aaaali', 'Troll', 'Admin', 'Salma--Ali', '-Salma'] as $badName) {
            $this->putJson('/api/account/profile', [
                'prenom' => $badName, 'nom' => 'Benali', 'tel' => '', 'current_password' => 'password',
            ])->assertUnprocessable()->assertJsonValidationErrors('prenom');
        }
    }

    public function test_name_can_only_be_changed_once_every_48_hours(): void
    {
        $this->actingAs($this->staff());

        // First name change succeeds and activates the 48-hour cooldown.
        $this->putJson('/api/account/profile', [
            'prenom' => 'Lina', 'nom' => 'Tazi', 'tel' => '06 11 22 33 44', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('data.prenom', 'Lina');

        // A second name change within 48 hours is refused.
        $this->putJson('/api/account/profile', [
            'prenom' => 'Sara', 'nom' => 'Tazi', 'tel' => '06 11 22 33 44', 'current_password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('prenom');

        // Phone-only change is still allowed during the 48-hour name cooldown.
        $this->putJson('/api/account/profile', [
            'prenom' => 'Lina', 'nom' => 'Tazi', 'tel' => '06 55 66 77 88', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('data.tel', '06 55 66 77 88');

        // After 48 hours, changing the name is allowed again.
        $this->travel(49)->hours();
        $this->putJson('/api/account/profile', [
            'prenom' => 'Sara', 'nom' => 'Tazi', 'tel' => '06 55 66 77 88', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('data.prenom', 'Sara');
    }

    public function test_email_changes_only_after_the_new_address_is_confirmed(): void
    {
        $this->actingAs($this->user);
        $token = $this->requestEmailChange();

        $this->assertSame('salma.alaoui-etu@etu.univh2c.ma', $this->user->fresh()->email);
        $this->postJson('/api/account/email/confirm/faux')->assertForbidden();

        $this->postJson("/api/account/email/confirm/{$token}")->assertOk()->assertJsonPath('data.email', self::NEW_EMAIL);
        $this->assertSame(self::NEW_EMAIL, $this->user->fresh()->email);
        $this->postJson("/api/account/email/confirm/{$token}")->assertForbidden();

        // The old address is warned twice: at the request and at the change.
        $warned = Notification::sent(new AnonymousNotifiable, AccountAlert::class,
            fn ($alert, $channels, $to) => $to->routes['mail'] === 'salma.alaoui-etu@etu.univh2c.ma');
        $this->assertCount(2, $warned);
    }

    public function test_student_email_change_tracks_pending_progress_and_can_be_cancelled(): void
    {
        $this->actingAs($this->user);
        $token = $this->requestEmailChange();

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('data.pending_email_change.masked_email', 's****************@etu.univh2c.ma');

        $this->deleteJson('/api/account/email')
            ->assertOk()
            ->assertJsonPath('data.pending_email_change', null);

        $this->postJson("/api/account/email/confirm/{$token}")->assertForbidden();
    }

    public function test_email_change_link_is_tied_to_the_account_and_expires(): void
    {
        $this->actingAs($this->user);
        $token = $this->requestEmailChange();

        $this->actingAs(User::factory()->create())->postJson("/api/account/email/confirm/{$token}")->assertForbidden();

        $this->travel(31)->minutes();
        $this->actingAs($this->user)->postJson("/api/account/email/confirm/{$token}")->assertForbidden();
    }

    public function test_a_second_email_change_cancels_the_first_link(): void
    {
        $this->actingAs($this->user);
        $first = $this->requestEmailChange('salma.faute-etu@etu.univh2c.ma');
        $this->requestEmailChange();

        $this->postJson("/api/account/email/confirm/{$first}")->assertForbidden();
    }

    public function test_new_email_must_be_free_different_and_a_student_address(): void
    {
        User::factory()->create(['email' => self::NEW_EMAIL]);
        $this->actingAs($this->user);

        foreach ([self::NEW_EMAIL, $this->user->email, 'salma@gmail.com'] as $email) {
            $this->postJson('/api/account/email', ['email' => $email, 'current_password' => 'password'])
                ->assertJsonValidationErrors('email');
        }
    }

    public function test_institutional_staff_accounts_cannot_self_change_email(): void
    {
        foreach ([User::ROLE_ADMINISTRATION, User::ROLE_RESPONSABLE, User::ROLE_MARRAIN_PARRAIN] as $role) {
            $staff = User::factory()->create(['role' => $role]);

            $this->actingAs($staff)
                ->getJson('/api/user')
                ->assertOk()
                ->assertJsonPath('data.is_institutional', true)
                ->assertJsonPath('data.can_change_email', false);

            $this->actingAs($staff)
                ->postJson('/api/account/email', ['email' => 'staff@example.com', 'current_password' => 'password'])
                ->assertForbidden();
        }
    }

    public function test_password_cannot_be_changed_directly_from_account(): void
    {
        $this->actingAs($this->user)
            ->putJson('/api/account/password', [
                'password' => 'nouveau123', 'password_confirmation' => 'nouveau123', 'current_password' => 'password',
            ])
            ->assertNotFound();
    }

    public function test_account_password_reset_link_requires_matching_email_and_logs_out_other_devices(): void
    {
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'password'])->assertOk();
        $this->getJson('/api/user')->assertOk();
        $otherDevice = session()->all();

        // Wrong email does not send a reset link.
        $this->postJson('/api/account/password-reset-link', ['email' => 'autre.etu-etu@etu.univh2c.ma'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        Notification::assertNothingSent();

        // Matching email sends a 15-minute reset link.
        $this->postJson('/api/account/password-reset-link', ['email' => $this->user->email])->assertOk();
        $token = Notification::sent($this->user, ResetPassword::class)->sole()->token;

        // Completing the reset updates the password and invalidates other active sessions.
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email,
            'token' => $token,
            'password' => 'Nouveau!2026',
            'password_confirmation' => 'Nouveau!2026',
        ])->assertOk();
        $this->assertTrue(Hash::check('Nouveau!2026', $this->user->fresh()->password));

        $this->app['auth']->forgetGuards();
        $this->withSession($otherDevice)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_demo_accounts_cannot_be_changed(): void
    {
        $demo = User::factory()->create(['email' => 'responsable@demo.enset.test', 'role' => User::ROLE_RESPONSABLE]);

        $this->actingAs($demo)->putJson('/api/account/profile', [
            'prenom' => 'Autre', 'nom' => 'Nom', 'current_password' => 'password',
        ])->assertJsonValidationErrors('current_password');

        $this->actingAs($demo)->postJson('/api/account/password-reset-link', [
            'email' => $demo->email,
        ])->assertJsonValidationErrors('email');

        Notification::assertNothingSent();
    }

    public function test_password_emails_cannot_be_spammed(): void
    {
        foreach ([$this->user->email, 'inconnu@example.com'] as $email) {
            $ask = fn () => $this->postJson('/api/forgot-password', ['email' => $email]);

            $ask()->assertOk();
            $ask()->assertTooManyRequests()->assertHeader('Retry-After');
            $this->travel(61)->seconds();
            $ask()->assertOk();
            $this->travel(61)->seconds();
            $ask()->assertOk();
            $this->travel(61)->seconds();
            $ask()->assertTooManyRequests();
        }

        Notification::assertSentToTimes($this->user, ResetPassword::class, 3);
    }

    public function test_reset_link_expires_after_fifteen_minutes(): void
    {
        $this->postJson('/api/forgot-password', ['email' => $this->user->email])->assertOk();
        $token = Notification::sent($this->user, ResetPassword::class)->sole()->token;

        $this->travel(16)->minutes();
        $this->postJson('/api/reset-password', [
            'email' => $this->user->email, 'token' => $token, 'password' => 'Nouveau!2026', 'password_confirmation' => 'Nouveau!2026',
        ])->assertJsonValidationErrors('token');
    }

    public function test_visitors_behind_the_trusted_proxy_are_counted_separately(): void
    {
        config(['trustedproxy.proxies' => '*']);

        foreach (range(1, 30) as $i) {
            $this->postJson('/api/forgot-password', ['email' => "a{$i}@example.com"], ['X-Forwarded-For' => '203.0.113.1'])->assertOk();
        }
        $this->postJson('/api/forgot-password', ['email' => 'b@example.com'], ['X-Forwarded-For' => '203.0.113.1'])->assertTooManyRequests();
        $this->postJson('/api/forgot-password', ['email' => 'c@example.com'], ['X-Forwarded-For' => '203.0.113.2'])->assertOk();
    }
}
