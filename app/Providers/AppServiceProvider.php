<?php

namespace App\Providers;

use App\Models\User;
use App\Support\AccountRules;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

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
        $this->configureLostConnectionDetection();
        $this->limitEmails();
        $this->limitUploads();

        VerifyEmail::toMailUsing(function (User $user) {
            $minutes = config('auth.verification.expire');

            // The link opens the React page, which sends the same signature back to the API.
            $path = URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ], absolute: false);

            return (new MailMessage)
                ->subject(__('Confirmez votre adresse e-mail'))
                ->greeting(__('Bonjour :prenom,', ['prenom' => $user->prenom]))
                ->line(__('Confirmez votre adresse e-mail pour activer votre compte étudiant.'))
                ->action(__('Confirmer mon adresse'), config('app.frontend_url').Str::replaceStart('/api/email/verify', '/verifier-email', $path))
                ->line(__('Ce lien expire dans :minutes minutes.', ['minutes' => $minutes]))
                ->line(__('Si vous n’avez pas créé de compte, ignorez cet e-mail.'))
                ->salutation(config('app.name'));
        });

        ResetPassword::toMailUsing(function (User $user, string $token) {
            $url = config('app.frontend_url').'/reinitialiser-mot-de-passe?'.http_build_query([
                'token' => $token,
                'email' => $user->email,
            ]);

            return (new MailMessage)
                ->subject(__('Réinitialisation de votre mot de passe'))
                ->greeting(__('Bonjour :prenom,', ['prenom' => $user->prenom]))
                ->line(__('Vous avez demandé à réinitialiser le mot de passe de votre compte ENSET Mohammedia.'))
                ->action(__('Choisir un nouveau mot de passe'), $url)
                ->line(__('Ce lien expire dans :minutes minutes.', ['minutes' => config('auth.passwords.users.expire')]))
                ->line(__('Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.'))
                ->salutation(config('app.name'));
        });
    }

    /**
     * Treat transient PostgreSQL / Supavisor pooler errors as lost connections so Laravel
     * automatically reconnects and retries instead of failing with HTTP 500.
     */
    private function configureLostConnectionDetection(): void
    {
        LostConnectionDetector::detectUsing(static function (Throwable $e): bool {
            $message = $e->getMessage();

            return Str::contains($message, [
                'SQLSTATE[08006]',
                'SQLSTATE[08001]',
                'SQLSTATE[57P01]',
                'SQLSTATE[57P03]',
                'DbHandler exited',
                'MaxClientsInSessionMode',
                'MaxClientConnectionsReached',
                'timeout expired',
                'terminating connection due to administrator command',
                'the database system is starting up',
                'SSL SYSCALL error',
            ]);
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

        RateLimiter::for('activation-email', function (Request $request) {
            $email = AccountRules::normalizeEmail($request->input('email'));

            return [
                Limit::perMinute(2)->by('minute|'.$email),
                Limit::perHour(8)->by('hour|'.$email),
                Limit::perDay(20)->by('day|'.$email),
                Limit::perHour(300)->by('ip|'.$request->ip()),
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

    /**
     * Protect database storage and serverless body limits on PDF and activity report file uploads.
     */
    private function limitUploads(): void
    {
        RateLimiter::for('compte-rendu-upload', function (Request $request) {
            $id = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                Limit::perMinute(2)->by('minute|'.$id),
                Limit::perHour(10)->by('hour|'.$id),
            ];
        });

        RateLimiter::for('pdf-upload', function (Request $request) {
            if (! $this->requestContainsPdf($request)) {
                return Limit::none();
            }

            $id = (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
            $tooMany = static fn (Request $req, array $headers) => response()->json([
                'message' => __('Trop d’envois de fichiers PDF. Veuillez patienter avant de réessayer.'),
            ], 429, $headers);

            return [
                Limit::perMinute(3)->by('pdf-min|'.$id)->response($tooMany),
                Limit::perHour(15)->by('pdf-hour|'.$id)->response($tooMany),
                Limit::perDay(40)->by('pdf-day|'.$id)->response($tooMany),
            ];
        });
    }

    private function requestContainsPdf(Request $request): bool
    {
        foreach ($request->allFiles() as $entry) {
            $files = is_array($entry) ? $entry : [$entry];
            foreach ($files as $file) {
                if (! $file instanceof UploadedFile) {
                    continue;
                }
                if (
                    strtolower($file->getClientOriginalExtension()) === 'pdf'
                    || strtolower((string) $file->getClientMimeType()) === 'application/pdf'
                ) {
                    return true;
                }
            }
        }

        return false;
    }
}
