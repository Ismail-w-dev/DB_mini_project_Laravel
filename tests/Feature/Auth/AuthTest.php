<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        if (! extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('Enable extension=pdo_sqlite in php.ini to run the database tests.');
        }

        parent::setUp();

        // etudiant was created directly in Supabase, so no migration creates it here.
        if (! Schema::hasTable('etudiant')) {
            Schema::create('etudiant', function (Blueprint $table) {
                $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('apogee', 50)->unique();
                $table->string('niveau', 50)->nullable();
            });
        }

        $this->withHeader('Origin', 'http://localhost:5173');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        return [
            'prenom' => 'Salma',
            'nom' => 'Alaoui',
            'email' => 'Salma.Alaoui-etu@etu.univh2c.ma',
            'tel' => '06 12 34 56 78',
            'apogee' => '20123456',
            'niveau' => 'Bac+3',
            'password' => 'motdepasse1',
            'password_confirmation' => 'motdepasse1',
            ...$overrides,
        ];
    }

    public function test_a_student_can_register_and_is_logged_in(): void
    {
        $this->postJson('/api/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('data.email', 'salma.alaoui-etu@etu.univh2c.ma')
            ->assertJsonPath('data.role', 'etudiant')
            ->assertJsonPath('data.etudiant.apogee', '20123456')
            ->assertJsonMissingPath('data.password');

        $this->assertAuthenticated('web');

        // Forget the in-memory user so the next request reads it from the session.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('data.prenom', 'Salma');
    }

<<<<<<< HEAD
=======
    public function test_each_account_keeps_the_name_it_was_registered_with(): void
    {
        $this->postJson('/api/register', $this->registration(['prenom' => 'Salma', 'nom' => 'Alaoui']))->assertCreated();
        $this->postJson('/api/logout')->assertNoContent();
        $this->postJson('/api/register', $this->registration([
            'prenom' => 'Youssef', 'nom' => 'Bennani', 'email' => 'youssef.bennani-etu@etu.univh2c.ma', 'apogee' => '20123457',
        ]))->assertCreated()->assertJsonPath('data.prenom', 'Youssef')->assertJsonPath('data.nom', 'Bennani');

        $this->assertDatabaseHas('users', ['email' => 'salma.alaoui-etu@etu.univh2c.ma', 'prenom' => 'Salma', 'nom' => 'Alaoui']);
        $this->assertDatabaseHas('users', ['email' => 'youssef.bennani-etu@etu.univh2c.ma', 'prenom' => 'Youssef', 'nom' => 'Bennani']);
    }

>>>>>>> 4d04360 (club workflow)
    public function test_public_sign_up_cannot_choose_a_role(): void
    {
        $this->postJson('/api/register', $this->registration(['role' => 'administration']))
            ->assertCreated()
            ->assertJsonPath('data.role', 'etudiant');
    }

    public function test_email_and_apogee_must_be_unique(): void
    {
        $this->postJson('/api/register', $this->registration())->assertCreated();

        $this->postJson('/api/register', $this->registration(['email' => 'SALMA.alaoui-etu@etu.univh2c.ma']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'apogee']);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_invalid_registration_data_is_rejected(): void
    {
        $this->postJson('/api/register', $this->registration([
            'apogee' => 'abc', 'niveau' => 'Bac+9', 'tel' => 'x', 'password' => 'court', 'password_confirmation' => 'autre',
        ]))->assertJsonValidationErrors(['apogee', 'niveau', 'tel', 'password']);
    }

    public function test_a_user_can_log_in_and_out(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.id', $user->id_utilisateur);
        $this->assertAuthenticatedAs($user, 'web');

        $this->postJson('/api/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_login_is_blocked_after_five_failures(): void
    {
        $user = User::factory()->create();
        $wrong = ['email' => $user->email, 'password' => 'wrong'];

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', $wrong)->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_guests_cannot_read_the_current_user(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_password_can_be_reset_from_the_emailed_link(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();

        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user, &$token) {
            $token = $mail->token;

            return str_starts_with($mail->toMail($user)->actionUrl, 'http://localhost:5173/reinitialiser-mot-de-passe?token=');
        });

        $new = ['email' => $user->email, 'password' => 'nouveau123', 'password_confirmation' => 'nouveau123'];
        $this->postJson('/api/reset-password', [...$new, 'token' => 'faux'])->assertJsonValidationErrors('token');
        $this->postJson('/api/reset-password', [...$new, 'token' => $token])->assertOk();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'nouveau123'])->assertOk();
    }

    /**
     * The API path called by the React page opened from the email.
     */
    private function verificationPath(User $user): string
    {
        $path = null;
        Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user, &$path) {
            $path = Str::replaceStart('http://localhost:5173/verifier-email', '/api/email/verify', $mail->toMail($user)->actionUrl);

            return true;
        });

        return $path;
    }

    public function test_sign_up_sends_a_link_that_confirms_the_address(): void
    {
        Notification::fake();
        $this->postJson('/api/register', $this->registration())->assertJsonPath('data.email_verified', false);

        $user = User::sole();
        $path = $this->verificationPath($user);

        // The link also works in a browser where the user is not logged in.
        $this->postJson('/api/logout')->assertNoContent();
        $this->postJson($path.'0')->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());

        $this->postJson($path)->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_confirmation_link_expires(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->postJson('/api/email/resend')->assertOk();
        $path = $this->verificationPath($user);

        $this->travel(61)->minutes();
        $this->postJson($path)->assertForbidden();
    }

    public function test_a_mistyped_address_can_be_corrected_until_it_is_confirmed(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->postJson('/api/email/resend')->assertOk();
        $oldPath = $this->verificationPath($user);

        $this->putJson('/api/email', ['email' => 'Salma.Correcte-etu@etu.univh2c.ma'])
            ->assertOk()
            ->assertJsonPath('data.email', 'salma.correcte-etu@etu.univh2c.ma');
        $this->postJson($oldPath)->assertForbidden();

        $user->refresh()->markEmailAsVerified();
        $this->travel(61)->seconds(); // past the limit of two emails per minute
        $this->putJson('/api/email', ['email' => 'salma.autre-etu@etu.univh2c.ma'])->assertForbidden();
    }

    public function test_sign_up_requires_a_student_address(): void
    {
        $refused = [
            'salma@gmail.com',
            'salma.alaoui@etu.univh2c.ma',
            'salma-etu@etu.univh2c.ma',
            'salma.alaoui-etu@univh2c.ma',
            'salma.alaoui-etu@etu.univh2c.ma.example.com',
            'salma.alaoui-etu@etuXunivh2c.ma',
        ];

        foreach ($refused as $email) {
            $this->postJson('/api/register', $this->registration(['email' => $email]))->assertJsonValidationErrors('email');
        }

        $this->postJson('/api/register', $this->registration(['email' => 'Salma.El-Alaoui2-etu@etu.univh2c.ma']))->assertCreated();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'inconnu@example.com'])->assertOk()->json();

        $this->assertSame($known, $unknown);
    }

    public function test_phone_number_is_optional_at_sign_up(): void
    {
        $this->postJson('/api/register', $this->registration(['tel' => '']))
            ->assertCreated()
            ->assertJsonPath('data.tel', null);
    }
}
