<?php

namespace App\Http\Middleware;

use App\Support\AdminRoles;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces sub-role administrative capabilities (AdminRoles) on scoped endpoints.
 * With several permissions, any one of them is enough.
 */
class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();
        abort_unless(
            $user !== null && array_intersect($permissions, AdminRoles::permissions($user)) !== [],
            403,
            __('Votre rôle administratif ne dispose pas de cette autorisation.'),
        );

        return $next($request);
    }
}
