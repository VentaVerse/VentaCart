<?php

namespace Tests\Feature\Storefront;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\PaymentMethodRestriction;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Services\CheckoutService;
use App\Services\ExtensionManager;
use App\Services\OrderTotals\OrderTotals;
use App\Services\PaymentManager;
use App\Services\Shipping\ShippingQuoteService;
use Extensions\Coupons\Models\Coupon;
use Extensions\ShippingFlatRate\Models\FlatShippingRate;
use Extensions\ShippingFree\Models\FreeShippingRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Place order orders the ticked lines and nothing else. An unticked line is
 * never charged and never removed; a ticked line is never dropped from the
 * order without the shopper being told; and a repeated submit still makes
 * one order.
 */
class CheckoutChosenLinesTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private CustomerAddress $address;

    private Product $cable;

    private Product $adapter;

    private Cart $cart;

    private CartItem $chosen;

    private CartItem $leftOut;

    private FlatShippingRate $standard;

    private OrderStatus $paid;

    protected function setUp(): void
    {
        parent::setUp();
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        Mail::fake();
        Cache::forget('default_customer_group_id');

        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1, 'is_default' => true]);
        $this->paid = OrderStatus::create(['store_id' => 1, 'name' => 'Processing', 'sort_order' => 2]);

        $extensions = app(ExtensionManager::class);
        foreach (['shipping-flat-rate', 'shipping-free', 'payment-cod', 'payment-hitpay', 'coupons'] as $name) {
            $extensions->install($name);
        }
        $extensions->bootEnabled();

        Setting::create(['group' => 'payment', 'key' => 'hitpay_mode', 'value' => 'sandbox']);
        Setting::create(['group' => 'payment', 'key' => 'hitpay_sandbox_api_key', 'value' => Crypt::encryptString('k')]);
        Setting::create(['group' => 'payment', 'key' => 'hitpay_sandbox_salt', 'value' => Crypt::encryptString('test-salt')]);
        Setting::create(['group' => 'payment', 'key' => 'hitpay_success_status_id', 'value' => (string) $this->paid->id]);

        $ph = Country::create(['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true]);

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $this->address = $this->customer->addresses()->create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1 Demo Street',
            'country_id' => $ph->id, 'state' => 'Metro Manila', 'city' => 'Manila',
            'district' => 'Sampaloc', 'barangay' => 'Barangay 556', 'postcode' => '1008', 'telephone' => '9170000000',
            'is_default' => true,
        ]);

        $this->cable = Product::create([
            'store_id' => 1, 'name' => 'Demo Cable', 'slug' => 'demo-cable', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'weight' => 1, 'is_active' => true, 'track_stock' => true,
        ]);
        $this->adapter = Product::create([
            'store_id' => 1, 'name' => 'Demo Adapter', 'slug' => 'demo-adapter', 'sku' => 'DEMO-002',
            'price' => 200, 'quantity' => 20, 'weight' => 1, 'is_active' => true, 'track_stock' => true,
        ]);

        $this->cart = Cart::create(['store_id' => 1, 'customer_id' => $this->customer->id]);
        $this->chosen = $this->cart->items()->create([
            'product_id' => $this->cable->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 2,
        ]);
        $this->leftOut = $this->cart->items()->create([
            'product_id' => $this->adapter->id, 'name' => 'Demo Adapter', 'price' => 200, 'quantity' => 1, 'is_selected' => false,
        ]);

        $this->standard = FlatShippingRate::create(['name' => 'Standard Delivery', 'cost' => 150, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        ShippingQuoteService::reset();
        PaymentManager::reset();
        OrderTotals::reset();
        parent::tearDown();
    }

    private function place(array $overrides = [])
    {
        return $this->actingAs($this->customer, 'customer')
            ->from(route('checkout.index'))
            ->post(route('checkout.place'), array_merge([
                'shipping_address_id' => $this->address->id,
                'payment_method' => 'cod',
                'shipping_method' => 'flat_rate_' . $this->standard->id,
            ], $overrides));
    }

    /** HitPay opens a page per payment request, and reports each as paid when asked. */
    private function hitpayPays(): void
    {
        $count = 0;
        Http::fake(function ($request) use (&$count) {
            if ($request->method() === 'POST' && str_ends_with($request->url(), '/payment-requests')) {
                $count++;

                return Http::response(['id' => 'pr_' . $count, 'url' => 'https://pay.example.test/pr_' . $count], 201);
            }
            if (preg_match('#/payment-requests/(pr_\d+)$#', $request->url(), $m)) {
                $order = Order::where('payment_reference', $m[1])->first();

                return Http::response([
                    'id' => $m[1], 'status' => 'completed', 'reference_number' => (string) $order?->id,
                    'amount' => number_format((float) $order?->total, 2, '.', ','),
                    'payments' => [['id' => 'p_ok', 'status' => 'succeeded', 'fees' => '1.00']],
                ], 200);
            }

            return Http::response([], 404);
        });
    }

    private function comeBack(Order $order, string $status = 'completed')
    {
        return $this->actingAs($this->customer, 'customer')
            ->get(route('checkout.hitpay.return', ['reference' => $order->payment_reference, 'status' => $status]));
    }

    private function webhook(Order $order)
    {
        $data = [
            'reference_number' => (string) $order->id,
            'payment_request_id' => (string) $order->payment_reference,
            'status' => 'completed',
            'amount' => number_format((float) $order->total, 2, '.', ''),
        ];
        $source = [];
        foreach ($data as $key => $val) {
            $source[$key] = "{$key}{$val}";
        }
        ksort($source);
        $data['hmac'] = hash_hmac('sha256', implode('', array_values($source)), 'test-salt');

        return $this->post(route('hitpay.webhook'), $data);
    }

    private function placeWithHitPay(): Order
    {
        $this->hitpayPays();
        $this->place(['payment_method' => 'hitpay'])->assertSessionHasNoErrors()->assertRedirect('https://pay.example.test/pr_1');

        return Order::sole();
    }

    // -----------------------------------------------------------------
    // An immediate payment
    // -----------------------------------------------------------------

    public function test_place_order_orders_only_the_ticked_lines(): void
    {
        $this->place()->assertSessionHasNoErrors()->assertRedirect(route('checkout.confirmation', Order::sole()));

        $order = Order::sole();
        $this->assertSame(1000.0, (float) $order->subtotal);
        $this->assertSame(1150.0, (float) $order->total);
        $this->assertSame(['Demo Cable'], $order->products()->pluck('name')->all());

        $this->assertNull(CartItem::find($this->chosen->id), 'The bought line leaves the cart.');
        $left = CartItem::find($this->leftOut->id);
        $this->assertNotNull($left, 'The unticked line stays.');
        $this->assertFalse($left->is_selected);
        $this->assertNull($left->placed_order_id);
    }

    public function test_a_repeated_submit_with_lines_left_behind_is_sent_to_the_order_it_made(): void
    {
        $this->place()->assertSessionHasNoErrors();
        $order = Order::sole();

        $this->place()->assertSessionHasNoErrors()->assertRedirect(route('checkout.confirmation', $order));

        $this->assertSame(1, Order::count(), 'One submit, one order.');
        $this->assertNotNull(CartItem::find($this->leftOut->id));
    }

    public function test_a_repeat_reaching_the_service_is_answered_with_the_first_order(): void
    {
        $place = fn () => app(CheckoutService::class)->placeOrder(
            customer: $this->customer, shippingAddress: $this->address, billingAddress: null,
            paymentMethodKey: 'cod', shippingMethodKey: 'flat_rate_' . $this->standard->id, cart: Cart::find($this->cart->id),
        );

        $first = $place();
        $second = $place();

        $this->assertFalse($first['duplicate']);
        $this->assertTrue($second['duplicate']);
        $this->assertSame($first['order']->id, $second['order']->id);
        $this->assertSame(1, Order::count());
    }

    public function test_ticking_another_line_after_an_order_places_a_new_one(): void
    {
        $this->place()->assertSessionHasNoErrors();
        $this->leftOut->update(['is_selected' => true]);

        $this->place()->assertSessionHasNoErrors();

        $this->assertSame(2, Order::count());
        $this->assertSame(['Demo Adapter'], Order::latest('id')->first()->products()->pluck('name')->all());
        $this->assertSame(0, $this->cart->items()->count());
    }

    public function test_nothing_ticked_sends_the_shopper_back_to_choose(): void
    {
        $this->chosen->update(['is_selected' => false]);

        $this->place()->assertRedirect(route('cart.index'))->assertSessionHas('error', 'Choose the items you want to order.');

        $this->assertSame(0, Order::count());
        $this->assertSame(2, $this->cart->items()->count());
    }

    // -----------------------------------------------------------------
    // A line that changed between the page and the submit
    // -----------------------------------------------------------------

    public function test_a_ticked_line_switched_off_since_the_page_refuses_the_order_by_name(): void
    {
        $this->cable->update(['is_active' => false]);

        $this->place()->assertSessionHasErrors(['checkout' => 'These items are no longer available: Demo Cable. They are still in your cart, unticked. Please check your order again.']);

        $this->assertSame(0, Order::count(), 'Never order less than the page showed.');
        $this->assertFalse($this->chosen->fresh()->is_selected);
        $this->assertNotNull($this->chosen->fresh(), 'The line stays in the cart.');
    }

    public function test_a_ticked_line_gone_short_since_the_page_refuses_the_order_by_name(): void
    {
        $this->cable->update(['quantity' => 1]);

        $this->place()->assertSessionHasErrors('checkout');

        $this->assertStringContainsString('Demo Cable', session('errors')->first('checkout'));
        $this->assertSame(0, Order::count());
        $this->assertFalse($this->chosen->fresh()->is_selected);
        $this->assertSame(2, (int) $this->chosen->fresh()->quantity);
    }

    public function test_an_unticked_line_that_cannot_be_bought_does_not_stop_the_order(): void
    {
        $this->adapter->update(['quantity' => 0]);

        $this->place()->assertSessionHasNoErrors();

        $this->assertSame(1, Order::count());
        $this->assertNotNull(CartItem::find($this->leftOut->id));
    }

    public function test_the_checkout_page_shows_the_chosen_lines_and_unticks_what_cannot_be_bought(): void
    {
        $this->leftOut->update(['is_selected' => true]);
        $this->cable->update(['quantity' => 0]);

        $page = $this->actingAs($this->customer, 'customer')->get(route('checkout.index'))->assertOk();

        $this->assertSame([$this->leftOut->id], $page->viewData('items')->pluck('id')->all());
        $this->assertSame(200.0, (float) $page->viewData('subtotal'));
        $this->assertFalse($this->chosen->fresh()->is_selected, 'Settled: the shopper now sees a page without it.');
    }

    public function test_the_checkout_page_with_nothing_chosen_goes_back_to_the_cart(): void
    {
        $this->cable->update(['quantity' => 0]);

        $this->actingAs($this->customer, 'customer')->get(route('checkout.index'))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHas('error', 'Choose the items you want to order.');
    }

    // -----------------------------------------------------------------
    // A payment page (HitPay)
    // -----------------------------------------------------------------

    public function test_a_paid_return_removes_only_the_lines_the_order_bought(): void
    {
        $order = $this->placeWithHitPay();
        $this->assertSame($order->id, (int) $this->chosen->fresh()->placed_order_id);
        $this->assertNull($this->leftOut->fresh()->placed_order_id);

        // Added in another tab while paying.
        $bag = Product::create(['store_id' => 1, 'name' => 'Demo Bag', 'slug' => 'demo-bag', 'sku' => 'DEMO-003', 'price' => 300, 'quantity' => 5, 'is_active' => true]);
        $during = $this->cart->items()->create(['product_id' => $bag->id, 'name' => 'Demo Bag', 'price' => 300, 'quantity' => 1]);

        $this->comeBack($order)->assertRedirect(route('checkout.confirmation', $order));

        $this->assertSame($this->paid->id, (int) $order->fresh()->order_status_id);
        $this->assertNull(CartItem::find($this->chosen->id));
        $this->assertNotNull(CartItem::find($this->leftOut->id));
        $this->assertNotNull(CartItem::find($during->id), 'A line added during payment stays.');
    }

    public function test_the_webhook_then_the_return_remove_only_the_bought_lines(): void
    {
        $order = $this->placeWithHitPay();

        $this->webhook($order)->assertOk();
        $this->assertNull(CartItem::find($this->chosen->id));
        $this->assertNotNull(CartItem::find($this->leftOut->id));

        $this->comeBack($order)->assertRedirect(route('checkout.confirmation', $order));
        $this->assertNotNull(CartItem::find($this->leftOut->id));
        $this->assertSame(1, $this->cart->items()->count());
    }

    public function test_the_return_then_the_webhook_remove_only_the_bought_lines(): void
    {
        $order = $this->placeWithHitPay();

        $this->comeBack($order);
        $this->webhook($order)->assertOk();

        $this->assertNull(CartItem::find($this->chosen->id));
        $this->assertNotNull(CartItem::find($this->leftOut->id));
        $this->assertSame($this->paid->id, (int) $order->fresh()->order_status_id);
    }

    public function test_a_repeated_submit_while_paying_goes_back_to_the_same_payment_page(): void
    {
        $order = $this->placeWithHitPay();

        $this->place(['payment_method' => 'hitpay'])->assertRedirect('https://pay.example.test/pr_1');

        $this->assertSame(1, Order::count());
        $this->assertSame($order->id, (int) $this->chosen->fresh()->placed_order_id);
    }

    public function test_a_cancelled_payment_lets_go_of_the_lines(): void
    {
        $order = $this->placeWithHitPay();

        $this->comeBack($order, 'canceled')->assertRedirect(route('checkout.index'));

        $line = $this->chosen->fresh();
        $this->assertNotNull($line);
        $this->assertNull($line->placed_order_id);
        $this->assertTrue($line->is_selected);
    }

    // -----------------------------------------------------------------
    // Money rules work on the chosen lines
    // -----------------------------------------------------------------

    public function test_a_coupon_minimum_counts_only_the_chosen_lines(): void
    {
        $this->leftOut->update(['quantity' => 5]);
        Coupon::create([
            'code' => 'SAVE10', 'name' => 'Demo coupon', 'type' => 'percent', 'discount_value' => 10,
            'min_order_total' => 1100, 'customer_eligibility' => 'all', 'is_active' => true,
        ]);

        $this->actingAs($this->customer, 'customer')
            ->postJson(route('checkout.coupon.apply'), ['code' => 'SAVE10'])
            ->assertStatus(422);

        $this->leftOut->update(['is_selected' => true]);

        $this->actingAs($this->customer, 'customer')
            ->postJson(route('checkout.coupon.apply'), ['code' => 'SAVE10'])
            ->assertOk()
            ->assertJson(['success' => true, 'discount' => 200]);
    }

    public function test_a_coupon_discounts_only_the_lines_ordered(): void
    {
        Coupon::create([
            'code' => 'SAVE10', 'name' => 'Demo coupon', 'type' => 'percent', 'discount_value' => 10,
            'customer_eligibility' => 'all', 'is_active' => true,
        ]);
        $this->cart->update(['coupon_code' => 'SAVE10']);

        $this->place()->assertSessionHasNoErrors();

        $order = Order::sole();
        $this->assertSame(100.0, (float) $order->coupon_discount);
        $this->assertSame(1050.0, (float) $order->total);
    }

    public function test_free_shipping_counts_only_the_chosen_lines(): void
    {
        $this->leftOut->update(['quantity' => 5]);
        FreeShippingRule::create(['name' => 'Free for three', 'min_quantity' => 3, 'is_active' => true]);

        $rates = fn () => collect($this->actingAs($this->customer, 'customer')
            ->postJson(route('checkout.shipping-rates'), ['address_id' => $this->address->id])
            ->assertOk()
            ->json('methods'))->pluck('key')->filter(fn ($key) => str_starts_with((string) $key, 'free'))->values()->all();

        $this->assertSame([], $rates(), 'Two chosen items do not qualify, whatever is left unticked.');

        $this->leftOut->update(['is_selected' => true]);
        $this->assertNotSame([], $rates());
    }

    public function test_payment_rules_judge_only_the_chosen_lines(): void
    {
        $this->leftOut->update(['quantity' => 5]);
        PaymentMethodRestriction::create(['payment_method' => 'cod', 'min_total' => 1100, 'is_active' => true]);

        $this->place()->assertSessionHasErrors(['checkout' => 'Selected payment method is not available for this order.']);
        $this->assertSame(0, Order::count());

        $this->leftOut->update(['is_selected' => true]);
        $this->place()->assertSessionHasNoErrors();
        $this->assertSame(2000.0, (float) Order::sole()->subtotal);
    }

    // -----------------------------------------------------------------
    // A theme that knows nothing of ticking
    // -----------------------------------------------------------------

    public function test_lines_added_the_usual_way_are_all_ordered(): void
    {
        $this->cart->items()->delete();

        $this->actingAs($this->customer, 'customer')->postJson(route('cart.add'), ['product_id' => $this->cable->id, 'quantity' => 1])->assertOk();
        $this->actingAs($this->customer, 'customer')->postJson(route('cart.add'), ['product_id' => $this->adapter->id, 'quantity' => 2])->assertOk();

        $this->place()->assertSessionHasNoErrors();

        $this->assertSame(900.0, (float) Order::sole()->subtotal);
        $this->assertSame(0, $this->cart->items()->count());
    }
}
