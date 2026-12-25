<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountAlert;
use App\Services\Administration\CommunicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LangueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Origin', 'http://localhost:5173');
    }

    public function test_la_langue_du_compte_est_enregistree_et_limitee_aux_trois_langues(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_RESPONSABLE]);

        $this->actingAs($user)->putJson('/api/account/locale', ['locale' => 'ar'])->assertOk()->assertJsonPath('data.locale', 'ar');
        $this->assertSame('ar', $user->fresh()->locale);
        $this->putJson('/api/account/locale', ['locale' => 'es'])->assertUnprocessable();
    }

    public function test_un_compte_de_demonstration_ne_change_pas_la_langue_des_autres(): void
    {
        $demo = User::factory()->create(['email' => 'demo@demo.enset.test', 'role' => User::ROLE_RESPONSABLE]);

        $this->actingAs($demo)->putJson('/api/account/locale', ['locale' => 'en'])->assertOk();
        $this->assertNull($demo->fresh()->locale);
    }

    public function test_les_messages_de_l_api_suivent_la_langue_demandee(): void
    {
        $identifiants = ['email' => 'absent@enset.test', 'password' => 'incorrect1'];

        $this->postJson('/api/login', $identifiants)->assertJsonPath('errors.email.0', 'Adresse e-mail ou mot de passe incorrect.');
        $this->withHeader('X-Locale', 'en')->postJson('/api/login', $identifiants)->assertJsonPath('errors.email.0', 'Incorrect e-mail address or password.');
        $this->withHeader('X-Locale', 'ar')->postJson('/api/login', ['email' => ''])->assertJsonPath('errors.email.0', 'الحقل «البريد الإلكتروني» إلزامي.');
    }

    public function test_chaque_destinataire_recoit_la_notification_dans_sa_langue(): void
    {
        Notification::fake();
        $expediteur = User::factory()->create(['role' => User::ROLE_ADMINISTRATION]);
        $francais = User::factory()->create();
        $anglais = User::factory()->create();
        $anglais->forceFill(['locale' => 'en'])->save();
        app()->setLocale('ar');

        app(CommunicationService::class)->notifyUsers(
            sender: $expediteur,
            recipients: collect([$francais, $anglais]),
            audienceType: 'activite',
            audienceTarget: '1',
            audienceLabel: fn () => __('Organisateurs et inscrits'),
            category: 'officiel',
            subject: fn () => __('Activité validée — :nom', ['nom' => 'Git']),
            body: 'Git',
        );

        $sujet = fn (User $user) => $user->receivedMessages()->with('message')->first()->message->subject;
        $this->assertSame('Activité validée — Git', $sujet($francais));
        $this->assertSame('Activity approved — Git', $sujet($anglais));
        $this->assertSame('ar', app()->getLocale());
        $this->assertSame('en', $anglais->preferredLocale());
        $this->assertStringContainsString('مرحبًا', (new AccountAlert('Aya', 'x', 'y'))->toMail($francais)->greeting);
    }

    public function test_les_trois_langues_ont_les_memes_cles(): void
    {
        $cles = fn (string $langue, string $fichier) => array_keys(Arr::dot(require lang_path("{$langue}/{$fichier}.php")));
        foreach (['auth', 'passwords', 'validation'] as $fichier) {
            $this->assertEqualsCanonicalizing($cles('fr', $fichier), $cles('en', $fichier), $fichier);
            $this->assertEqualsCanonicalizing($cles('fr', $fichier), $cles('ar', $fichier), $fichier);
        }

        $json = fn (string $chemin) => array_keys(json_decode(file_get_contents($chemin), true));
        $this->assertEqualsCanonicalizing($json(base_path('frontend/src/locales/en.json')), $json(base_path('frontend/src/locales/ar.json')));
        $this->assertSame([], array_diff($json(lang_path('en.json')), $json(lang_path('ar.json'))));
    }
}
