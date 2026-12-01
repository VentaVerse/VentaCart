<?php

/*
|--------------------------------------------------------------------------
| Specials and quantity discounts
|--------------------------------------------------------------------------
|
| The shape is shared between the apps that carry the pricing module; the
| values are each app's own. The shared code reaches every model through
| models.* and reads the catalog's prices through the PricedCatalog the app
| binds. It authorizes writes with the Gate abilities products.create and
| products.edit, which the app grants.
|
*/

return [
    // The class for each kind. product_special and product_discount extend
    // the matching base model in App\Support\Pricing\Models.
    'models' => [
        'product' => App\Models\Product::class,
        'variation' => App\Models\ProductVariant::class,
        'customer_group' => App\Models\CustomerGroup::class,
        'product_special' => App\Models\ProductSpecial::class,
        'product_discount' => App\Models\ProductDiscount::class,
        'user' => App\Models\User::class,
    ],

    // The guard the signed-in admin is read from when a writer is not handed
    // its user; null is the default guard.
    'guard' => null,

    // Whether a special must have an end date. A sale that never ends is
    // easy to forget and keeps selling below the regular price.
    'special_end_required' => (bool) env('PRICING_SPECIAL_END_REQUIRED', true),

    // Whether a price of 0 is a real price. When it is not, a row priced 0
    // reads as unpriced and a fixed rule value of 0 is refused.
    'allow_zero_price' => true,

    // The most rows one list holds for one Variation (or for all of them).
    'max_rules_per_list' => 50,

    // The "What buyers pay now" table on the product page: the most
    // quantities it shows per customer group, and the most prices it draws
    // before it says there are too many.
    'summary' => [
        'tiers' => 10,
        'cells' => 2000,
    ],
];
