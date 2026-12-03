<?php

/*
|--------------------------------------------------------------------------
| Media library
|--------------------------------------------------------------------------
|
| Where the library keeps its files, how its copies are sized, and where its
| page and endpoints are mounted. The disk must use the local driver. The root
| and the cache folder are each one folder name on that disk, side by side.
|
*/

return [
    'disk' => env('MEDIA_DISK', 'public'),

    // The one folder the library lists and writes. Nothing outside it can be
    // browsed, changed or deleted through the library.
    'root' => env('MEDIA_ROOT', 'media'),

    // The address the disk is served from. Null uses the disk's own url. A
    // path such as /storage keeps every address on the host the page was
    // opened on.
    'url' => env('MEDIA_URL', '/storage'),

    // Square copies made on demand: {cache_dir}/{path}-{side}x{side}.jpg.
    'cache_dir' => env('MEDIA_CACHE_DIR', 'cache'),

    // Each copy size by kind. max_bytes caps a copy's file size; null or
    // missing is no cap. An app may bind its own MediaSizes instead.
    'sizes' => [
        'thumb' => ['side' => 200],
        'preview' => ['side' => 500],
    ],

    // 'products' puts a product's uploads in root/products; 'brand' in a
    // folder per brand, read through the app's BrandNames binding.
    'product_folder' => env('MEDIA_PRODUCT_FOLDER', 'products'),

    // Folders under the root that are always listed and cannot be renamed,
    // moved or deleted.
    'fixed_folders' => ['products'],

    // Store a WebP upload as a JPEG, for places that cannot take WebP.
    'webp_to_jpeg' => env('MEDIA_WEBP_TO_JPEG', false),

    // Turn every stored name into a slug (lower case, dashes).
    'slug_names' => env('MEDIA_SLUG_NAMES', false),

    'limits' => [
        // The most pixels a copy is made from: decoding takes about four
        // bytes a pixel, and a larger picture would exhaust PHP's memory.
        'max_decode_pixels' => env('MEDIA_MAX_DECODE_PIXELS', 36000000),
        // How far decoding a picture may raise PHP's memory_limit, in bytes; null is as far
        // as PHP allows. A picture that needs more is shown as its original, uncopied.
        'max_decode_memory' => env('MEDIA_MAX_DECODE_MEMORY'),
        // An upload or import is refused when it would leave the media disk with less free
        // space than this, in bytes, so the library never fills the disk the store runs on.
        'min_free_bytes' => (int) env('MEDIA_MIN_FREE_BYTES', 1073741824),
        // Seconds of copy making one request may spend before it shows originals instead.
        'copy_seconds_per_request' => 3.0,
    ],

    'video' => [
        // The largest video an upload may be, in bytes. PHP's
        // upload_max_filesize and post_max_size cap it too; the smallest applies.
        'max_bytes' => (int) env('MEDIA_VIDEO_MAX_BYTES', 104857600),
    ],

    'routes' => [
        'enabled' => true,
        // The page is {prefix}/media; the endpoints sit under it. The store's own provider
        // replaces this with its admin prefix, which a store may change in its settings.
        'prefix' => 'admin',
        // Every route also carries a rate limiter of its own.
        'middleware' => ['web', 'auth', 'admin.session.cap'],
    ],

    // The guard the signed-in admin is read from; null is the default guard.
    'guard' => null,

    // The image field <x-media-picker> wears the admin UI kit's classes for its label, required
    // mark, help mark, buttons and the row they sit in. Leave a key out for the field's own
    // plain look; help_component names a component that draws the help instead.
    'picker' => [
        'label' => 'label',
        'required' => 'req',
        'help' => 'help',
        'row' => 'btns',
        'button' => 'btn btn--secondary btn--row',
        'remove' => 'btn btn--ghost btn--row',
    ],

    // The component the library page extends: the admin's kit page frame.
    'layout' => 'admin.page',

    // The library page counts the pictures nothing uses in this folder under
    // the root and offers to show them. Counting the whole library would ask
    // every reference source about every picture on each visit, so it is one
    // folder. Null hides the panel.
    'unused_folder' => 'catalog',
];
