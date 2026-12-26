<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Notifications\AccountAlert;
use App\Support\EmailChange;
use App\Support\StudentIdentity;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Email a reset link. The answer is the same whether or not the account exists.
     */
    public function sendLink(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'string', 'email']]);

        // Sent after the response, so neither its duration nor a mail error reveals that the account exists.
        $email = Str::lower($request->input('email'));
        if (! User::isDemoEmail($email)) {
            defer(fn () => Password::sendResetLink(['email' => $email]));
        }

        return response()->json(['message' => __('passwords.sent', ['minutes' => config('auth.passwords.users.expire')])]);
    }

    public function reset(Request $request): JsonResponse
    {
        $rawEmail = is_string($request->input('email')) ? $request->input('email') : '';
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => RegisterRequest::passwordRules(StudentIdentity::emailTokens($rawEmail)),
        ]);

        $email = Str::lower($data['email']);

        if (User::isDemoEmail($email)) {
            throw ValidationException::withMessages(['token' => __('auth.demo_account')]);
        }

        $status = Password::reset(
            ['email' => $email, 'token' => $data['token'], 'password' => $data['password']],
            function (User $user, string $password) {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->save();

                EmailChange::forget($user);
                event(new PasswordReset($user));

                $alert = new AccountAlert($user->prenom, __('Votre mot de passe a été modifié'),
                    __('Le mot de passe de votre compte vient d’être réinitialisé depuis un lien reçu par e-mail.'));
                defer(fn () => $user->notify($alert));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for every failure, so this cannot reveal which accounts exist.
            throw ValidationException::withMessages(['token' => __('passwords.token')]);
        }

        return response()->json(['message' => __('passwords.reset')]);
    }
}
