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

        $new = ['email' => $user->email, 'password' => 'Nouveau!2026', 'password_confirmation' => 'Nouveau!2026'];
        $this->postJson('/api/reset-password', [...$new, 'token' => 'faux'])->assertJsonValidationErrors('token');
        $this->postJson('/api/reset-password', [...$new, 'token' => $token])->assertOk();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Nouveau!2026'])->assertOk();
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

    public function test_confirmation_link_expires(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->actingAs($user)->postJson('/api/email/resend')->assertOk();
        $path = $this->verificationPath($user);

        $this->travel(61)->minutes();
        $this->postJson($path)->assertForbidden();
    }

    public function test_a_mistyped_address_can_be_corrected_until_it_is_confirmed(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['role' => User::ROLE_RESPONSABLE]);
        $this->actingAs($user)->postJson('/api/email/resend')->assertOk();
        $oldPath = $this->verificationPath($user);

        $this->putJson('/api/email', ['email' => 'Correcte@enset.test'])
            ->assertOk()
            ->assertJsonPath('data.email', 'correcte@enset.test');
        $this->postJson($oldPath)->assertForbidden();

        $user->refresh()->markEmailAsVerified();
        $this->travel(61)->seconds(); // past the limit of two emails per minute
        $this->putJson('/api/email', ['email' => 'autre@enset.test'])->assertForbidden();
    }

    public function test_forgot_password_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson('/api/forgot-password', ['email' => 'inconnu@example.com'])->assertOk()->json();

        $this->assertSame($known, $unknown);
    }
}
