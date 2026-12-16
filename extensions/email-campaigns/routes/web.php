<?php

use Extensions\EmailCampaigns\Http\Controllers\AdminEmailCampaignController;
use Extensions\EmailCampaigns\Http\Controllers\NewsletterSubscriptionController;
use Illuminate\Support\Facades\Route;

$adminPrefix = config('admin.prefix', 'admin');

// One page: Marketing > Email writes and sends; the rest answers it.
Route::middleware(['web', 'auth', 'admin.session.cap'])
    ->prefix($adminPrefix . '/extensions/email-campaigns')
    ->name('admin.email-campaigns.')
    ->group(function () {
        Route::get('/', [AdminEmailCampaignController::class, 'index'])->name('index');
        Route::post('/', [AdminEmailCampaignController::class, 'send'])->name('send');
        Route::get('/recipient-count', [AdminEmailCampaignController::class, 'recipientCount'])->name('recipient-count');
        Route::get('/status', [AdminEmailCampaignController::class, 'status'])->name('status');
        Route::post('/test', [AdminEmailCampaignController::class, 'test'])->middleware('throttle:10,1')->name('test');
        Route::get('/customers', [AdminEmailCampaignController::class, 'customers'])->middleware('throttle:120,1')->name('customers');
        Route::get('/products', [AdminEmailCampaignController::class, 'products'])->middleware('throttle:120,1')->name('products');
        Route::post('/{campaign}/continue', [AdminEmailCampaignController::class, 'continueSend'])->name('continue')->whereNumber('campaign');
    });

// Storefront, signed and public: the link inside a campaign. `signed`
// middleware 403s a tampered or unsigned request. Two routes rather than one
// with a flag, because Laravel signs the full query string and a resubscribe
// parameter appended to an unsubscribe link would break its own signature.
Route::middleware(['web', 'signed', 'noindex'])->group(function () {
    Route::get('/newsletter/unsubscribe/{customer}', [NewsletterSubscriptionController::class, 'unsubscribe'])
        ->name('newsletter.unsubscribe')->whereNumber('customer');

    Route::get('/newsletter/resubscribe/{customer}', [NewsletterSubscriptionController::class, 'resubscribe'])
        ->name('newsletter.resubscribe')->whereNumber('customer');
});
