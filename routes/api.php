<?php

use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\PricingController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\VariantController;
use Illuminate\Support\Facades\Route;

/*
 * The store's API, version 1. Loaded under the `api` prefix and middleware
 * group (bootstrap/app.php), so every path below answers at /api/v1/...
 *
 * These paths, methods and payloads are a contract: programs outside the
 * store call them exactly as written. A change means a new version.
 *
 * Every call needs an API key (erp.auth), and each route needs the area and
 * mode App\Support\ApiAbility maps it to. Extensions add their own api/v1
 * routes behind the same key check (reviews, courier fulfillment).
 * Documented in docs/api.md.
 */
Route::prefix('v1')->middleware('erp.auth')->group(function () {
    // Catalog (read-only lookups)
    Route::get('/categories', [CatalogController::class, 'categories']);
    Route::get('/brands', [CatalogController::class, 'brands']);
    Route::get('/order-statuses', [CatalogController::class, 'orderStatuses']);
    Route::get('/shipping-couriers', [CatalogController::class, 'shippingCouriers']);
    Route::get('/customer-groups', [CatalogController::class, 'customerGroups']);

    // Products
    Route::get('/products', [ProductController::class, 'index']);
    Route::get('/products/{sku}', [ProductController::class, 'show']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::put('/products/{sku}', [ProductController::class, 'update']);
    Route::delete('/products/{sku}', [ProductController::class, 'destroy']);
    Route::put('/products/{sku}/qty', [ProductController::class, 'updateQuantity']);
    Route::post('/products/{sku}/images', [ProductController::class, 'uploadImages']);

    // Special prices and discounts. A PUT replaces the whole list.
    Route::get('/products/{sku}/specials', [PricingController::class, 'specials']);
    Route::put('/products/{sku}/specials', [PricingController::class, 'replaceSpecials']);
    Route::get('/products/{sku}/discounts', [PricingController::class, 'discounts']);
    Route::put('/products/{sku}/discounts', [PricingController::class, 'replaceDiscounts']);

    // Variations
    Route::get('/products/{sku}/variants', [VariantController::class, 'index']);
    Route::get('/variants/{sku}', [VariantController::class, 'show']);
    Route::put('/variants/{sku}', [VariantController::class, 'update']);
    Route::post('/products/{sku}/variants', [VariantController::class, 'store']);

    // Orders
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{id}', [OrderController::class, 'show']);
    Route::put('/orders/{id}/status', [OrderController::class, 'updateStatus']);
});
