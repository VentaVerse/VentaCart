<?php

namespace App\Support\Costs;

use Illuminate\Support\ServiceProvider;

/**
 * The costs module's bindings, views and command. It builds on the pricing module: prices come
 * from PricedCatalog and models from PriceModels. The app's own provider binds the
 * CostedCatalog that says which products have Variations and finds them.
 */
class CostsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stateless, so one instance serves a whole request.
        $this->app->singleton(ProductCost::class);
    }

    public function boot(): void
    {
        // The Price sheet's cost fields, read as costs::fields.
        $this->loadViewsFrom(resource_path('views/admin/costs'), 'costs');

        if ($this->app->runningInConsole()) {
            $this->commands([Console\CheckCostsCommand::class]);
        }
    }
}
