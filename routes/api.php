<?php

use App\Http\Controllers\ActiviteController;
use App\Http\Controllers\Activites\ActiviteCycleController;
use App\Http\Controllers\Activites\CalendrierController;
use App\Http\Controllers\Activites\CompteRenduController;
use App\Http\Controllers\Activites\ParticipationController;
use App\Http\Controllers\Ade\AdeController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\ArchiveController;
use App\Http\Controllers\Admin\StudentRosterController;
use App\Http\Controllers\Auth\AccountController;
use App\Http\Controllers\Auth\ActivationController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Clubs\ClubAnnouncementController;
use App\Http\Controllers\Clubs\ClubBureauRequestController;
use App\Http\Controllers\Clubs\ClubController;
use App\Http\Controllers\Clubs\ClubCreationRequestController;
use App\Http\Controllers\Clubs\ClubMandateController;
use App\Http\Controllers\Clubs\ClubMemberController;
use App\Http\Controllers\Clubs\ClubRenewalController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

Route::post('/activation', [ActivationController::class, 'sendLink'])->middleware('throttle:activation-email');
Route::middleware(['signed:relative', 'throttle:20,1'])->whereNumber('entry')->group(function () {
    Route::get('/activation/{entry}/{hash}', [ActivationController::class, 'show'])->name('activation.show');
    Route::post('/activation/{entry}/{hash}', [ActivationController::class, 'store']);
});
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
        Route::get('/{id}/participants', [ParticipationController::class, 'index'])->whereNumber('id')->middleware('throttle:120,1,activites-read');
        Route::get('/{id}/demande', [ActiviteController::class, 'demande'])->whereNumber('id')->middleware('throttle:60,1,activites-read');
        Route::get('/{id}/compte-rendu', [CompteRenduController::class, 'show'])->whereNumber('id')->middleware('throttle:120,1,activites-read');
        Route::get('/{id}/compte-rendu/fichiers/{kind}', [CompteRenduController::class, 'download'])
            ->whereNumber('id')
            ->whereIn('kind', ['pdf', 'excel'])
            ->middleware('throttle:60,1,activites-read');
        Route::post('/{id}/compte-rendu', [CompteRenduController::class, 'store'])
            ->whereNumber('id')
            ->middleware(['throttle:30,1,activites-write', 'throttle:compte-rendu-upload', 'throttle:pdf-upload', 'espace-base:officiel']);
        Route::middleware('throttle:30,1,activites-write')->group(function () {
            Route::post('/', [ActiviteController::class, 'store'])->middleware(['throttle:pdf-upload', 'espace-base:officiel']);
            Route::put('/{id}', [ActiviteController::class, 'update'])->whereNumber('id')->middleware(['throttle:pdf-upload', 'espace-base:officiel']);
            Route::post('/{id}/decision', [ActiviteController::class, 'decider'])->whereNumber('id');
            Route::post('/{id}/resoumission', [ActiviteController::class, 'resoumettre'])->whereNumber('id')->middleware(['throttle:pdf-upload', 'espace-base:officiel']);
            Route::post('/{id}/realisation', [ActiviteCycleController::class, 'realiser'])->whereNumber('id');
            Route::post('/{id}/archivage', [ActiviteCycleController::class, 'archiver'])->whereNumber('id');
            Route::post('/{id}/annulation', [ActiviteCycleController::class, 'annuler'])->whereNumber('id');
            Route::post('/{id}/inscription', [ParticipationController::class, 'inscrire'])->whereNumber('id');
            Route::delete('/{id}/inscription', [ParticipationController::class, 'desinscrire'])->whereNumber('id');
            Route::put('/{id}/presences', [ParticipationController::class, 'pointer'])->whereNumber('id');
        });
    });

    Route::middleware(['verified', 'throttle:120,1,calendrier'])->get('/calendrier', CalendrierController::class);

    Route::middleware('verified')->group(function () {
        Route::middleware('throttle:120,1,reservations-read')->group(function () {
            Route::get('/espaces', [ReservationController::class, 'espaces']);
            Route::get('/reservations', [ReservationController::class, 'index']);
        });
        Route::middleware('throttle:30,1,reservations-write')->prefix('reservations')->whereNumber('id')->group(function () {
            Route::post('/', [ReservationController::class, 'store']);
            Route::post('/{id}/decision', [ReservationController::class, 'decider']);
            Route::post('/{id}/annulation', [ReservationController::class, 'annuler']);
        });
    });

    Route::middleware('verified')->whereNumber(['ade', 'club'])->group(function () {
        Route::middleware('throttle:240,1,ade-read')->group(function () {
            Route::get('/trombinoscopes', [AdeController::class, 'trombinoscope']);
            Route::get('/trombinoscopes/clubs/{club}', [AdeController::class, 'membresClub']);
            Route::get('/ade/{ade}/candidats', [AdeController::class, 'candidats']);
        });
        Route::middleware('throttle:60,1,ade-write')->prefix('ade')->group(function () {
            Route::post('/', [AdeController::class, 'store']);
            Route::put('/{ade}', [AdeController::class, 'update']);
            Route::put('/{ade}/membres', [AdeController::class, 'definirMembre']);
            Route::delete('/{ade}/membres/{membre}', [AdeController::class, 'retirerMembre']);
        });
    });

    Route::middleware('verified')->whereNumber(['id', 'club'])->group(function () {
        Route::middleware('throttle:120,1,documents-read')->group(function () {
            Route::get('/documents', [DocumentController::class, 'index']);
            Route::get('/activites/{id}/documents/{type}', [DocumentController::class, 'show']);
            Route::get('/clubs/{club}/rapport', [DocumentController::class, 'rapportClub']);
        });
        Route::middleware('throttle:30,1,documents-write')->group(function () {
            Route::post('/activites/{id}/documents', [DocumentController::class, 'generer']);
            Route::post('/documents/{id}/avis', [DocumentController::class, 'preValider']);
        });
    });

    // Club creation requests: 2nd-year engineering student -> Proposed sponsor (professor) -> Student Life (Pr. Nezha Benmousa / Responsable Vie Estudiantine / Directeur).
    Route::middleware('verified')->prefix('club-requests')->whereNumber('clubRequest')->group(function () {
        Route::middleware('throttle:120,1,club-requests-read')->group(function () {
            Route::get('/candidates', [ClubCreationRequestController::class, 'candidates']);
            Route::get('/mine', [ClubCreationRequestController::class, 'mine']);
            Route::get('/sponsor', [ClubCreationRequestController::class, 'sponsorIndex']);
            Route::get('/review', [ClubCreationRequestController::class, 'adminIndex'])->middleware('admin-can:club_requests');
            Route::get('/{clubRequest}/demande-pdf', [ClubCreationRequestController::class, 'demandePdf']);
            Route::get('/{clubRequest}/approval-pdf', [ClubCreationRequestController::class, 'approvalPdf']);
            Route::get('/{clubRequest}/photos/{membre}', [ClubCreationRequestController::class, 'photo'])->whereUuid('membre');
            Route::get('/{clubRequest}/trombinoscope-pdf', [ClubCreationRequestController::class, 'trombinoscopePdf']);
        });
        Route::middleware('throttle:20,1,club-requests-write')->group(function () {
            Route::post('/', [ClubCreationRequestController::class, 'store'])->middleware(['throttle:pdf-upload', 'espace-base:officiel']);
            Route::post('/{clubRequest}/sponsor-accept', [ClubCreationRequestController::class, 'sponsorAccept']);
            Route::post('/{clubRequest}/sponsor-refuse', [ClubCreationRequestController::class, 'sponsorRefuse']);
            Route::post('/{clubRequest}/approve', [ClubCreationRequestController::class, 'approve'])->middleware('admin-can:club_requests');
            Route::post('/{clubRequest}/refuse', [ClubCreationRequestController::class, 'refuse'])->middleware('admin-can:club_requests');
            Route::post('/{clubRequest}/send-approval', [ClubCreationRequestController::class, 'sendApproval'])->middleware(['admin-can:club_requests', 'throttle:15,1,admin-message']);
        });
    });

    // Clubs: no club account. Sponsors, members and staff act from their own (see ClubAccess).
    Route::middleware('verified')->prefix('clubs')->whereNumber(['club', 'bureau', 'bureauRequest'])->group(function () {
        Route::middleware('throttle:240,1,clubs-read')->group(function () {
            Route::get('/', [ClubController::class, 'index']);
            Route::get('/renouvellement', [ClubRenewalController::class, 'index']);
            Route::get('/{club}', [ClubController::class, 'show']);
            Route::get('/{club}/membres/modele', [ClubMemberController::class, 'template']);
            Route::get('/{club}/candidats', [ClubMemberController::class, 'candidates']);
            Route::get('/{club}/bureau-requests/candidates', [ClubBureauRequestController::class, 'candidates']);
            Route::get('/{club}/bureau-requests/{bureauRequest}/photos/{membre}', [ClubBureauRequestController::class, 'photo'])->whereUuid('membre');
            Route::get('/{club}/bureau-requests/{bureauRequest}/trombinoscope-pdf', [ClubBureauRequestController::class, 'trombinoscopePdf']);
        });

        Route::middleware('throttle:60,1,clubs-write')->group(function () {
            Route::post('/', [ClubController::class, 'store']);
            Route::put('/{club}', [ClubController::class, 'update']);
            Route::put('/{club}/parrain', [ClubController::class, 'assignSponsor']);
            Route::delete('/{club}', [ClubController::class, 'destroy']);

            Route::post('/{club}/annonces', [ClubAnnouncementController::class, 'store']);
            Route::delete('/{club}/annonces/{annonce}', [ClubAnnouncementController::class, 'destroy'])->whereNumber('annonce');
            Route::post('/{club}/membres/import', [ClubMemberController::class, 'import']);
            Route::post('/{club}/membres', [ClubMemberController::class, 'store']);
            Route::delete('/{club}/membres/{member}', [ClubMemberController::class, 'destroy']);

            Route::post('/{club}/bureau-requests', [ClubBureauRequestController::class, 'store']);
            Route::post('/{club}/bureau-requests/{bureauRequest}/approve', [ClubBureauRequestController::class, 'approve']);
            Route::post('/{club}/bureau-requests/{bureauRequest}/refuse', [ClubBureauRequestController::class, 'refuse']);

            Route::post('/renouvellement/cloture', [ClubRenewalController::class, 'close']);
            Route::post('/renouvellement/ouverture', [ClubRenewalController::class, 'open']);
            Route::post('/renouvellement/rappel', [ClubRenewalController::class, 'remind']);
            Route::post('/{club}/restauration', [ClubRenewalController::class, 'restore']);
            Route::post('/{club}/volontaires', [ClubRenewalController::class, 'volunteer']);
            Route::delete('/{club}/volontaires', [ClubRenewalController::class, 'withdraw']);
            Route::post('/{club}/responsable', [ClubRenewalController::class, 'appoint']);
            Route::delete('/{club}/roles/{member}', [ClubRenewalController::class, 'retire'])->whereUuid('member');

            Route::post('/{club}/mandats', [ClubMandateController::class, 'store']);
            Route::post('/{club}/mandats/{bureau}/cloture', [ClubMandateController::class, 'close']);
            Route::put('/{club}/mandats/{bureau}/membres', [ClubMandateController::class, 'setMember']);
            Route::delete('/{club}/mandats/{bureau}/membres/{member}', [ClubMandateController::class, 'removeMember']);
        });
    });

    Route::middleware(['verified', 'throttle:600,1,photos'])->get('/photos/{id}', [PhotoController::class, 'show'])->whereUuid('id');

    Route::get('/dashboard', DashboardController::class)->middleware('verified');

    Route::middleware('verified')->prefix('messages')->group(function () {
        Route::get('/', [MessageController::class, 'index']);
        Route::get('/attachments/{id}', [MessageController::class, 'attachment'])
            ->whereNumber('id')
            ->middleware('throttle:120,1,messages-read');
        Route::post('/read-all', [MessageController::class, 'markAllRead']);
        Route::post('/{id}/read', [MessageController::class, 'markRead'])->whereNumber('id');
    });

    Route::middleware('verified')->prefix('chat')->group(function () {
        Route::middleware('throttle:120,1,chat-read')->group(function () {
            Route::get('/contacts', [ChatController::class, 'contacts']);
            Route::get('/conversations', [ChatController::class, 'conversations']);
            Route::get('/conversations/{id}/messages', [ChatController::class, 'messages'])->whereNumber('id');
            Route::get('/attachments/{id}', [ChatController::class, 'attachment'])->whereNumber('id');
        });
        Route::middleware('throttle:60,1,chat-write')->group(function () {
            Route::post('/conversations', [ChatController::class, 'open']);
            Route::post('/conversations/{id}/messages', [ChatController::class, 'send'])->whereNumber('id')->middleware(['throttle:pdf-upload', 'espace-base:discussion']);
        });
    });

    // A throttle without a name keys its counter on the user id alone, so it is shared by every
    // unnamed throttle in the app: each group gets its own name.
    Route::middleware(['verified', 'throttle:20,1,account'])->prefix('account')->group(function () {
        Route::put('/profile', [AccountController::class, 'updateProfile']);
        Route::put('/locale', [AccountController::class, 'updateLocale']);
        Route::put('/photo', [PhotoController::class, 'update']);
        Route::delete('/photo', [PhotoController::class, 'destroy']);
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

    // Institutional Administration Control Center (scoped by official ENSET admin sub-roles).
    // Reads and writes are counted apart: the page reloads several lists after each action.
    Route::middleware(['verified', 'admin'])->prefix('admin')->group(function () {
        Route::middleware('throttle:240,1,admin-read')->group(function () {
            Route::get('/overview', [AdminController::class, 'overview']);
            Route::get('/users', [AdminController::class, 'users'])->middleware('admin-can:users,user_profiles');
            Route::get('/users/directory', [AdminController::class, 'userDirectory'])->middleware('admin-can:messages');
            Route::get('/clubs', [AdminController::class, 'clubs'])->middleware('admin-can:clubs');
            Route::get('/club-requests', [ClubCreationRequestController::class, 'adminIndex'])->middleware('admin-can:club_requests');
            Route::get('/messages', [AdminController::class, 'messages'])->middleware('admin-can:messages');
            Route::get('/audit-logs', [AdminController::class, 'auditLogs'])->middleware('admin-can:audit');
            Route::get('/activity-reports', [CompteRenduController::class, 'adminIndex'])->middleware('admin-can:reports');
            Route::get('/roster', [StudentRosterController::class, 'index'])->middleware('admin-can:roster');
            Route::get('/archives', [ArchiveController::class, 'index'])->middleware('admin-can:archives');
            Route::get('/archives/sauvegardes/{id}', [ArchiveController::class, 'download'])->whereNumber('id')->middleware('admin-can:archives');
            Route::get('/roster/template', [StudentRosterController::class, 'template'])->middleware('admin-can:roster');
        });

        Route::middleware('throttle:60,1,admin-write')->group(function () {
            Route::middleware('admin-can:users')->group(function () {
                Route::post('/users/{id}/sanctions', [AdminController::class, 'sanctionUser']);
                Route::post('/users/{id}/verify-email', [AdminController::class, 'verifyUserEmail']);
                Route::post('/users/{id}/force-password-reset', [AdminController::class, 'forceUserPasswordReset']);
                Route::put('/users/{id}/niveau', [AdminController::class, 'updateUserNiveau']);
                Route::delete('/user-sanctions/{sanction}', [AdminController::class, 'revokeUserSanction']);
            });

            Route::put('/users/{id}/profile', [AdminController::class, 'updateUserProfile'])->middleware('admin-can:user_profiles');

            Route::middleware('admin-can:archives')->group(function () {
                Route::post('/archives/sauvegardes/{id}/annulation', [ArchiveController::class, 'restore'])->whereNumber('id');
                Route::post('/archives/etudiants/{id}/retour', [ArchiveController::class, 'restoreStudent'])->whereUuid('id');
            });

            Route::middleware('admin-can:roster')->group(function () {
                Route::post('/roster/import', [StudentRosterController::class, 'import']);
                Route::post('/roster', [StudentRosterController::class, 'store']);
                Route::delete('/roster/{entry}', [StudentRosterController::class, 'destroy'])->whereNumber('entry');
            });

            Route::middleware('admin-can:clubs')->group(function () {
                Route::post('/clubs/{clubId}/sanctions', [AdminController::class, 'sanctionClub'])->whereNumber('clubId');
                Route::delete('/club-sanctions/{sanction}', [AdminController::class, 'revokeClubSanction']);
            });

            Route::middleware('admin-can:club_requests')->group(function () {
                Route::post('/club-requests/{clubRequest}/approve', [ClubCreationRequestController::class, 'approve'])->whereNumber('clubRequest');
                Route::post('/club-requests/{clubRequest}/refuse', [ClubCreationRequestController::class, 'refuse'])->whereNumber('clubRequest');
                Route::post('/club-requests/{clubRequest}/send-approval', [ClubCreationRequestController::class, 'sendApproval'])->whereNumber('clubRequest')->middleware('throttle:15,1,admin-message');
            });

            Route::post('/messages', [AdminController::class, 'sendMessage'])->middleware(['admin-can:messages', 'throttle:15,1,admin-message', 'throttle:pdf-upload', 'espace-base:officiel']);

            Route::middleware('admin-can:announcement')->group(function () {
                Route::post('/announcement', [AdminController::class, 'publishAnnouncement']);
                Route::delete('/announcement', [AdminController::class, 'clearAnnouncement']);
            });
        });
    });
});
