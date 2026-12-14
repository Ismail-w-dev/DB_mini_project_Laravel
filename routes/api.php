<?php

use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MessageController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:20,1');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:password-email');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:6,1');

Route::post('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed:relative', 'throttle:20,1'])
    ->name('verification.verify');

// Add the 'verified' middleware to future routes (clubs, reservations...) that need a confirmed address.
Route::middleware(['auth:sanctum', 'not-suspended'])->group(function () {
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/announcement', [MessageController::class, 'announcement']);

    Route::get('/dashboard', DashboardController::class)->middleware('verified');

    Route::middleware('verified')->prefix('messages')->group(function () {
        Route::get('/', [MessageController::class, 'index']);
        Route::post('/read-all', [MessageController::class, 'markAllRead']);
        Route::post('/{id}/read', [MessageController::class, 'markRead'])->whereNumber('id');
    });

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

    // Institutional Administration Control Center.
    Route::middleware(['verified', 'admin', 'throttle:60,1'])->prefix('admin')->group(function () {
        Route::get('/overview', [AdminController::class, 'overview']);
        Route::get('/users', [AdminController::class, 'users']);
        Route::post('/users/{id}/sanctions', [AdminController::class, 'sanctionUser']);
        Route::post('/users/{id}/verify-email', [AdminController::class, 'verifyUserEmail']);
        Route::post('/users/{id}/force-password-reset', [AdminController::class, 'forceUserPasswordReset']);
        Route::delete('/user-sanctions/{sanction}', [AdminController::class, 'revokeUserSanction']);

        Route::get('/clubs', [AdminController::class, 'clubs']);
        Route::post('/clubs/{clubId}/sanctions', [AdminController::class, 'sanctionClub'])->whereNumber('clubId');
        Route::delete('/club-sanctions/{sanction}', [AdminController::class, 'revokeClubSanction']);

        Route::get('/messages', [AdminController::class, 'messages']);
        Route::post('/messages', [AdminController::class, 'sendMessage'])->middleware('throttle:15,1');

        Route::post('/announcement', [AdminController::class, 'publishAnnouncement']);
        Route::delete('/announcement', [AdminController::class, 'clearAnnouncement']);

        Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
    });
});
