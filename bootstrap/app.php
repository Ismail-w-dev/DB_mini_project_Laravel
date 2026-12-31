<?php

use App\Http\Middleware\EnsureAdministration;
use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureStorageRoom;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\UseDatabaseStandby;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([SecurityHeaders::class, UseDatabaseStandby::class]);
        $middleware->statefulApi();
        $middleware->api(append: SetLocale::class);
        $middleware->alias([
            'admin' => EnsureAdministration::class,
            'admin-can' => EnsureAdminPermission::class,
            'not-suspended' => EnsureNotSuspended::class,
            'espace-base' => EnsureStorageRoom::class,
        ]);

        // Which proxies to trust is set in config/trustedproxy.php.
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->redirectGuestsTo(fn () => config('app.frontend_url').'/connexion');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
