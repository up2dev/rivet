<?php

use Illuminate\Support\Facades\Route;
use MongoDB\Laravel\Eloquent\Model as MongoModel;
use Rivet\Http\Controllers\Auth\AuthController;
use Rivet\Http\Controllers\Auth\LoginController;
use Rivet\Http\Controllers\Auth\PasswordController;
use Rivet\Http\Controllers\Auth\TwoFactorController;
use Rivet\Http\Controllers\Auth\UserController;
use Rivet\Http\Controllers\Log\LogController;

/*
 * Only the authentication and the journal have routes here. The application
 * declares those of the other modules, with its own access rules (see
 * docs/USAGE.md).
 */

Route::prefix('auth')->group(function () {
    Route::middleware(['throttle:rivet.login', 'dataValidation:auth.auth,rivet'])
        ->post('login', [AuthController::class, 'login']);

    Route::get('user/email/{token}', [UserController::class, 'validate']);
    Route::middleware('dataValidation:auth.login,rivet')
        ->post('user/login', [LoginController::class, 'forgot']);

    Route::middleware('dataValidation:auth.passwordForgot,rivet')
        ->post('pwd/forgot', [PasswordController::class, 'forgot']);
    Route::middleware(['rivet.auth:sanctum', 'dataValidation:auth.passwordRenew,rivet'])
        ->post('pwd/renew', [PasswordController::class, 'renew']);
    Route::middleware('dataValidation:auth.passwordForgotRenew,rivet')
        ->post('pwd/{token}', [PasswordController::class, 'mailRenew']);

    Route::middleware('rivet.auth:sanctum')->group(function () {
        Route::get('/', [UserController::class, 'show']);
        Route::middleware('dataValidation:auth.user,rivet')->put('/', [UserController::class, 'editProfile']);
        Route::get('refresh', [AuthController::class, 'refresh']);
        Route::get('logout', [AuthController::class, 'logout']);
    });

    Route::prefix('2fa')->controller(TwoFactorController::class)->group(function () {
        // Also reachable during a login, with a pending token.
        Route::middleware(['resolvePendingTwoFactor', 'throttle:rivet.2fa'])->group(function () {
            Route::post('totp/setup', 'setup');
            Route::post('totp/confirm', 'confirmTotp');
            Route::post('email/enable', 'enableEmail');
            Route::post('email/confirm', 'confirmEmail');
            Route::post('email/request-code', 'requestEmailCode');
            Route::post('verify', 'verify');
        });

        Route::middleware(['rivet.auth:sanctum', 'throttle:rivet.2fa'])->group(function () {
            Route::get('methods', 'methods');
            Route::post('recovery-codes', 'regenerateRecoveryCodes');
            Route::delete('{method}', 'disable');
        });
    });
});

// The journal needs the optional MongoDB package.
if (class_exists(MongoModel::class)) {
    Route::prefix('log')
        ->controller(LogController::class)
        ->middleware(['rivet.auth:sanctum', 'dataValidation:log.log,rivet'])
        ->group(function () {
            Route::get('/', 'list');
            Route::post('/', 'add');
            Route::post('mass', 'massAdd');
        });
}
