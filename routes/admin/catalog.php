<?php

use App\Http\Controllers\Admin\Catalog\BrandController;
use App\Http\Controllers\Admin\Catalog\CategoryController;
use App\Http\Controllers\Admin\Catalog\ProductController;
use App\Http\Controllers\Admin\Catalog\TagController;
use App\Http\Controllers\Admin\Catalog\AttributeController;
use Illuminate\Support\Facades\Route;

Route::prefix('catalog')->group(function () {
    // Products
    Route::post('products/quick-create', [ProductController::class, 'quickCreate'])->name('products.quick-create');
    Route::post('products/bulk-status', [ProductController::class, 'bulkStatus'])->name('products.bulk-status');
    Route::post('products/bulk-delete', [ProductController::class, 'bulkDelete'])->name('products.bulk-delete');
    Route::resource('products', ProductController::class)->except(['show']);

    // Categories
    Route::resource('categories', CategoryController::class)->except(['show']);
    Route::post('categories/arrange', [CategoryController::class, 'arrange'])->name('categories.arrange');
    Route::post('categories/bulk-status', [CategoryController::class, 'bulkStatus'])->name('categories.bulk-status');
    Route::post('categories/bulk-delete', [CategoryController::class, 'bulkDelete'])->name('categories.bulk-delete');

    // Brands
    Route::get('/brands/search', [BrandController::class, 'search'])->name('brands.search');
    Route::post('/brands/quick-create', [BrandController::class, 'quickCreate'])->name('brands.quick-create');
    Route::post('/brands/bulk-status', [BrandController::class, 'bulkStatus'])->name('brands.bulk-status');
    Route::post('/brands/bulk-delete', [BrandController::class, 'bulkDelete'])->name('brands.bulk-delete');
    Route::resource('brands', BrandController::class)->except(['show']);

    // Tags
    Route::resource('tags', TagController::class)->except(['show']);
    Route::resource('attributes', AttributeController::class)->except(['show']);
});
