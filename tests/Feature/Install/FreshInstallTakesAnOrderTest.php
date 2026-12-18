<?php

namespace Tests\Feature\Install;

use App\Models\Cart;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Services\ExtensionManager;
use App\Services\OrderTotals\OrderTotals;
use App\Services\PaymentManager;
use App\Services\Shipping\ShippingQuoteService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoCatalogSeeder;
use Database\Seeders\StoreSeeder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A fresh install with its sample catalog can take a test order out of the box: the
 * sample data brings one flat delivery rate, and the store's own rates are never
 * added to.
 */
class FreshInstallTakesAnOrderTest extends TestCase
{
    use RefreshDatabase;

    /** The seeders copy photographs into storage; a throwaway folder keeps the app's own clean. */
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        Mail::fake();

        $base = getenv('TMPDIR') ?: sys_get_temp_dir();
        $this->storage = rtrim($base, '/') . '/fresh-install-' . bin2hex(random_bytes(6));
        mkdir($this->storage . '/app/public', 0775, true);
        $this->app->useStoragePath($this->storage);
    }

    protected function tearDown(): void
    {
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        (new Filesystem)->deleteDirectory($this->storage);

        parent::tearDown();
    }

    public function test_a_fresh_install_has_one_delivery_option_and_takes_an_order(): void
    {
        $this->seed(DatabaseSeeder::class);
        app()->forgetInstance(ExtensionManager::class);
        app(ExtensionManager::class)->bootEnabled();

        $rates = DB::table('flat_shipping_rates')->get();
        $this->assertCount(1, $rates);
        $this->assertSame(DemoCatalogSeeder::DELIVERY_NAME, $rates[0]->name);
        $this->assertSame(DemoCatalogSeeder::DELIVERY_COST, (float) $rates[0]->cost);
        $this->assertNull($rates[0]->geo_zone_id, 'It delivers to every address.');
        $this->assertNull($rates[0]->customer_group_id, 'It is offered to every customer.');
        $this->assertSame(0, DB::table('free_shipping_rules')->count(), 'No free shipping rule replaces it.');

        $us = Country::where('iso2', 'US')->firstOrFail();
        $us->update(['is_active' => true]);
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $address = $customer->addresses()->create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1 Demo Street',
            'country_id' => $us->id, 'state' => 'California', 'city' => 'San Francisco',
            'postcode' => '94105', 'telephone' => '5550100', 'is_default' => true,
        ]);
        $product = Product::where('slug', 'vireo-usb-c-hub')->firstOrFail();
        Cart::create(['store_id' => 1, 'customer_id' => $customer->id])->items()->create([
            'product_id' => $product->id, 'name' => $product->name,
            'price' => \App\Support\Pricing::display($product)->price, 'quantity' => 1,
        ]);

        $this->actingAs($customer, 'customer')
            ->postJson(route('checkout.shipping-rates'), ['address_id' => $address->id])
            ->assertOk()
            ->assertJsonPath('methods.0.key', 'flat_rate_' . $rates[0]->id)
            ->assertJsonPath('message', null);

        $this->actingAs($customer, 'customer')->post(route('checkout.place'), [
            'shipping_address_id' => $address->id,
            'payment_method' => 'cod',
            'shipping_method' => 'flat_rate_' . $rates[0]->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = Order::sole();
        $this->assertSame(DemoCatalogSeeder::DELIVERY_NAME, $order->shipping_method);
        $this->assertSame(DemoCatalogSeeder::DELIVERY_COST, (float) $order->shipping_cost);
    }

    public function test_a_store_with_rates_of_its_own_gets_none_added(): void
    {
        app(ExtensionManager::class)->install('shipping-flat-rate');
        DB::table('flat_shipping_rates')->insert(['name' => 'Courier', 'cost' => 12, 'is_active' => false, 'sort_order' => 0]);

        $this->seed(StoreSeeder::class);
        $this->seed(DemoCatalogSeeder::class);

        $this->assertSame(['Courier'], DB::table('flat_shipping_rates')->pluck('name')->all());
    }

    public function test_a_store_with_a_catalog_of_its_own_gets_no_rate(): void
    {
        app(ExtensionManager::class)->install('shipping-flat-rate');
        $this->seed(StoreSeeder::class);
        Product::withoutGlobalScopes()->create([
            'store_id' => 1, 'name' => 'Merchant Item', 'slug' => 'merchant-item', 'sku' => 'DEMO-900',
            'price' => 150, 'quantity' => 3, 'is_active' => true,
        ]);

        $this->seed(DemoCatalogSeeder::class);

        $this->assertSame(0, DB::table('flat_shipping_rates')->count());
    }

    public function test_without_flat_rate_shipping_installed_the_catalog_still_seeds(): void
    {
        $this->seed(StoreSeeder::class);
        $this->seed(DemoCatalogSeeder::class);

        $this->assertSame(12, Product::withoutGlobalScopes()->count());
    }
}
