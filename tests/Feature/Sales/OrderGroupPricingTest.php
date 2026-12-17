<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderGroupPricingTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseller_discount_prices_order_line(): void
    {
        $group = CustomerGroup::create(['store_id' => 1, 'name' => 'Resellers']);
        $product = Product::create([
            'store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true,
        ]);
        ProductDiscount::create([
            'product_id' => $product->id, 'customer_group_id' => $group->id,
            'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 80,
        ]);

        $admin = User::factory()->create();

        $reseller = $this->actingAs($admin)->getJson(route('admin.orders.search-products', [
            'q' => 'Demo Widget', 'store_id' => 1, 'customer_group_id' => $group->id,
        ]))->assertOk()->json(0);

        $this->assertEquals(80, $reseller['group_price']);
        $this->assertSame('sale', $reseller['group_price_mode']);
        $this->assertEquals(100, $reseller['base_price']);

        $guest = $this->actingAs($admin)->getJson(route('admin.orders.search-products', [
            'q' => 'Demo Widget', 'store_id' => 1,
        ]))->assertOk()->json(0);

        $this->assertEquals(100, $guest['group_price']);
        $this->assertSame('regular', $guest['group_price_mode']);
    }

    public function test_order_edit_for_a_customer_with_no_group_uses_the_default_groups_discount(): void
    {
        $default = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $product = Product::create([
            'store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true,
        ]);
        ProductDiscount::create([
            'product_id' => $product->id, 'customer_group_id' => $default->id,
            'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 90,
        ]);
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'password' => bcrypt('secret-password'), 'customer_group_id' => null,
        ]);
        $order = Order::create([
            'store_id' => 1, 'customer_id' => $customer->id,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com',
            'subtotal' => 100, 'total' => 100,
        ]);
        OrderProduct::create([
            'order_id' => $order->id, 'product_id' => $product->id, 'name' => 'Demo Widget', 'sku' => 'DEMO-001',
            'price' => 100, 'quantity' => 1, 'total' => 100,
        ]);

        $items = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.edit', $order))
            ->assertOk()
            ->viewData('existingItems');

        $this->assertCount(1, $items);
        $this->assertEquals(90, $items[0]['group_price']);
        $this->assertSame('sale', $items[0]['group_price_mode']);
        $this->assertEquals(100, $items[0]['base_price']);
    }

    public function test_lines_are_priced_at_their_quantity_for_the_group(): void
    {
        $default = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $resellers = CustomerGroup::create(['store_id' => 1, 'name' => 'Resellers']);
        $product = Product::create([
            'store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true,
        ]);
        $large = ProductVariant::create(['product_id' => $product->id, 'name' => 'Large', 'sku' => 'DEMO-001-L', 'price' => 150, 'is_active' => true]);
        ProductDiscount::create(['product_id' => $product->id, 'customer_group_id' => $default->id, 'min_quantity' => 5, 'price_type' => 'percent', 'value' => 10]);
        ProductDiscount::create(['product_id' => $product->id, 'customer_group_id' => $resellers->id, 'min_quantity' => 5, 'price_type' => 'percent', 'value' => 20]);

        $ask = fn (?int $group) => $this->actingAs(User::factory()->create())->postJson(route('admin.orders.line-prices'), [
            'customer_group_id' => $group,
            'items' => [
                ['product_id' => $product->id, 'product_variant_id' => null, 'quantity' => 4],
                ['product_id' => $product->id, 'product_variant_id' => null, 'quantity' => 5],
                ['product_id' => $product->id, 'product_variant_id' => $large->id, 'quantity' => 5],
            ],
        ])->assertOk()->json('prices');

        $this->assertEquals([100, 90, 135], array_column($ask(null), 'price'), 'No group prices as the default group.');

        $prices = $ask($resellers->id);
        $this->assertEquals([100, 80, 120], array_column($prices, 'price'));
        $this->assertEquals([100, 100, 150], array_column($prices, 'base_price'));
        $this->assertSame(['regular', 'sale', 'sale'], array_column($prices, 'group_price_mode'));
    }

    public function test_a_line_the_catalog_no_longer_has_gets_no_price(): void
    {
        $product = Product::create([
            'store_id' => 1, 'name' => 'Demo Widget', 'slug' => 'demo-widget', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true,
        ]);
        $other = Product::create([
            'store_id' => 1, 'name' => 'Demo Gadget', 'slug' => 'demo-gadget', 'sku' => 'DEMO-002', 'price' => 70, 'is_active' => true,
        ]);
        $variant = ProductVariant::create(['product_id' => $other->id, 'name' => 'Large', 'sku' => 'DEMO-002-L', 'price' => 75, 'is_active' => true]);

        $prices = $this->actingAs(User::factory()->create())->postJson(route('admin.orders.line-prices'), [
            'items' => [
                ['product_id' => 999999, 'product_variant_id' => null, 'quantity' => 1],
                ['product_id' => $product->id, 'product_variant_id' => $variant->id, 'quantity' => 1],
                ['product_id' => $product->id, 'product_variant_id' => null, 'quantity' => 1],
            ],
        ])->assertOk()->json('prices');

        $this->assertNull($prices[0]);
        $this->assertNull($prices[1], 'A Variation of another product is not this line.');
        $this->assertEquals(100, $prices[2]['price']);
    }

    public function test_line_prices_need_a_quantity_and_an_admin(): void
    {
        $this->postJson(route('admin.orders.line-prices'), ['items' => []])->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->postJson(route('admin.orders.line-prices'), ['items' => [['product_id' => 1, 'quantity' => 0]]])
            ->assertJsonValidationErrors('items.0.quantity');
    }
}
