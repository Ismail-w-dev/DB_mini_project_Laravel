<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/db-check', function () {
    try {
        \Illuminate\Support\Facades\DB::select('select 1');
        return response('db ok', 200);
    } catch (\Throwable $e) {
        report($e);
        return response('db error', 500);
    }
});
