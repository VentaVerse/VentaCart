<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An order line saved in the admin records the rule it was priced by (the regular price, the
 * source and the rule's id) only when the typed price is exactly what the resolver charges the
 * order's customer group. A price the merchant typed by hand records nothing.
 */
class OrderLinePriceSourceTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $reseller;

    private Customer $customer;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(CustomerGroup::DEFAULT_ID_CACHE_KEY);

        CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $this->reseller = CustomerGroup::create(['store_id' => 1, 'name' => 'Reseller']);
        $this->customer = Customer::create([
            'store_id' => 1, 'customer_group_id' => $this->reseller->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret-password'),
        ]);
        $this->product = Product::create([
            'store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true,
        ]);
    }

    private function store(array $line): Order
    {
        $status = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'deducts_stock' => false, 'sort_order' => 1]);
        $country = DB::table('countries')->value('id') ?? DB::table('countries')->insertGetId(['name' => 'Philippines', 'iso2' => 'PH', 'iso3' => 'PHL', 'is_active' => true]);

        $this->actingAs(User::factory()->create(['name' => 'Maria Santos']))
            ->post(route('admin.orders.store'), [
                'store_id' => 1, 'customer_id' => $this->customer->id, 'order_status_id' => $status->id,
                'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
                'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz', 'shipping_address_1' => '1 Demo Street',
                'shipping_city' => 'Makati', 'shipping_country_id' => $country,
                'payment_method' => 'cod', 'shipping_method' => 'Flat Rate',
                'items' => [$line + ['name' => 'Demo Widget', 'quantity' => 1, 'product_variant_id' => null]],
            ])
            ->assertSessionHasNoErrors();

        return Order::latest('id')->firstOrFail();
    }

    public function test_a_line_at_the_resolvers_price_records_its_rule(): void
    {
        $discount = ProductDiscount::create(['product_id' => $this->product->id, 'customer_group_id' => $this->reseller->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 80]);

        $line = $this->store(['product_id' => $this->product->id, 'price' => 80])->products()->sole();

        $this->assertSame('100.00', $line->regular_price);
        $this->assertSame('discount', $line->price_source);
        $this->assertSame($discount->id, $line->price_rule_id);
    }

    public function test_a_variations_own_special_is_recorded_for_its_line(): void
    {
        $variant = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 120, 'quantity' => 5, 'is_active' => true]);
        $special = ProductSpecial::create(['product_id' => $this->product->id, 'variation_id' => $variant->id, 'price_type' => 'fixed', 'value' => 90, 'ends_at' => now()->addWeek()]);

        $line = $this->store(['product_id' => $this->product->id, 'product_variant_id' => $variant->id, 'price' => 90])->products()->sole();

        $this->assertSame('120.00', $line->regular_price);
        $this->assertSame('special', $line->price_source);
        $this->assertSame($special->id, $line->price_rule_id);
    }

    public function test_a_line_at_the_regular_price_records_no_source(): void
    {
        $line = $this->store(['product_id' => $this->product->id, 'price' => 100])->products()->sole();

        $this->assertSame('100.00', $line->regular_price);
        $this->assertNull($line->price_source);
        $this->assertNull($line->price_rule_id);
    }

    public function test_a_hand_typed_price_records_nothing(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'customer_group_id' => $this->reseller->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 80]);

        $line = $this->store(['product_id' => $this->product->id, 'price' => 75])->products()->sole();

        $this->assertNull($line->regular_price);
        $this->assertNull($line->price_source);
        $this->assertNull($line->price_rule_id);
    }
}
