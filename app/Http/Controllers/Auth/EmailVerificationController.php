<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Accounts\ActivationService;
use App\Support\AccountRules;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EmailVerificationController extends Controller
{
    /**
     * Confirm an address from the emailed link. No login is needed, so the link also works on another device.
     */
    public function verify(string $id, string $hash): JsonResponse
    {
        $user = Str::isUuid($id) ? User::find($id) : null;

        // The hash changes with the address, so links sent to a previous address stop working.
        abort_unless($user && $user->role !== User::ROLE_ETUDIANT && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json(['message' => __('auth.verified')]);
    }

    public function resend(Request $request, ActivationService $activation): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            if ($user->role !== User::ROLE_ETUDIANT) {
                $user->sendEmailVerificationNotification();
            } elseif (! $activation->sendLink($user->email, app()->getLocale())) {
                abort(403, __('Ce compte ne peut pas être activé. Contactez l’administration.'));
            }
        }

        return response()->json(['message' => __('auth.verification_sent')]);
    }

    /**
     * Correct a mistyped address. Only possible while the address is not confirmed.
     */
    public function updateEmail(Request $request): UserResource
    {
        $user = $request->user();

        abort_if($user->hasVerifiedEmail() || $user->role === User::ROLE_ETUDIANT, 403);

        $request->merge(['email' => Str::lower((string) $request->string('email')->trim())]);
        $user->update($request->validate(['email' => AccountRules::email($user)]));

        $user->sendEmailVerificationNotification();

        return new UserResource($user);
    }
}
