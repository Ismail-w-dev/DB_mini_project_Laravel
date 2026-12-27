<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\StudentRoster;
use App\Models\User;
use App\Support\StudentIdentity;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        abort_unless($user && hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json(['message' => __('auth.verified')]);
    }

    public function resend(Request $request): JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return response()->json(['message' => __('auth.verification_sent')]);
    }

    /**
     * Correct a mistyped address. Only possible while the address is not confirmed.
     */
    public function updateEmail(Request $request): UserResource
    {
        $user = $request->user();

        abort_if($user->hasVerifiedEmail(), 403);

        $isStudent = $user->role === User::ROLE_ETUDIANT;
        $request->merge(['email' => Str::lower((string) $request->string('email')->trim())]);
        $request->validate(['email' => RegisterRequest::emailRules($user, requireRoster: $isStudent)]);

        $email = (string) $request->input('email');
        $updates = ['email' => $email];

        if ($isStudent) {
            $names = StudentIdentity::deriveNamesFromEmail($email);
            if ($names !== null) {
                $updates['prenom'] = $names['prenom'];
                $updates['nom'] = $names['nom'];
            }
        }

        DB::transaction(function () use ($user, $updates, $isStudent, $email) {
            $user->update($updates);

            if ($isStudent) {
                $roster = StudentRoster::findByEmail($email);
                if ($roster !== null) {
                    $user->etudiant()->updateOrCreate(
                        ['id_utilisateur' => $user->id_utilisateur],
                        ['apogee' => $roster->apogee, 'niveau' => $roster->niveau],
                    );
                    $user->unsetRelation('etudiant');
                }
            }
        });

        $user->sendEmailVerificationNotification();

        return new UserResource($user);
    }
}
