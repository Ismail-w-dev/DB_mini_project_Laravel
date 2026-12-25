<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->header('X-Locale') ?? $request->user()?->locale;

        if (in_array($locale, User::LOCALES, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
