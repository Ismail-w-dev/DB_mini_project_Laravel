<?php

namespace App\Http\Controllers\Auth;

use App\Enums\SanctionCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangeEmailRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\AccountAlert;
use App\Notifications\ConfirmNewEmail;
use App\Support\DbSchema;
use App\Support\EmailChange;
use App\Support\EmailMask;
use App\Support\NameChangeCooldown;
use App\Support\StudentIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Changes a user makes to their own account. Profile and email changes require the current password;
 * password updates must go through a 15-minute emailed reset link.
 */
class AccountController extends Controller
{
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();

        if ($user->hasRestriction(SanctionCapability::EditProfile)) {
            throw ValidationException::withMessages([
                'prenom' => __('auth.capability_restricted', ['capability' => SanctionCapability::EditProfile->label()]),
            ])->status(403);
        }

        $data = $request->safe(['prenom', 'nom', 'tel']);
        $data['prenom'] = StudentIdentity::formatName((string) $data['prenom']);
        $data['nom'] = StudentIdentity::formatName((string) $data['nom']);
        $nameChanged = $data['prenom'] !== StudentIdentity::formatName($user->prenom)
            || $data['nom'] !== StudentIdentity::formatName($user->nom);
        if (! $nameChanged) {
            unset($data['prenom'], $data['nom']);
        }

        if ($nameChanged && $user->role === User::ROLE_ETUDIANT) {
            throw ValidationException::withMessages([
                'prenom' => __('Votre nom est géré par l’administration. Contactez-la pour le corriger.'),
            ]);
        }

        if ($nameChanged && ($nextAllowed = NameChangeCooldown::nextAllowedAt($user)) !== null) {
            $hours = max(1, (int) ceil(now()->diffInSeconds($nextAllowed) / 3600));

            throw ValidationException::withMessages([
                'prenom' => __('auth.name_change_cooldown', ['hours' => $hours]),
            ]);
        }

        $user->update($data);

        if ($nameChanged) {
            NameChangeCooldown::record($user);
        }

        return new UserResource($user);
    }

    public function updateLocale(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate(['locale' => ['required', Rule::in(User::LOCALES)]]);

        if (! $user->isDemo() && DbSchema::hasColumn('users', 'locale')) {
            $user->forceFill(['locale' => $data['locale']])->save();
        }
        app()->setLocale($data['locale']);

        return new UserResource($user);
    }

    /**
     * Send a link to the new address. Only student accounts may self-change their email.
     */
    public function requestEmailChange(ChangeEmailRequest $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasRestriction(SanctionCapability::EditProfile)) {
            throw ValidationException::withMessages([
                'email' => __('auth.capability_restricted', ['capability' => SanctionCapability::EditProfile->label()]),
            ])->status(403);
        }

        $email = $request->validated('email');

        $token = EmailChange::start($user, $email);
        Notification::route('mail', $email)->notify((new ConfirmNewEmail($user->prenom, $token))->locale(app()->getLocale()));

        $this->alert($user->email, $user, __('Demande de changement d’adresse e-mail'),
            __('Une demande a été faite pour remplacer l’adresse de votre compte par :email.', ['email' => $email]));

        return response()->json([
            'message' => __('auth.email_change_sent', [
                'email' => EmailMask::format($email),
                'minutes' => EmailChange::MINUTES,
            ]),
            'data' => (new UserResource($user))->resolve($request),
        ]);
    }

    /**
     * Cancel an in-progress email change request before it is confirmed.
     */
    public function cancelEmailChange(Request $request): UserResource
    {
        $user = $request->user();
        EmailChange::forget($user);

        return new UserResource($user);
    }

    /**
     * Apply the change. The user must be logged in, so a link sent to a mistyped address is useless to its owner.
     */
    public function confirmEmailChange(Request $request, string $token): UserResource
    {
        $user = $request->user();

        abort_if($user->isInstitutional(), 403, __('auth.institutional_email_locked'));

        $email = EmailChange::find($user, $token);

        abort_if($email === null, 403);

        if (User::withoutGlobalScope(User::ACTIVE_SCOPE)->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('validation.custom.email.unique')]);
        }

        $oldEmail = $user->email;
        Password::deleteToken($user);
        $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        EmailChange::forget($user);

        $this->alert($oldEmail, $user, __('Votre adresse e-mail a été modifiée'),
            __('L’adresse de votre compte est maintenant :email. Cette adresse-ci ne permet plus de se connecter.', ['email' => $email]));

        return new UserResource($user);
    }

    /**
     * Users cannot change their password directly in account settings: they must confirm their email
     * address to receive a 15-minute reset link that opens the password reset modal.
     */
    public function requestPasswordResetLink(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        if ($user->isDemo()) {
            throw ValidationException::withMessages(['email' => __('auth.demo_account')]);
        }

        $submitted = Str::lower(trim($data['email']));
        if ($submitted !== Str::lower($user->email)) {
            throw ValidationException::withMessages(['email' => __('auth.email_mismatch')]);
        }

        defer(fn () => Password::sendResetLink(['email' => $user->email]));

        return response()->json([
            'message' => __('auth.password_reset_link_sent', [
                'minutes' => config('auth.passwords.users.expire'),
            ]),
        ]);
    }

    /**
     * Sent after the response, so a mail problem cannot make a completed change look failed.
     */
    private function alert(string $email, User $user, string $subject, string $message): void
    {
        $alert = (new AccountAlert($user->prenom, $subject, $message))->locale(app()->getLocale());

        defer(fn () => Notification::route('mail', $email)->notify($alert));
    }
}
