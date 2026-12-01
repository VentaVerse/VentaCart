<?php

namespace App\Support\Pricing;

use Illuminate\Support\ServiceProvider;

/**
 * The pricing module's bindings and views. The app's own provider registers what is particular
 * to it: the PricedCatalog that reads its prices and Variations, and the Gate abilities
 * products.create and products.edit when it does not grant them already.
 */
class PricingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stateless, so one instance prices a whole request.
        $this->app->singleton(PriceResolver::class);
        $this->app->singleton(PricingRules::class);
    }

    public function boot(): void
    {
        // The product page's tab, read as pricing::tab.
        $this->loadViewsFrom(resource_path('views/admin/pricing'), 'pricing');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\CheckPricingCommand::class]);
        }
    }
}
