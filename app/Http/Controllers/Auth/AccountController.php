<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangeEmailRequest;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\AccountAlert;
use App\Notifications\ConfirmNewEmail;
use App\Support\EmailChange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes a user makes to their own account. The current password is checked by AccountRequest.
 */
class AccountController extends Controller
{
    public function updateProfile(UpdateProfileRequest $request): UserResource
    {
        $request->user()->update($request->safe(['prenom', 'nom', 'tel']));

        return new UserResource($request->user());
    }

    /**
     * Send a link to the new address. The current one stays in use until the link is confirmed.
     */
    public function requestEmailChange(ChangeEmailRequest $request): JsonResponse
    {
        $user = $request->user();
        $email = $request->validated('email');

        $token = EmailChange::start($user, $email);
        Notification::route('mail', $email)->notify(new ConfirmNewEmail($user->prenom, $token));

        $this->alert($user->email, $user, 'Demande de changement d’adresse e-mail',
            "Une demande a été faite pour remplacer l’adresse de votre compte par {$email}.");

        return response()->json(['message' => __('auth.email_change_sent', [
            'email' => $email,
            'minutes' => EmailChange::MINUTES,
        ])]);
    }

    /**
     * Apply the change. The user must be logged in, so a link sent to a mistyped address is useless to its owner.
     */
    public function confirmEmailChange(Request $request, string $token): UserResource
    {
        $user = $request->user();
        $email = EmailChange::find($user, $token);

        abort_if($email === null, 403);

        if (User::where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => __('validation.custom.email.unique')]);
        }

        $oldEmail = $user->email;
        Password::deleteToken($user);
        $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        EmailChange::forget($user);

        $this->alert($oldEmail, $user, 'Votre adresse e-mail a été modifiée',
            "L’adresse de votre compte est maintenant {$email}. Cette adresse-ci ne permet plus de se connecter.");

        return new UserResource($user);
    }

    /**
     * Change the password. Every other device is logged out: Sanctum compares the password hash kept in each session.
     */
    public function updatePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->password = $request->validated('password');
        $user->setRememberToken(Str::random(60));
        $user->save();

        // Links requested before the change must not work any more.
        Password::deleteToken($user);
        EmailChange::forget($user);
        $request->session()->regenerate();

        $this->alert($user->email, $user, 'Votre mot de passe a été modifié',
            'Le mot de passe de votre compte vient d’être modifié. Vos autres appareils ont été déconnectés.');

        return response()->json(['message' => __('auth.password_changed')]);
    }

    /**
     * Sent after the response, so a mail problem cannot make a completed change look failed.
     */
    private function alert(string $email, User $user, string $subject, string $message): void
    {
        $alert = new AccountAlert($user->prenom, $subject, $message);

        defer(fn () => Notification::route('mail', $email)->notify($alert));
    }
}
