<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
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
        $request->attributes->get('standby')
            ? Auth::guard('web')->logoutCurrentDevice()
            : Auth::guard('web')->logout();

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
