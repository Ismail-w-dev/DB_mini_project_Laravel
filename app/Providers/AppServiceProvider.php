<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->limitEmails();

        VerifyEmail::toMailUsing(function (User $user) {
            $minutes = config('auth.verification.expire');

            // The link opens the React page, which sends the same signature back to the API.
            $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ], absolute: false);

            return (new MailMessage)
                ->subject('Confirmez votre adresse e-mail')
                ->greeting("Bonjour {$user->prenom},")
                ->line('Confirmez votre adresse e-mail pour activer votre compte étudiant.')
                ->action('Confirmer mon adresse', config('app.frontend_url').Str::replaceStart('/api/email/verify', '/verifier-email', $path))
                ->line("Ce lien expire dans {$minutes} minutes.")
                ->line('Si vous n’avez pas créé de compte, ignorez cet e-mail.')
                ->salutation(config('app.name'));
        });

        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
                'token' => $token,
                'email' => $user->email,
            ]);

            return (new MailMessage)
                ->subject('Réinitialisation de votre mot de passe')
                ->greeting("Bonjour {$user->prenom},")
                ->line('Vous avez demandé à réinitialiser le mot de passe de votre compte ENSET Mohammedia.')
                ->action('Choisir un nouveau mot de passe', $url)
                ->line('Ce lien expire dans '.config('auth.passwords.users.expire').' minutes.')
                ->line('Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.')
                ->salutation(config('app.name'));
        });
    }

    /**
     * Stop the site from being used to flood a mailbox.
     */
    private function limitEmails(): void
    {
        // Counted whether or not the account exists, so the limit cannot reveal it.
        RateLimiter::for('password-email', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(1)->by('minute|'.$email),
                Limit::perHour(3)->by('hour|'.$email),
                Limit::perDay(6)->by('day|'.$email),
                // Higher, because students on the campus network share an address.
                Limit::perHour(30)->by('ip|'.$request->ip()),
            ];
        });

        // Confirmation emails of a logged-in user. Only requests that sent an email count.
        RateLimiter::for('account-email', function (Request $request) {
            $sent = fn (Response $response) => $response->isSuccessful();
            $id = $request->user()->getAuthIdentifier();

            return [
                Limit::perMinute(2)->by('minute|'.$id)->after($sent),
                Limit::perHour(6)->by('hour|'.$id)->after($sent),
            ];
        });
    }
}
