<?php

namespace Extensions\CourierFulfillment;

use Extensions\CourierFulfillment\Console\Commands\PollCourierStatus;
use Extensions\CourierFulfillment\Couriers\Lbc\LbcFulfillment;
use Extensions\CourierFulfillment\Couriers\QuadX\QuadXFulfillment;
use Extensions\CourierFulfillment\Couriers\Spx\SpxFulfillment;
use App\Support\SettingsNav;
use Extensions\CourierFulfillment\Console\Commands\ImportPickupAddressFromSettings;
use Extensions\CourierFulfillment\Console\Commands\LbcPickupProofOfConcept;
use Extensions\CourierFulfillment\Console\Commands\LbcTrack;
use Extensions\CourierFulfillment\Console\Commands\LbcWaybill;
use Extensions\CourierFulfillment\Console\Commands\MigrateLbcKeysToModes;
use Extensions\CourierFulfillment\Console\Commands\SpxLocationsCompile;
use Extensions\CourierFulfillment\Database\Seeders\CourierFulfillmentScheduledTaskSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class CourierFulfillmentServiceProvider extends ServiceProvider
{
    /** Views of saved courier secrets one admin may make per minute. */
    public const SECRET_REVEALS_PER_MINUTE = 10;

    /** And per hour, so a steady trickle cannot add up either. */
    public const SECRET_REVEALS_PER_HOUR = 60;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/courier-fulfillment.php', 'courier-fulfillment');
    }

    public function boot(): void
    {
        // The settings page's View button for a saved courier secret. Per
        // admin, so one person viewing keys never throttles another, and
        // tight enough that the endpoint cannot be used to read secrets in
        // bulk.
        RateLimiter::for('courier-secret-reveal', function (Request $request) {
            $by = 'courier-secret-reveal:' . ($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [
                Limit::perMinute(self::SECRET_REVEALS_PER_MINUTE)->by($by . ':minute'),
                Limit::perHour(self::SECRET_REVEALS_PER_HOUR)->by($by . ':hour'),
            ];
        });

        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        $this->loadRoutesFrom(__DIR__ . '/../routes/api.php');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'courier-fulfillment');
        \Illuminate\Support\Facades\Blade::anonymousComponentPath(__DIR__ . '/../resources/views/components', 'courier-fulfillment');

        // The automatic email list lives here, on Status Mapping: this is
        // the extension that automates order handling, as in OpenCart. Core
        // emails only when asked unless something is bound.
        $this->app->singleton(\App\Contracts\OrderEmailPolicy::class, FulfillmentEmailPolicy::class);

        // Register couriers. Adding a competitor later = one more line here.
        CourierManager::register(QuadXFulfillment::class);
        CourierManager::register(SpxFulfillment::class);
        // LBC books once its settings are complete. Every LBC request is
        // live and LBC has no cancel endpoint; see LbcFulfillment.
        CourierManager::register(LbcFulfillment::class);

        // Status updates use the pull/fetch model. The poll runs as a managed
        // scheduled task (Settings > Scheduled tasks), driven by the global schedule:run
        // cron, deliberately NOT a hardcoded schedule here.
        //
        // Registered unconditionally, not behind runningInConsole(). The
        // Scheduled tasks page's Run now calls Artisan::call() inside an HTTP
        // request, where that check is false, so gating on it left the command
        // unresolvable from the one screen built to run it. commands() is
        // already lazy: it defers to Artisan::starting(), so a web request that
        // never boots Artisan pays nothing for this.
        $this->commands([
            PollCourierStatus::class,
            ImportPickupAddressFromSettings::class,
            MigrateLbcKeysToModes::class,
            LbcPickupProofOfConcept::class,
            LbcTrack::class,
            LbcWaybill::class,
            SpxLocationsCompile::class,
        ]);

        // Who may configure this module. Same answer FulfillmentController
        // already computes for its own "Fulfillment settings" affordance (the
        // manifest nav entry's permission, null meaning any authenticated
        // admin), stated once as an ability so the pickup-address CRUD's
        // controller and its Form Request authorize against the same rule
        // rather than each re-deriving it.
        Gate::define('courier-fulfillment.configure', function ($user) {
            // Wave 0: the rule lives in the extension's OWN manifest (the
            // admin_nav entry's 'permission'; null = any authenticated
            // admin). An extension never depends on a core registry entry
            // for its own gate — the old SettingsNav::find('fulfillment')
            // read broke the moment that core entry retired.
            $manifest = app(\App\Services\ExtensionManager::class)
                ->discovered()->get('courier-fulfillment');
            $permission = $manifest['admin_nav'][0]['permission'] ?? null;

            return $permission === null || $user->hasPermission($permission);
        });
        $this->registerSeeder(CourierFulfillmentScheduledTaskSeeder::class);

        // NOTE: this provider used to also register a
        // View::composer('layouts.admin', ...) here, feeding fulfillmentEnabled/
        // fulfillmentInstalled to the pre-kernel sidebar partial. `layouts.admin`
        // no longer exists (admin-v2's sidebar renders from config/admin-nav.php
        // + App\Support\AdminNav, gated by Route::has() — see that config file's
        // 'fulfillment' entry) so the composer was dead code; removed rather than
        // ported. The 'fulfillment_enabled' setting it read now does real work as
        // an opt-out "pause the queue" toggle, read directly by
        // FulfillmentController::index() (renders an explanatory empty state
        // rather than hiding/redirecting anything) — see that controller and
        // CourierSettingsController's task reports for the full history.
    }

    /** Make db:seed pick up this extension's seeder (same hook core uses). */
    private function registerSeeder(string $seeder): void
    {
        $seeders = config('venta.extension_seeders', []);
        $seeders[] = $seeder;
        config(['venta.extension_seeders' => $seeders]);
    }
}
