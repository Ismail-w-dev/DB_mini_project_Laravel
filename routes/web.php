<?php

use Illuminate\Support\Facades\Route;

/*
 * The React app (frontend/) is built into public/spa. Its files (/spa/assets/...) are served directly by
 * the web server; every other page URL (/, /connexion, /tableau-de-bord...) returns its index.html and
 * React Router shows the right page. /api, /sanctum and the /up health check are left to Laravel.
 */
Route::get('/{path?}', function () {
    $index = public_path('spa/index.html');

    abort_unless(is_file($index), 404, 'Frontend not built: run "npm run build" in frontend/.');

    return response()->file($index, [
        // A new deploy changes the asset file names, so the page itself must never be cached.
        'Cache-Control' => 'no-cache, no-store, must-revalidate',
    ]);
})->where('path', '^(?!api/|api$|sanctum/|up$).*$');
