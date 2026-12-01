<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Providers\AdminPermissionServiceProvider::class,
    // The media library, then the store's side of it (where paths are kept, the abilities).
    App\Support\Media\MediaLibraryServiceProvider::class,
    App\Providers\MediaServiceProvider::class,
    // The customers module, then the store's side of it (its fields, orders, abilities and
    // everything that names a customer group).
    App\Support\Customers\CustomersServiceProvider::class,
    App\Providers\CustomerAdaptersServiceProvider::class,
    // Specials and quantity discounts, then the store's catalog they read.
    App\Support\Pricing\PricingServiceProvider::class,
    App\Providers\PricingAdaptersServiceProvider::class,
    // Product and Variation costs, built on pricing, then how the store tells a product with
    // Variations.
    App\Support\Costs\CostsServiceProvider::class,
    App\Providers\CostAdaptersServiceProvider::class,
    App\Providers\ThemeServiceProvider::class,

    // Extension kernel: boots every installed+enabled extension's own
    // provider from the `extensions` DB registry. Individual extensions
    // (e.g. banners) are never listed here — see App\Services\ExtensionManager.
    App\Providers\ExtensionServiceProvider::class,
];
