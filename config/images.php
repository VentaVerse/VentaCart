<?php

/*
|--------------------------------------------------------------------------
| Image sizes
|--------------------------------------------------------------------------
|
| Pages show sized copies from the media cache, never the uploaded original.
| A box is width by height, the picture fitted on white (or cropped to fill
| it when crop is true); each box is also made at twice its size for sharp
| screens. Widths are for pictures that keep their own shape, such as
| banners and slides. The active theme may replace any of these with its own
| settings. Only the sizes listed here (and their doubles) are ever made.
|
*/

return [
    'boxes' => [
        'product_card' => ['width' => 400, 'height' => 400, 'crop' => false],
        'product_main' => ['width' => 800, 'height' => 800, 'crop' => false],
        'product_thumb' => ['width' => 120, 'height' => 120, 'crop' => false],
        'cart' => ['width' => 120, 'height' => 120, 'crop' => false],
        'related' => ['width' => 400, 'height' => 400, 'crop' => false],
        'brand_logo' => ['width' => 200, 'height' => 200, 'crop' => false],
        'admin_thumb' => ['width' => 200, 'height' => 200, 'crop' => false],
    ],

    'widths' => [480, 960, 1440, 1920],

    // The longest side any copy may have.
    'max_side' => 2400,
];
