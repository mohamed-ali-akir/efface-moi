<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\MonitoringController;
use App\Http\Controllers\Api\Admin\OrganizationModerationController;
use App\Http\Controllers\Api\Admin\SecurityEventController;
use App\Http\Controllers\Api\Admin\TeamController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BeneficiaryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DemoController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\ErasureRequestActionController;
use App\Http\Controllers\Api\ErasureRequestController;
use App\Http\Controllers\Api\FindingController;
use App\Http\Controllers\Api\FindingRequestController;
use App\Http\Controllers\Api\GoogleAccountController;
use App\Http\Controllers\Api\GuidedCheckController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\LegalController;
use App\Http\Controllers\Api\MandateController;
use App\Http\Controllers\Api\MetaController;
use App\Http\Controllers\Api\OrganizationController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\ScanController;
use Illuminate\Support\Facades\Route;

// Toutes ces routes sont préfixées par /api (voir bootstrap/app.php).

// --- Invités ---------------------------------------------------------------
// Limiteur "guest-forms" (AppServiceProvider) : 6 essais par minute et par formulaire, contre la force brute.
// Public : le front y lit si l'application tourne en mode démo.
Route::get('/meta', MetaController::class);
Route::get('/legal', LegalController::class);

// Mode démo uniquement (404 sinon) : entrée sans inscription sur le compte fictif partagé.
// Limiteur "demo-entry" (AppServiceProvider) : 10 entrées par minute et par adresse IP.
Route::post('/demo', DemoController::class)->middleware('throttle:demo-entry');

Route::middleware('throttle:guest-forms')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('not-in-demo');
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('not-in-demo');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('not-in-demo');
});

Route::get('/email/verify/{user}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// --- Utilisateurs connectés -------------------------------------------------
// Limiteur "authenticated" (AppServiceProvider) : 120 requêtes par minute et par compte.
// Invitation d'un agent (mode structure) : lien à usage unique reçu par e-mail.
Route::middleware('throttle:guest-forms')->group(function () {
    Route::get('/invitations/{token}', [InvitationController::class, 'show']);
    Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept']);
});

// "active" : un compte désactivé par un admin perd sa session au premier appel.
Route::middleware(['auth:sanctum', 'active', 'throttle:authenticated'])->group(function () {
    // Administration de l'équipe : réservée aux admins.
    Route::prefix('/admin')->middleware(['verified', 'role:admin'])->name('admin.')->controller(TeamController::class)->group(function () {
        Route::get('/users', 'index')->name('users.index');
        Route::patch('/users/{user}', 'update')->name('users.update');
        Route::post('/users/{user}/deactivate', 'deactivate')->name('users.deactivate');
        Route::post('/users/{user}/reactivate', 'reactivate')->name('users.reactivate');
        Route::post('/invitations', 'invite')->name('invitations.store');
    });
    Route::prefix('/admin')->middleware(['verified', 'role:admin'])->name('admin.')->controller(OrganizationModerationController::class)->group(function () {
        Route::get('/organizations', 'index')->name('organizations.index');
        Route::post('/organizations/{organization}/verify', 'verify')->name('organizations.verify');
        Route::post('/organizations/{organization}/reject', 'reject')->name('organizations.reject');
    });
    Route::prefix('/admin')->middleware(['verified', 'role:admin'])->name('admin.')->controller(SecurityEventController::class)->group(function () {
        Route::get('/security-events', 'index')->name('security-events.index');
        Route::get('/security-events/export', 'export')->name('security-events.export');
    });
    // Supervision : compteurs d'envois, files en attente, jobs en échec, battements.
    Route::get('/admin/monitoring', MonitoringController::class)->middleware(['verified', 'role:admin'])->name('admin.monitoring');
    Route::prefix('/admin')->middleware(['verified', 'role:admin'])->name('admin.')->controller(AdminDashboardController::class)->group(function () {
        Route::get('/dashboard', 'show')->name('dashboard');
        Route::get('/dashboard/activity.csv', 'activity')->name('dashboard.activity');
    });

    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware(['throttle:3,1', 'not-in-demo']);

    Route::get('/profile', [ProfileController::class, 'show']);
    // Démo : le profil du compte partagé (l'identité qui signe toutes les lettres) ne se modifie pas.
    Route::put('/profile', [ProfileController::class, 'update'])->middleware('not-in-demo');

    // Espace de travail : adresse e-mail vérifiée exigée (le compte, lui, reste accessible pour la vérifier).
    Route::middleware('verified')->group(function () {
        Route::get('/organizations/resolve', [OrganizationController::class, 'resolve']);
        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store']);

        Route::get('/dashboard', DashboardController::class);

        Route::get('/requests', [ErasureRequestController::class, 'index']);
        Route::post('/requests', [ErasureRequestController::class, 'store']);
        // "can:view,erasureRequest" appelle ErasureRequestPolicy::view() AVANT le contrôleur
        // (et avant la validation) : la demande d'un autre utilisateur renvoie toujours 403.
        Route::get('/requests/{erasureRequest}', [ErasureRequestController::class, 'show'])->can('view', 'erasureRequest');
        Route::patch('/requests/{erasureRequest}', [ErasureRequestController::class, 'update'])->can('update', 'erasureRequest');
        Route::delete('/requests/{erasureRequest}', [ErasureRequestController::class, 'destroy'])->can('delete', 'erasureRequest');

        // Actions qui font avancer la demande dans la machine à états.
        Route::controller(ErasureRequestActionController::class)
            ->prefix('/requests/{erasureRequest}')
            ->middleware('can:update,erasureRequest')
            ->group(function () {
                // E-mail vérifié, Gmail connecté et limite d'envois : vérifiés dans le contrôleur
                // (la relance en canal manuel n'a pas besoin de Gmail).
                Route::post('/send', 'send');
                Route::post('/reminder', 'reminder');
                Route::post('/mark-sent', 'markSent');
                Route::post('/reception', 'reception');
                Route::post('/responses', 'response');
                Route::post('/complaint', 'complaint');
                Route::post('/close', 'close');
                Route::post('/verify', 'verify');
            });

        // Scanner (V2) : recherche des données publiques du titulaire du compte.
        Route::get('/scans', [ScanController::class, 'index']);
        Route::post('/scans', [ScanController::class, 'store']);
        Route::get('/scans/{scan}', [ScanController::class, 'show'])->can('view', 'scan');
        Route::get('/findings', [FindingController::class, 'index']);
        Route::patch('/findings/{finding}', [FindingController::class, 'update'])->can('update', 'finding');
        Route::post('/findings/requests', [FindingRequestController::class, 'store']);
        Route::get('/guided-checks', GuidedCheckController::class);
    });

    Route::delete('/google-account', [GoogleAccountController::class, 'destroy'])->middleware('not-in-demo');
    Route::delete('/me', [AccountController::class, 'destroy'])->middleware('not-in-demo');

    // Mode structure : dossiers d'usagers et mandats (404 en mode particulier).
    Route::middleware(['verified', 'structure'])->group(function () {
        Route::get('/beneficiaries', [BeneficiaryController::class, 'index']);
        Route::post('/beneficiaries', [BeneficiaryController::class, 'store']);
        // Consultation : l'agent qui suit l'usager, ou un admin (il voit tous les dossiers de l'instance).
        Route::middleware('can:view,beneficiary')->group(function () {
            Route::get('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show']);
            Route::get('/beneficiaries/{beneficiary}/export', [BeneficiaryController::class, 'export']);
            Route::get('/beneficiaries/{beneficiary}/mandates/{mandate}', [MandateController::class, 'download']);
        });
        // Modification : l'agent qui suit l'usager seulement.
        Route::middleware('can:manage,beneficiary')->group(function () {
            Route::patch('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'update']);
            Route::delete('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'destroy']);
            Route::post('/beneficiaries/{beneficiary}/mandates', [MandateController::class, 'store']);
            Route::post('/beneficiaries/{beneficiary}/mandates/{mandate}/revoke', [MandateController::class, 'revoke']);
        });
    });
});

// Les routes ouvertes par une NAVIGATION du navigateur (redirection OAuth, téléchargements)
// sont dans routes/web.php : voir l'explication là-bas.
