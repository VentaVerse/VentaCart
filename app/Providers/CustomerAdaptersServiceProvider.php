<?php

namespace App\Providers;

use App\Models\CustomerGroup;
use App\Models\User;
use App\Support\CustomerAdapters\StoreCustomerFields;
use App\Support\CustomerAdapters\StoreCustomerOrders;
use App\Support\CustomerAdapters\StoreCustomerTabs;
use App\Support\Customers\Contracts\CustomerAppFields;
use App\Support\Customers\Contracts\CustomerOrders;
use App\Support\Customers\Contracts\CustomerRecordTabs;
use App\Support\Customers\CustomerGroupUsage;
use App\Support\Customers\Events\CustomerGroupsChanged;
use App\Support\Customers\Usage\ColumnUsage;
use App\Support\Customers\Usage\JsonUsage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The store's side of the customers module (App\Support\Customers): the Gate abilities it
 * authorizes with, the store's own customer fields and orders, everything that names a
 * customer group, and the cached default group.
 */
class CustomerAdaptersServiceProvider extends ServiceProvider
{
    /**
     * Each ability of the customers module, granted by any of these admin permissions. A view
     * is the view permission; an edit is any write permission of the area. The admin routes
     * still ask the exact permission of each request.
     *
     * @var array<string, list<string>>
     */
    public const ABILITIES = [
        'customers.view' => ['customers.view'],
        'customers.edit' => ['customers.create', 'customers.edit', 'customers.delete'],
        'customer-groups.view' => ['customer-groups.view'],
        'customer-groups.edit' => ['customer-groups.create', 'customer-groups.edit', 'customer-groups.delete'],
    ];

    public function register(): void
    {
        $this->app->bind(CustomerAppFields::class, StoreCustomerFields::class);
        $this->app->bind(CustomerOrders::class, StoreCustomerOrders::class);
        $this->app->bind(CustomerRecordTabs::class, StoreCustomerTabs::class);

        $this->app->extend(CustomerGroupUsage::class, function (CustomerGroupUsage $usage): CustomerGroupUsage {
            foreach (self::usageSources() as $source) {
                $usage->register($source);
            }

            return $usage;
        });
    }

    /**
     * Everything that names a customer group, in the order a refusal lists them. Deleting a
     * group would widen most of these to every customer (an empty group means everyone), so
     * each one blocks the delete. A table an extension makes counts once it is installed.
     *
     * @return list<\App\Support\Customers\Contracts\GroupUsageSource>
     */
    public static function usageSources(): array
    {
        return [
            ColumnUsage::table('discounts', 'discount', 'discounts', 'product_discounts'),
            ColumnUsage::table('specials', 'special', 'specials', 'product_specials'),
            ColumnUsage::table('visibility', 'product limited to it', 'products limited to it', 'customer_group_product'),
            ColumnUsage::model('customers', 'customer', 'customers', 'customer'),
            ColumnUsage::model('orders', 'order', 'orders', 'order'),
            ColumnUsage::table('coupons', 'coupon', 'coupons', 'coupons'),
            ColumnUsage::table('flat_shipping_rates', 'flat shipping rate', 'flat shipping rates', 'flat_shipping_rates'),
            ColumnUsage::table('weight_based_shipping', 'weight-based shipping method', 'weight-based shipping methods', 'weight_based_method_customer_group'),
            ColumnUsage::table('abandoned_cart_rules', 'abandoned cart rule', 'abandoned cart rules', 'abandoned_cart_rules'),
            JsonUsage::table('free_shipping_rules', 'free shipping rule', 'free shipping rules', 'free_shipping_rules', ['customer_group_ids', 'exclude_customer_group_ids']),
            JsonUsage::table('payment_restrictions', 'payment method restriction', 'payment method restrictions', 'payment_method_restrictions', ['customer_group_ids', 'exclude_customer_group_ids']),
            JsonUsage::table('review_requests', 'review request setting', 'review request settings', 'settings', ['value'], ['group' => 'reviews', 'key' => 'review_customer_groups']),
        ];
    }

    /**
     * The pages sit under the admin's own prefix, which a store may change in its settings;
     * AppServiceProvider has read it by the time this boots.
     */
    public function followAdminPrefix(): void
    {
        config(['customers.routes.prefix' => trim((string) config('admin.prefix', 'admin'), '/') ?: 'admin']);
    }

    public function boot(): void
    {
        $this->followAdminPrefix();

        // A super admin passes every ability before these are asked (AdminPermissionServiceProvider).
        foreach (self::ABILITIES as $ability => $permissions) {
            Gate::define($ability, function ($user) use ($permissions): bool {
                if (! $user instanceof User) {
                    return false;
                }
                foreach ($permissions as $permission) {
                    if ($user->hasPermission($permission)) {
                        return true;
                    }
                }

                return false;
            });
        }

        // Pricing, shipping and payment rules read the default group's id from the cache; any
        // change to a group may move the default. A void listener: one returning false would
        // stop the event before later listeners.
        Event::listen(CustomerGroupsChanged::class, function (): void {
            Cache::forget(CustomerGroup::DEFAULT_ID_CACHE_KEY);
        });
    }
}
