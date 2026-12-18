<?php

namespace App\Providers;

use App\Services\ExtensionManager;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\NoPendingMigrations;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Boots every installed+enabled extension's own provider. Registering extension
 * providers here (in register(), not boot()) is deliberate: providers added via
 * $this->app->register() during another provider's register() phase are still
 * included in the framework's normal boot loop, so their boot() hooks (routes,
 * views, nav merges) run exactly like any statically-declared provider.
 */
class ExtensionServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ExtensionManager::class);

        $this->app->make(ExtensionManager::class)->bootEnabled();
    }

    public function boot(): void
    {
        // New files plus `php artisan migrate` is the whole update: a package
        // whose files moved to a newer version is brought up to date when the
        // migrate run ends, with or without migrations of core's to run.
        Event::listen([MigrationsEnded::class, NoPendingMigrations::class], function (object $event): void {
            if (($event->method ?? 'up') === 'up') {
                $this->app->make(ExtensionManager::class)->applyWaitingUpdates();
            }
        });
    }
}
