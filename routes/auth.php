<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\FirstAdminController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use Illuminate\Support\Facades\Route;

$adminPrefix = config('admin.prefix', 'admin');

// Admin auth routes — all under the admin prefix
Route::prefix($adminPrefix)->group(function () {

    Route::middleware('guest')->group(function () {
        // Only while no admin exists; see FirstAdminController.
        Route::get('setup', [FirstAdminController::class, 'create'])
            ->name('setup');

        Route::post('setup', [FirstAdminController::class, 'store'])
            ->name('setup.store');

        Route::get('login', [AuthenticatedSessionController::class, 'create'])
            ->name('login');

        Route::post('login', [AuthenticatedSessionController::class, 'store']);

        Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
            ->name('password.request');

        Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
            ->name('password.email');

        Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
            ->name('password.reset');

        Route::post('reset-password', [NewPasswordController::class, 'store'])
            ->name('password.store');
    });

    Route::middleware('auth')->group(function () {
        Route::get('confirm-password', [ConfirmablePasswordController::class, 'show'])
            ->name('password.confirm');

        Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

        // Changing your own password is a root of its own (Change own password), so a group
        // can be kept from it, a demo group for one.
        Route::put('password', [PasswordController::class, 'update'])->name('password.update')
            ->defaults(\App\Support\AdminPermissions::ROUTE_KEY, 'own-password');

        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
            ->name('logout');
    });

});
