<?php

use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\MailSettingsController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SettingsController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\LeadController;
use App\Http\Controllers\Api\V1\LeadConfigurationController;
use App\Http\Controllers\Api\V1\LeadImportController;
use App\Support\IsolatedDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Lets the browser tests prove which database this server uses before they write anything. Absent outside APP_ENV=testing.
    if (app()->environment('testing')) {
        Route::get('testing/database', function () {
            abort_unless(app()->environment('testing'), 404);

            return response()->json(['environment' => app()->environment(), 'driver' => DB::connection()->getDriverName(), 'database' => IsolatedDatabase::name()]);
        });
    }

    // Public authentication routes (self-registration intentionally disabled)
    Route::prefix('auth')->group(function () {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');
        Route::post('accept-invitation', [AuthController::class, 'acceptInvitation'])->middleware('throttle:password-reset');
        Route::get('verify-email/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->middleware(['signed', 'throttle:6,1'])
            ->name('verification.verify');
    });

    // Authenticated, active-account, organization-isolated routes
    Route::middleware(['auth:sanctum', 'active', 'org.context'])->group(function () {
        Route::prefix('auth')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
            Route::post('change-password', [AuthController::class, 'changePassword']);
            Route::post('email/verification-notification', [AuthController::class, 'sendVerificationNotification'])
                ->middleware('throttle:6,1');
        });

        // Dashboard
        Route::prefix('dashboard')->group(function () {
            Route::get('summary', [DashboardController::class, 'summary']);
            Route::get('recent-activity', [DashboardController::class, 'recentActivity']);
        });

        // Organizations
        Route::prefix('organizations')->group(function () {
            Route::get('/', [OrganizationController::class, 'index']);
            Route::post('/', [OrganizationController::class, 'store']);
            Route::get('/{organization}', [OrganizationController::class, 'show']);
            Route::patch('/{organization}', [OrganizationController::class, 'update']);
            Route::patch('/{organization}/status', [OrganizationController::class, 'updateStatus']);
        });

        // Users
        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'index']);
            Route::post('/', [UserController::class, 'store']);
            Route::get('/{user}', [UserController::class, 'show']);
            Route::patch('/{user}', [UserController::class, 'update']);
            Route::patch('/{user}/status', [UserController::class, 'updateStatus']);
            Route::post('/{user}/resend-invitation', [UserController::class, 'resendInvitation'])->middleware('throttle:account-email');
            Route::post('/{user}/revoke-invitation', [UserController::class, 'revokeInvitation']);
            Route::post('/{user}/resend-verification', [UserController::class, 'resendVerification'])->middleware('throttle:account-email');
        });

        // Roles & Permissions
        Route::prefix('roles')->group(function () {
            Route::get('/', [RoleController::class, 'index']);
            Route::post('/', [RoleController::class, 'store']);
            Route::get('/{role}', [RoleController::class, 'show']);
            Route::patch('/{role}', [RoleController::class, 'update']);
            Route::delete('/{role}', [RoleController::class, 'destroy']);
        });
        Route::get('permissions', [PermissionController::class, 'index']);

        // Profile
        Route::prefix('profile')->group(function () {
            Route::get('/', [ProfileController::class, 'show']);
            Route::patch('/', [ProfileController::class, 'update']);
            Route::post('/avatar', [ProfileController::class, 'uploadAvatar']);
            Route::delete('/avatar', [ProfileController::class, 'deleteAvatar']);
        });

        // Settings
        Route::prefix('settings')->group(function () {
            Route::get('/', [SettingsController::class, 'show']);
            Route::patch('/', [SettingsController::class, 'update']);
            Route::post('/logo', [SettingsController::class, 'uploadLogo']);
            Route::delete('/logo', [SettingsController::class, 'deleteLogo']);
            Route::get('/mail', [MailSettingsController::class, 'show']);
            Route::put('/mail', [MailSettingsController::class, 'update']);
            Route::post('/mail/test', [MailSettingsController::class, 'test'])->middleware('throttle:account-email');
        });

        // Audit logs (read-only)
        Route::prefix('audit-logs')->group(function () {
            Route::get('/', [AuditLogController::class, 'index']);
            Route::get('/{auditLog}', [AuditLogController::class, 'show']);
        });

        Route::prefix('leads')->group(function () {
            Route::get('/', [LeadController::class, 'index']);
            Route::post('/', [LeadController::class, 'store']);
            Route::get('/dashboard/summary', [LeadController::class, 'dashboard']);
            Route::get('/assignable-users', [LeadController::class, 'assignableUsers']);
            Route::post('/check-duplicates', [LeadController::class, 'checkDuplicates']);
            Route::post('/bulk/{operation}', [LeadController::class, 'bulk'])->whereIn('operation', ['assign','status','priority','archive']);
            Route::get('/export', [LeadController::class, 'export']);
            Route::get('/{lead}', [LeadController::class, 'show'])->whereNumber('lead');
            Route::patch('/{lead}', [LeadController::class, 'update'])->whereNumber('lead');
            Route::patch('/{lead}/assignment', [LeadController::class, 'assign'])->whereNumber('lead');
            Route::patch('/{lead}/status', [LeadController::class, 'status'])->whereNumber('lead');
            Route::patch('/{lead}/priority', [LeadController::class, 'priority'])->whereNumber('lead');
            Route::patch('/{lead}/qualification', [LeadController::class, 'qualification'])->whereNumber('lead');
            Route::post('/{lead}/archive', [LeadController::class, 'archive'])->whereNumber('lead');
            Route::post('/{lead}/restore', [LeadController::class, 'restore'])->whereNumber('lead');
            Route::get('/{lead}/notes', [LeadController::class, 'notes'])->whereNumber('lead');
            Route::post('/{lead}/notes', [LeadController::class, 'addNote'])->whereNumber('lead');
            Route::patch('/{lead}/notes/{note}', [LeadController::class, 'updateNote'])->whereNumber('lead');
            Route::post('/{lead}/contact-outcomes', [LeadController::class, 'contactOutcome'])->whereNumber('lead');
            Route::get('/{lead}/history', [LeadController::class, 'history'])->whereNumber('lead');
        });
        Route::prefix('lead-configuration')->group(function () {
            Route::get('/sources', [LeadConfigurationController::class, 'sources']);
            Route::get('/statuses', [LeadConfigurationController::class, 'statuses']);
            Route::get('/interests', [LeadConfigurationController::class, 'interests']);
            Route::get('/reasons', [LeadConfigurationController::class, 'reasons']);
            Route::post('/{type}', [LeadConfigurationController::class, 'store']);
            Route::patch('/{type}/{id}', [LeadConfigurationController::class, 'update']);
        });
        Route::prefix('leads/import')->group(function () {
            Route::get('/template/{format}', [LeadImportController::class, 'template']);
            Route::post('/preview', [LeadImportController::class, 'preview']);
            Route::post('/validate', [LeadImportController::class, 'validateMapping']);
            Route::post('/confirm', [LeadImportController::class, 'confirm']);
            Route::get('/', [LeadImportController::class, 'history']);
            Route::get('/{batch}/errors', [LeadImportController::class, 'errors']);
        });
    });
});
