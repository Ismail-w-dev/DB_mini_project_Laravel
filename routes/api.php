<?php

use App\Http\Controllers\ActiviteController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
<<<<<<< HEAD
=======
use App\Http\Controllers\Clubs\ClubController;
use App\Http\Controllers\Clubs\ClubMandateController;
use App\Http\Controllers\Clubs\ClubMemberController;
>>>>>>> 4d04360 (club workflow)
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

    Route::middleware('verified')->prefix('activites')->group(function () {
        Route::get('/', [ActiviteController::class, 'index'])->middleware('throttle:120,1,activites-read');
        Route::middleware('throttle:30,1,activites-write')->group(function () {
            Route::post('/', [ActiviteController::class, 'store']);
            Route::put('/{id}', [ActiviteController::class, 'update'])->whereNumber('id');
            Route::post('/{id}/decision', [ActiviteController::class, 'decider'])->whereNumber('id');
        });
    });

<<<<<<< HEAD
=======
    // Clubs: no club account. Sponsors, members and staff act from their own (see ClubAccess).
    Route::middleware('verified')->prefix('clubs')->whereNumber(['club', 'bureau'])->group(function () {
        Route::middleware('throttle:240,1,clubs-read')->group(function () {
            Route::get('/', [ClubController::class, 'index']);
            Route::get('/{club}', [ClubController::class, 'show']);
            Route::get('/{club}/candidats', [ClubMemberController::class, 'candidates']);
        });

        Route::middleware('throttle:60,1,clubs-write')->group(function () {
            Route::post('/', [ClubController::class, 'store']);
            Route::put('/{club}', [ClubController::class, 'update']);
            Route::put('/{club}/parrain', [ClubController::class, 'assignSponsor']);
            Route::delete('/{club}', [ClubController::class, 'destroy']);

            Route::post('/{club}/membres', [ClubMemberController::class, 'store']);
            Route::delete('/{club}/membres/{member}', [ClubMemberController::class, 'destroy']);

            Route::post('/{club}/mandats', [ClubMandateController::class, 'store']);
            Route::post('/{club}/mandats/{bureau}/cloture', [ClubMandateController::class, 'close']);
            Route::put('/{club}/mandats/{bureau}/membres', [ClubMandateController::class, 'setMember']);
            Route::delete('/{club}/mandats/{bureau}/membres/{member}', [ClubMandateController::class, 'removeMember']);
        });
    });

>>>>>>> 4d04360 (club workflow)
    Route::get('/dashboard', DashboardController::class)->middleware('verified');

    Route::middleware('verified')->prefix('messages')->group(function () {
        Route::get('/', [MessageController::class, 'index']);
        Route::post('/read-all', [MessageController::class, 'markAllRead']);
        Route::post('/{id}/read', [MessageController::class, 'markRead'])->whereNumber('id');
    });

    // A throttle without a name keys its counter on the user id alone, so it is shared by every
    // unnamed throttle in the app: each group gets its own name.
    Route::middleware(['verified', 'throttle:20,1,account'])->prefix('account')->group(function () {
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
    // Reads and writes are counted apart: the page reloads several lists after each action.
    Route::middleware(['verified', 'admin'])->prefix('admin')->group(function () {
        Route::middleware('throttle:240,1,admin-read')->group(function () {
            Route::get('/overview', [AdminController::class, 'overview']);
            Route::get('/users', [AdminController::class, 'users']);
            Route::get('/users/directory', [AdminController::class, 'userDirectory']);
            Route::get('/clubs', [AdminController::class, 'clubs']);
            Route::get('/messages', [AdminController::class, 'messages']);
            Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
        });

        Route::middleware('throttle:60,1,admin-write')->group(function () {
            Route::post('/users/{id}/sanctions', [AdminController::class, 'sanctionUser']);
            Route::post('/users/{id}/verify-email', [AdminController::class, 'verifyUserEmail']);
            Route::post('/users/{id}/force-password-reset', [AdminController::class, 'forceUserPasswordReset']);
            Route::delete('/user-sanctions/{sanction}', [AdminController::class, 'revokeUserSanction']);

            Route::post('/clubs/{clubId}/sanctions', [AdminController::class, 'sanctionClub'])->whereNumber('clubId');
            Route::delete('/club-sanctions/{sanction}', [AdminController::class, 'revokeClubSanction']);

            Route::post('/messages', [AdminController::class, 'sendMessage'])->middleware('throttle:15,1,admin-message');

            Route::post('/announcement', [AdminController::class, 'publishAnnouncement']);
            Route::delete('/announcement', [AdminController::class, 'clearAnnouncement']);
        });
    });
});
