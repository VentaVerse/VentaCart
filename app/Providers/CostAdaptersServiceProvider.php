<?php

namespace App\Providers;

use App\Support\CostAdapters\StoreCosts;
use App\Support\Costs\Contracts\CostedCatalog;
use Illuminate\Support\ServiceProvider;

/**
 * The store's side of the costs module (App\Support\Costs): how it tells a product with
 * Variations and finds them. Prices come through the pricing adapter.
 */
class CostAdaptersServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CostedCatalog::class, StoreCosts::class);
    }
}
