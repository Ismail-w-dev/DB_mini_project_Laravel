<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks suspended accounts from accessing any authenticated API endpoint and revokes their active session.
 */
class EnsureNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $request->is('api/logout')) {
            $suspension = $user->activeSuspension();

            if ($suspension !== null) {
                $request->attributes->get('standby')
                    ? Auth::guard('web')->logoutCurrentDevice()
                    : Auth::guard('web')->logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return response()->json([
                    'code' => 'account_suspended',
                    'message' => $suspension->expires_at
                        ? __('auth.account_suspended_temp', [
                            'until' => $suspension->expires_at->format(__('d/m/Y à H:i')),
                            'reason' => $suspension->reason,
                        ])
                        : __('auth.account_suspended_perm', ['reason' => $suspension->reason]),
                    'reason' => $suspension->reason,
                    'expires_at' => $suspension->expires_at?->toIso8601String(),
                    'permanent' => $suspension->expires_at === null,
                ], 403);
            }
        }

        return $next($request);
    }
}
