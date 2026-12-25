<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts administrative control center endpoints strictly to the "administration" role.
 */
class EnsureAdministration
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()?->isAdministration(),
            403,
            __('Accès réservé à l’administration de l’ENSET.'),
        );

        return $next($request);
    }
}
