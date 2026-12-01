<?php

use App\Http\Controllers\Admin\ImpersonationController;
use Illuminate\Support\Facades\Route;

// The customer pages themselves are the shared customers module's (config/customers.php); the
// store adds signing in as a customer on the storefront.
Route::prefix('customers')->group(function () {
    Route::get('/customers/{customer}/impersonate', [ImpersonationController::class, 'start'])->name('customers.impersonate');
    Route::get('/impersonate/stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
});
