<?php

namespace Tests\Feature\AdminV2;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order entry is ONE page, one column read from top to bottom: who, where, what they buy, then how
 * it ships and is paid.
 *
 * A wizard was considered and rejected: this same view is the edit page, where stepping through
 * customer details to change one quantity is hostile, and stepwise saves would split one record
 * across several. The customer comes before the lines, which their group prices; the shipping
 * method is quoted from the lines and the address, so it follows both.
 */
class OrderEntryOneStepTest extends TestCase
{
    use RefreshDatabase;

    private const SECTIONS = [
        'Customer',
        'Shipping address',
        'Billing address',     // the same as shipping unless the order bills elsewhere
        'Products',            // priced from the customer's group
        'Shipping and totals', // the method quoted from the address and the lines, and the coupon
        'Payment and status',  // the payment methods the shipping method allows
    ];

    /**
     * The section titles in DOM order, read off the rendered headings rather than by searching
     * for each label: "Shipping" is a substring of several titles and many field names, so a
     * plain strpos finds the wrong occurrence and passes for the wrong reason.
     */
    private function assertShape(string $html): void
    {
        preg_match_all('~<h2 class="sheet__title" id="order-form-[a-z-]+-title">([^<]+)</h2>~', $html, $t);

        $this->assertSame(self::SECTIONS, array_map('trim', $t[1]), 'The cards are not in the agreed order.');
        $this->assertStringNotContainsString('pform__side', $html, 'The form has no side column.');
    }

    public function test_the_create_page_is_one_step_in_the_agreed_shape(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertShape($html);
        $this->assertStringContainsString('<h1 class="phead__title">New order</h1>', $html);
    }

    public function test_the_create_page_has_no_tabs_left(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('role="tablist"', $html);
        $this->assertStringNotContainsString("tab === 'products'", $html);
        $this->assertStringNotContainsString('Details tab', $html);
    }

    public function test_the_edit_page_renders_the_same_one_step_page(): void
    {
        $status = OrderStatus::create(['store_id' => 1, 'name' => 'Processing', 'sort_order' => 2]);
        $order = Order::create([
            'store_id'            => 1,
            'order_status_id'     => $status->id,
            'first_name'          => 'Juan',
            'last_name'           => 'Dela Cruz',
            'email'               => 'juan@example.test',
            'phone'               => '09171234567',
            'shipping_first_name' => 'Juan',
            'shipping_last_name'  => 'Dela Cruz',
            'shipping_address_1'  => '123 Demo St',
            'shipping_city'       => 'Cebu City',
            'shipping_postcode'   => '6000',
            'subtotal'            => 1000,
            'total'               => 1000,
        ]);

        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.edit', $order))
            ->assertOk()
            ->getContent();

        $this->assertShape($html);
        $this->assertStringContainsString('<h1 class="phead__title">Edit order #' . $order->id . '</h1>', $html);
        $this->assertStringNotContainsString('role="tablist"', $html);
    }

    public function test_the_figures_follow_the_shipping_charge_that_feeds_them(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-preview', $html);
        $this->assertStringNotContainsString('Order total', $html);
        $this->assertGreaterThan(
            strpos($html, 'name="shipping_cost"'),
            strpos($html, 'data-preview'),
            'The figures render before the shipping charge that feeds them.'
        );
    }

    public function test_the_shipping_control_explains_itself_with_an_empty_basket(): void
    {
        // An empty select that says nothing reads as a broken dropdown rather than a control
        // waiting on its inputs.
        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Quoted once the order has products.', $html);
    }

    private function importedOrder(array $with = []): Order
    {
        $status = OrderStatus::create(['store_id' => 1, 'name' => 'Processing', 'sort_order' => 2]);

        return Order::create($with + [
            'store_id' => 1, 'order_status_id' => $status->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
            'payment_method' => 'old_gateway', 'payment_method_title' => 'Old Gateway', 'shipping_method' => 'Old Courier', 'subtotal' => 0, 'total' => 0,
        ]);
    }

    private function pageData(string $html): array
    {
        preg_match('~<script type="application/json" id="order-form-data">(.*?)</script>~s', $html, $m);

        return json_decode($m[1], true);
    }

    public function test_an_order_with_no_customer_says_so_and_names_its_own_payment_method(): void
    {
        $this->actingAs(User::factory()->create());
        $data = $this->pageData($this->get(route('admin.orders.edit', $this->importedOrder()))->assertOk()->getContent());
        $this->assertTrue($data['noCustomer']);
        $this->assertSame('old_gateway', $data['initialPaymentMethod']);
        $this->assertSame('Old Gateway', $data['paymentTitle']);

        $this->assertFalse($this->pageData($this->get(route('admin.orders.create'))->getContent())['noCustomer']);
    }

    public function test_saving_an_order_keeps_the_name_of_a_payment_method_no_longer_offered(): void
    {
        $order = $this->importedOrder();
        $save = fn (string $method) => $this->actingAs(User::factory()->create())->put(route('admin.orders.update', $order), [
            'store_id' => 1, 'order_status_id' => $order->order_status_id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'payment_method' => $method, 'shipping_method' => 'Old Courier',
        ])->assertSessionHasNoErrors();

        $save('old_gateway');
        $this->assertSame('Old Gateway', $order->fresh()->payment_method_title);
        $this->assertNull($order->fresh()->customer_id);

        $save('Paid in store');
        $this->assertSame('Paid in store', $order->fresh()->payment_method_title);
    }
}
