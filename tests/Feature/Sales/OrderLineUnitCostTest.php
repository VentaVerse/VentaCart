<?php

namespace Tests\Feature\Sales;

use App\Models\Cart;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Services\OrderTotals\OrderTotals;
use App\Services\PaymentManager;
use App\Services\Shipping\ShippingQuoteService;
use Extensions\ShippingFlatRate\Models\FlatShippingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Each order line records what one unit cost the store when it was written, at checkout and in
 * the admin. A later cost change never moves it, and editing an order keeps what each line
 * recorded.
 */
class OrderLineUnitCostTest extends TestCase
{
    use RefreshDatabase;

    private Product $plain;

    private Product $varied;

    private ProductVariant $red;

    private OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        Mail::fake();
        Cache::forget('default_customer_group_id');
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->status = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1, 'is_default' => true, 'deducts_stock' => false]);

        $this->plain = Product::create([
            'store_id' => 1, 'name' => 'Demo Cable', 'slug' => 'demo-cable', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'weight' => 1, 'is_active' => true, 'cost_amount' => '300',
        ]);
        $this->varied = Product::create([
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-002',
            'price' => 1000, 'quantity' => 5, 'weight' => 1, 'is_active' => true, 'has_variants' => true,
        ]);
        $this->red = $this->varied->variants()->create([
            'sku' => 'DEMO-002-RED', 'price' => 1000, 'price_modifier' => 0, 'quantity' => 5, 'is_active' => true,
            'cost_amount' => '600', 'cost_additional' => '20',
        ]);
    }

    protected function tearDown(): void
    {
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        parent::tearDown();
    }

    public function test_checkout_records_the_variation_and_product_unit_costs(): void
    {
        $extensions = app(ExtensionManager::class);
        foreach (['shipping-flat-rate', 'payment-cod'] as $name) {
            $extensions->install($name);
        }
        $extensions->bootEnabled();
        $ph = Country::create(['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true]);
        $customer = Customer::create(['store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => bcrypt('secret')]);
        $address = $customer->addresses()->create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1 Demo Street', 'country_id' => $ph->id,
            'state' => 'Metro Manila', 'city' => 'Manila', 'district' => 'Sampaloc', 'barangay' => 'Barangay 556',
            'postcode' => '1008', 'telephone' => '9170000000', 'is_default' => true,
        ]);
        $cart = Cart::create(['store_id' => 1, 'customer_id' => $customer->id]);
        $cart->items()->create(['product_id' => $this->plain->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 2]);
        $cart->items()->create(['product_id' => $this->varied->id, 'product_variant_id' => $this->red->id, 'name' => 'Demo Kettle', 'price' => 1000, 'quantity' => 1]);
        $rate = FlatShippingRate::create(['name' => 'Standard Delivery', 'cost' => 150, 'is_active' => true]);

        $this->actingAs($customer, 'customer')->from(route('checkout.index'))->post(route('checkout.place'), [
            'shipping_address_id' => $address->id, 'payment_method' => 'cod', 'shipping_method' => 'flat_rate_'.$rate->id,
        ]);

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame('300.0000', $order->products()->where('product_id', $this->plain->id)->sole()->unit_cost);
        $this->assertSame('620.0000', $order->products()->where('product_variant_id', $this->red->id)->sole()->unit_cost);

        // A later cost change does not move the line.
        $this->plain->update(['cost_amount' => '350']);
        $this->assertSame('300.0000', $order->products()->where('product_id', $this->plain->id)->sole()->unit_cost);
    }

    private function payload(array $items): array
    {
        $country = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId(['name' => 'Philippines', 'iso2' => 'PH', 'iso3' => 'PHL', 'is_active' => true]);

        return [
            'store_id' => 1, 'order_status_id' => $this->status->id,
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test',
            'shipping_first_name' => 'Maria', 'shipping_last_name' => 'Santos', 'shipping_address_1' => '1 Demo Street',
            'shipping_city' => 'Makati', 'shipping_country_id' => $country,
            'payment_method' => 'cod', 'shipping_method' => 'Flat Rate',
            'items' => $items,
        ];
    }

    public function test_an_admin_edit_keeps_each_lines_recorded_cost(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Maria Santos']));
        $this->post(route('admin.orders.store'), $this->payload([
            ['product_id' => $this->plain->id, 'name' => 'Demo Cable', 'quantity' => 1, 'price' => 500],
            ['product_id' => $this->varied->id, 'product_variant_id' => $this->red->id, 'name' => 'Demo Kettle', 'quantity' => 1, 'price' => 1000],
            ['name' => 'Gift wrap', 'quantity' => 1, 'price' => 50, 'is_custom' => '1'],
        ]))->assertSessionHasNoErrors();
        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(['300.0000', '620.0000', null], $order->products()->orderBy('id')->pluck('unit_cost')->all());

        // Costs change, and one older line has none recorded.
        $this->plain->update(['cost_amount' => '350']);
        $this->red->update(['cost_amount' => '700']);
        $order->products()->where('product_variant_id', $this->red->id)->update(['unit_cost' => null]);

        $this->put(route('admin.orders.update', $order), $this->payload([
            ['product_id' => $this->plain->id, 'name' => 'Demo Cable', 'quantity' => 3, 'price' => 500],
            ['product_id' => $this->varied->id, 'product_variant_id' => $this->red->id, 'name' => 'Demo Kettle', 'quantity' => 1, 'price' => 1000],
            ['product_id' => $this->plain->id, 'name' => 'Demo Cable', 'quantity' => 1, 'price' => 500],
            ['name' => 'Gift wrap', 'quantity' => 1, 'price' => 50, 'is_custom' => '1'],
        ]))->assertSessionHasNoErrors();

        // The stored line keeps its cost, the line with none stays without, an added line takes
        // the catalog's cost now, and a custom line has none.
        $this->assertSame(['300.0000', null, '350.0000', null], $order->products()->orderBy('id')->pluck('unit_cost')->all());
    }
}
