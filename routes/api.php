<?php

use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:20,1');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password-email');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1');

Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed:relative', 'throttle:20,1'])
    ->name('verification.verify');

// Add the 'verified' middleware to future routes (clubs, reservations...) that need a confirmed address.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', DashboardController::class)->middleware('verified');

    Route::middleware(['verified', 'throttle:20,1'])->prefix('account')->group(function () {
        Route::put('/profile', [AccountController::class, 'updateProfile']);
        Route::post('/password-reset-link', [AccountController::class, 'requestPasswordResetLink'])->middleware('throttle:account-email');
        Route::post('/email', [AccountController::class, 'requestEmailChange'])->middleware('throttle:account-email');
        Route::delete('/email', [AccountController::class, 'cancelEmailChange']);
        Route::post('/email/confirm/{token}', [AccountController::class, 'confirmEmailChange']);
    });

    // Only for accounts whose address is not confirmed yet.
    Route::middleware('throttle:account-email')->group(function () {
        Route::post('/email/resend', [EmailVerificationController::class, 'resend']);
        Route::put('/email', [EmailVerificationController::class, 'updateEmail']);
    });
});
