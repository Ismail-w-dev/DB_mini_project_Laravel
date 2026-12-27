<?php

namespace Tests\Feature\Auth;

use App\Models\StudentRoster;
use App\Models\User;
use App\Notifications\AccountAlreadyActive;
use App\Notifications\ActivateAccount;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActivationTest extends TestCase
{
    use RefreshDatabase;

    private const EMAIL = 'salma.alaoui-etu@etu.univh2c.ma';

    private const PASSWORD = ['password' => 'Securite!2026'];

    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasTable('etudiant')) {
            Schema::create('etudiant', function (Blueprint $table) {
                $table->foreignUuid('id_utilisateur')->primary()->constrained('users', 'id_utilisateur')->cascadeOnDelete();
                $table->string('apogee', 50)->unique();
                $table->string('niveau', 50)->nullable();
            });
        }

        Notification::fake();
        $this->withHeader('Origin', 'http://localhost:5173');
        StudentRoster::create(['email' => self::EMAIL, 'apogee' => '20123456', 'niveau' => 'BDCC2']);
    }

    private function linkSentTo(string $email): string
    {
        $path = null;
        Notification::assertSentOnDemand(ActivateAccount::class, function (ActivateAccount $mail, array $channels, AnonymousNotifiable $to) use ($email, &$path) {
            if ($to->routes['mail'] !== $email) {
                return false;
            }
            $path = Str::replaceStart('http://localhost:5173/activer-compte', '/api/activation', $mail->toMail($to)->actionUrl);

            return true;
        });

        return $path;
    }

    private function requestLink(string $email = self::EMAIL): string
    {
        $this->postJson('/api/activation', ['email' => $email])->assertOk();

        return $this->linkSentTo($email);
    }

    public function test_a_listed_student_activates_the_account_from_the_link(): void
    {
        $path = $this->requestLink();
        $this->assertDatabaseCount('users', 0);

        $this->getJson($path)->assertOk()->assertExactJson(['data' => [
            'prenom' => 'Salma', 'nom' => 'Alaoui', 'email' => self::EMAIL, 'apogee' => '20123456', 'niveau' => 'BDCC2',
        ]]);

        $this->postJson($path, [...self::PASSWORD, 'nom' => 'Pirate', 'apogee' => '99999999', 'role' => 'administration'])
            ->assertCreated()
            ->assertJsonPath('data.nom', 'Alaoui')
            ->assertJsonPath('data.role', 'etudiant')
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.etudiant.apogee', '20123456');
        $this->assertAuthenticated('web');

        $this->getJson($path)->assertConflict();
        $this->postJson($path, self::PASSWORD)->assertConflict();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_the_answer_never_reveals_who_is_listed_or_active(): void
    {
        User::factory()->create(['email' => 'aya.active-etu@etu.univh2c.ma']);
        StudentRoster::create(['email' => 'aya.active-etu@etu.univh2c.ma', 'apogee' => '20123457', 'niveau' => 'CCN1']);

        $answers = array_map(
            fn (string $email) => $this->postJson('/api/activation', ['email' => $email])->assertOk()->json(),
            [self::EMAIL, 'aya.active-etu@etu.univh2c.ma', 'non.inscrit-etu@etu.univh2c.ma'],
        );

        $this->assertCount(1, array_unique($answers, SORT_REGULAR));
        Notification::assertSentOnDemandTimes(ActivateAccount::class, 1);
        Notification::assertSentOnDemandTimes(AccountAlreadyActive::class, 1);
    }

    public function test_a_link_cannot_be_forged_and_expires(): void
    {
        $path = $this->requestLink();
        $other = StudentRoster::create(['email' => 'aya.autre-etu@etu.univh2c.ma', 'apogee' => '20123457', 'niveau' => 'CCN1']);

        $this->getJson($path.'0')->assertForbidden();
        $this->getJson("/api/activation/{$other->id}/".sha1($other->email))->assertForbidden();
        $this->getJson(preg_replace('#/activation/\d+/#', "/activation/{$other->id}/", $path))->assertForbidden();

        $this->travel(61)->minutes();
        $this->getJson($path)->assertForbidden();
        $this->postJson($path, self::PASSWORD)->assertForbidden();
    }

    public function test_an_old_unconfirmed_account_is_taken_back_by_the_mailbox_owner(): void
    {
        $squatter = User::factory()->unverified()->create(['email' => self::EMAIL, 'password' => 'Pirate!2026x']);
        $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => 'Pirate!2026x'])->assertOk();
        $this->postJson('/api/email/resend')->assertOk();
        $path = $this->linkSentTo(self::EMAIL);
        $this->putJson('/api/email', ['email' => 'aya.autre-etu@etu.univh2c.ma'])->assertForbidden();
        $squatterSession = $this->app['session']->all();
        $this->postJson('/api/logout');
        $this->app['auth']->forgetGuards();

        $this->postJson($path, self::PASSWORD)->assertCreated()->assertJsonPath('data.id', $squatter->id_utilisateur);

        $this->app['auth']->forgetGuards();
        $this->withSession($squatterSession)->getJson('/api/user')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => 'Pirate!2026x'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => self::EMAIL, 'password' => 'Securite!2026'])->assertOk();
    }

    public function test_weak_passwords_are_rejected(): void
    {
        $path = $this->requestLink();

        foreach (['court', 'motdepasse1!', 'Motdepasse1 ', 'Salma!2026', 'Pass!20123456'] as $weak) {
            $this->postJson($path, ['password' => $weak])->assertJsonValidationErrors('password');
        }
        $this->assertDatabaseCount('users', 0);
    }

    public function test_only_a_student_address_is_accepted(): void
    {
        foreach (['salma@gmail.com', 'salma-etu@etu.univh2c.ma', self::EMAIL.'.example.com'] as $email) {
            $this->postJson('/api/activation', ['email' => $email])->assertJsonValidationErrors('email');
        }
        $this->postJson('/api/activation', ['email' => ['x']])->assertStatus(422);
    }

    public function test_a_student_added_by_the_administration_can_activate_right_away(): void
    {
        $email = 'nora.elfassi-etu@etu.univh2c.ma';
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);

        $this->postJson('/api/activation', ['email' => $email])->assertOk();
        Notification::assertNothingSent();

        $this->actingAs($admin)->postJson('/api/admin/roster', [
            'email' => $email, 'prenom' => 'nora', 'nom' => 'el fassi', 'apogee' => '24005678', 'niveau' => 'GIL1',
        ])->assertCreated();
        $this->postJson('/api/logout');
        $this->app['auth']->forgetGuards();

        $this->travel(61)->seconds();
        $this->postJson($this->requestLink($email), self::PASSWORD)
            ->assertCreated()
            ->assertJsonPath('data.nom', 'El Fassi')
            ->assertJsonPath('data.etudiant.niveau', 'GIL1');
    }

    public function test_a_student_can_retry_several_times_before_being_limited(): void
    {
        foreach (range(1, 8) as $attempt) {
            $this->postJson('/api/activation', ['email' => self::EMAIL])->assertOk();
            $this->travel(31)->seconds();
        }

        $this->postJson('/api/activation', ['email' => self::EMAIL])->assertTooManyRequests();
        $this->postJson('/api/activation', ['email' => 'aya.tazi-etu@etu.univh2c.ma'])->assertOk();

        $this->travel(61)->minutes();
        $this->postJson('/api/activation', ['email' => self::EMAIL])->assertOk();
    }

    public function test_archived_verified_account_cannot_crash_activation(): void
    {
        $path = $this->requestLink();
        $archived = User::factory()->create(['email' => self::EMAIL]);
        $archived->forceFill(['archived_at' => now()])->save();

        $this->postJson($path, self::PASSWORD)->assertConflict();
        $this->postJson('/api/activation', ['email' => self::EMAIL])->assertOk();
        Notification::assertSentOnDemand(AccountAlreadyActive::class);
    }
}
