<?php

namespace App\Http\Middleware;

use App\Support\AdminRoles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces sub-role administrative capabilities (AdminRoles) on scoped endpoints.
 */
class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless(
            $user !== null && AdminRoles::can($user, $permission),
            403,
            __('Votre rôle administratif ne dispose pas de cette autorisation.'),
        );

        return $next($request);
    }
}
