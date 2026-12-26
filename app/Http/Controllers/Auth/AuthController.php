<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    /**
     * Create a student account. Staff accounts cannot be created through public sign-up.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $this->ensureSession($request);

        $names = $request->derivedNames();
        $roster = $request->rosterEntry();

        $user = DB::transaction(function () use ($request, $names, $roster) {
            $user = new User([
                'prenom' => $names['prenom'],
                'nom' => $names['nom'],
                ...$request->safe(['email', 'tel', 'password']),
            ]);
            $user->role = User::ROLE_ETUDIANT;
            $user->save();
            $etudiant = $user->etudiant()->create([
                'apogee' => $roster->apogee,
                'niveau' => $roster->niveau,
            ]);
            $user->setRelation('etudiant', $etudiant);

            return $user;
        });

        // Sends the confirmation email after the response, so a mail problem cannot block sign-up.
        defer(fn () => event(new Registered($user)));

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user))->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): UserResource
    {
        $this->ensureSession($request);

        $request->authenticate();
        $request->session()->regenerate();

        return new UserResource(Auth::guard('web')->user());
    }

    public function user(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /**
     * Sanctum only starts a session for the domains listed in config/sanctum.php.
     */
    private function ensureSession(Request $request): void
    {
        abort_unless($request->hasSession(), 400, 'Origin not listed in SANCTUM_STATEFUL_DOMAINS.');
    }
}
