<?php

use App\Http\Controllers\Admin\Customers\CustomerController;
use App\Http\Controllers\Admin\ImpersonationController;
use Illuminate\Support\Facades\Route;

Route::prefix('customers')->group(function () {
    Route::resource('customers', CustomerController::class)->except(['show', 'index']);
    Route::get('/customers/{customer}/impersonate', [ImpersonationController::class, 'start'])->name('customers.impersonate');
    Route::get('/impersonate/stop', [ImpersonationController::class, 'stop'])->name('impersonate.stop');
});
