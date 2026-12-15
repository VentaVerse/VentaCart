<?php

use App\Http\Controllers\ImageCacheController;
use Illuminate\Support\Facades\Route;

// A sized copy the web server did not find: made now and returned. No session or cookies,
// so a picture's response can be cached by the browser and any proxy.
$base = trim((string) parse_url((string) config('media.url'), PHP_URL_PATH), '/');
$prefix = ($base === '' ? '' : $base.'/').trim((string) config('media.cache_dir'), '/');

Route::get($prefix.'/{path}', ImageCacheController::class)
    ->where('path', '.+\.webp')
    ->name('image-cache');
