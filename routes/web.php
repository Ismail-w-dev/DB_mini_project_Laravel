<?php

use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

/*
 * The React app (frontend/) is built into public/spa. Its files (/spa/assets/...) are served directly by
 * the web server; every other page URL (/, /connexion, /tableau-de-bord...) returns its index.html and
 * React Router shows the right page. /api, /sanctum and the /up health check are left to Laravel.
 */
Route::get('/{path?}', SpaController::class)->where('path', '^(?!api/|api$|sanctum/|up$).*$');
