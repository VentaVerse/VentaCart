<?php

use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'admin.session.cap'])
    ->prefix(config('admin.prefix', 'admin'))
    ->name('admin.')
    ->group(function () {
        require __DIR__.'/admin/dashboard.php';
        require __DIR__.'/admin/sales.php';
        require __DIR__.'/admin/catalog.php';
        require __DIR__.'/admin/customers.php';
        require __DIR__.'/admin/content.php';
        require __DIR__.'/admin/storefront.php';
        require __DIR__.'/admin/marketing.php';
        require __DIR__.'/admin/extensions.php';
        require __DIR__.'/admin/settings.php';
        require __DIR__.'/admin/redirects.php';
    });

// The admin UI kit's specimen: every part in every state, for checking the
// look. Its name matches the other apps that carry the kit, so it sits
// outside the 'admin.' name prefix; the session cap still marks it as an
// admin route, so the permission map checks it (any signed-in admin).
Route::middleware(['auth', 'admin.session.cap'])
    ->prefix(config('admin.prefix', 'admin'))
    ->group(function () {
        Route::get('/ui', \App\Http\Controllers\Admin\UiSpecimenController::class)->name('ui.specimen');
    });
