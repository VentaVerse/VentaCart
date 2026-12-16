<?php

use App\Http\Controllers\Admin\Storefront\HomePageController;
use Illuminate\Support\Facades\Route;

// The storefront: the home page list of the active theme. The theme
// directory itself lives under extensions/theme, mounted by its extension.
Route::prefix('storefront')->group(function () {
    Route::get('/home-page', [HomePageController::class, 'index'])->name('home-page.index');
    Route::get('/home-page/create', [HomePageController::class, 'create'])->name('home-page.create');
    Route::post('/home-page', [HomePageController::class, 'store'])->name('home-page.store');
    Route::get('/home-page/products', [HomePageController::class, 'products'])->name('home-page.products');
    Route::get('/home-page/{section}/edit', [HomePageController::class, 'edit'])->whereNumber('section')->name('home-page.edit');
    Route::put('/home-page/{section}', [HomePageController::class, 'update'])->whereNumber('section')->name('home-page.update');
    Route::post('/home-page/{section}/move', [HomePageController::class, 'move'])->whereNumber('section')->name('home-page.move');
    Route::delete('/home-page/{section}', [HomePageController::class, 'destroy'])->whereNumber('section')->name('home-page.destroy');
});
