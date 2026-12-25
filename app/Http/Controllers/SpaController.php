<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SpaController extends Controller
{
    /**
     * Serves the built React SPA entrypoint for all non-API page URLs.
     * Kept as an invokable controller (instead of a route Closure) so `php artisan route:cache` works in production.
     */
    public function __invoke(): BinaryFileResponse
    {
        $index = public_path('spa/index.html');

        abort_unless(is_file($index), 404, 'Frontend not built: run "npm run build" in frontend/.');

        return response()->file($index, [
            // A new deploy changes the asset file names, so the page itself must never be cached.
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}
