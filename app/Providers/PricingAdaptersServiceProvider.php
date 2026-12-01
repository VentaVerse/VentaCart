<?php

namespace App\Providers;

use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\PricingAdapters\StoreCatalog;
use Illuminate\Support\ServiceProvider;

/**
 * The store's side of the pricing module (App\Support\Pricing): the catalog it reads prices and
 * Variations from. Its abilities, products.create and products.edit, are the admin permissions
 * of the same names, which the Gate already answers for any ability nothing else defines.
 */
class PricingAdaptersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PricedCatalog::class, StoreCatalog::class);
    }
}
