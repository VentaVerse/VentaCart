<?php

use App\Support\Customers\Http\CustomerGroupController;
use App\Support\Customers\Http\CustomerGroupPagesController;
use App\Support\Customers\Http\CustomerPagesController;
use Illuminate\Support\Facades\Route;

// The customer and customer group pages, under {routes.prefix}/customers with the middleware and
// the route name prefix config/customers.php gives. Every page and door also asks its Gate
// ability itself.
Route::prefix(trim((string) config('customers.routes.prefix'), '/').'/customers')
    ->middleware(config('customers.routes.middleware'))
    ->name((string) config('customers.routes.name'))
    ->group(function (): void {
        Route::prefix('customers')->name('customers.')->group(function (): void {
            Route::get('/', [CustomerPagesController::class, 'index'])->name('index');
        });

        Route::prefix('groups')->name('customer-groups.')->whereNumber('group')->group(function (): void {
            Route::get('/', [CustomerGroupPagesController::class, 'index'])->name('index');
            Route::get('create', [CustomerGroupPagesController::class, 'create'])->name('create');
            Route::post('/', [CustomerGroupController::class, 'store'])->name('store');
            Route::get('{group}/edit', [CustomerGroupPagesController::class, 'edit'])->name('edit');
            Route::match(['PUT', 'PATCH'], '{group}', [CustomerGroupController::class, 'update'])->name('update');
            Route::delete('{group}', [CustomerGroupController::class, 'destroy'])->name('destroy');
            Route::post('{group}/default', [CustomerGroupController::class, 'makeDefault'])->name('default');
        });
    });
