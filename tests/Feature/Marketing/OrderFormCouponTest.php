<?php

namespace Tests\Feature\Marketing;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\Coupons\Models\Coupon;
use Extensions\Coupons\Models\CouponRestriction;
use Extensions\Coupons\Models\CouponUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The order form's coupon check: it judges the coupon on the order's own lines, and an order
 * that already used the coupon does not count against itself when it is edited.
 */
class OrderFormCouponTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('coupons');
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    private function coupon(array $extra = []): Coupon
    {
        return Coupon::create(array_merge([
            'code' => 'SAVE10', 'name' => 'Demo coupon', 'type' => 'percent', 'discount_value' => 10,
            'customer_eligibility' => 'all', 'is_active' => true,
        ], $extra));
    }

    private function product(string $sku): Product
    {
        return Product::create([
            'store_id' => $this->store->id, 'name' => $sku, 'slug' => strtolower($sku), 'sku' => $sku,
            'price' => 100, 'quantity' => 10,
        ]);
    }

    private function order(Customer $customer, ?string $coupon = null): Order
    {
        return Order::create([
            'store_id' => $this->store->id, 'customer_id' => $customer->id, 'coupon_code' => $coupon,
            'order_status_id' => OrderStatus::firstOrCreate(['store_id' => $this->store->id, 'name' => 'Pending'])->id,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
            'subtotal' => 1000, 'total' => 1000,
        ]);
    }

    public function test_a_coupon_limited_to_a_product_counts_only_its_lines(): void
    {
        $on = $this->product('DEMO-001');
        $off = $this->product('DEMO-002');
        $coupon = $this->coupon();
        CouponRestriction::create(['coupon_id' => $coupon->id, 'restriction_type' => 'product', 'restriction_id' => $on->id]);

        $this->postJson(route('admin.orders.validate-coupon'), ['code' => 'SAVE10', 'subtotal' => 2500, 'items' => [
            ['product_id' => $on->id, 'price' => 1000, 'quantity' => 2],
            ['product_id' => $off->id, 'price' => 400, 'quantity' => 1],
            ['product_id' => '', 'price' => 100, 'quantity' => 1],
        ]])->assertOk()->assertJson(['success' => true, 'discount' => 200]);

        $this->postJson(route('admin.orders.validate-coupon'), ['code' => 'SAVE10', 'subtotal' => 400, 'items' => [
            ['product_id' => $off->id, 'price' => 400, 'quantity' => 1],
        ]])->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_an_order_that_used_the_coupon_does_not_count_against_itself(): void
    {
        $customer = Customer::create([
            'store_id' => $this->store->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => 'password',
        ]);
        $coupon = $this->coupon(['usage_limit' => 1, 'usage_per_customer' => 1]);
        $coupon->forceFill(['times_used' => 1])->save();
        $order = $this->order($customer, 'SAVE10');
        $other = $this->order($customer);
        CouponUsage::create(['coupon_id' => $coupon->id, 'customer_id' => $customer->id, 'order_id' => $order->id, 'discount_amount' => 100]);

        $check = fn (?int $orderId) => $this->postJson(route('admin.orders.validate-coupon'), [
            'code' => 'SAVE10', 'subtotal' => 2000, 'customer_id' => $customer->id, 'order_id' => $orderId,
        ]);

        $check($order->id)->assertOk()->assertJson(['discount' => 200]);
        $check($other->id)->assertStatus(422);
        $check(null)->assertStatus(422);

        // Another order of the same customer used it as well, so the customer's limit is reached.
        $coupon->forceFill(['usage_limit' => null, 'times_used' => 2])->save();
        CouponUsage::create(['coupon_id' => $coupon->id, 'customer_id' => $customer->id, 'order_id' => $other->id, 'discount_amount' => 100]);
        $check($order->id)->assertStatus(422);
    }
}
