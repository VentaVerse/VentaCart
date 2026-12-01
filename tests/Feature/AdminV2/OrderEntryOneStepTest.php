<?php

namespace Tests\Feature\AdminV2;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Order entry is ONE page in the record shape: the order's own parts in the main column and
 * who and how at the side.
 *
 * A wizard was considered and rejected: this same view is the edit page, where stepping through
 * customer details to change one quantity is hostile, and stepwise saves would split one record
 * across several. Within the main column, nothing asks for something whose inputs sit below it:
 * the shipping method is quoted from the lines and the shipping address, so it comes after both.
 */
class OrderEntryOneStepTest extends TestCase
{
    use RefreshDatabase;

    private const MAIN = [
        'Lines',            // priced from the customer's group
        'Totals',           // the shipping charge and the coupon, under the lines they add to
        'Shipping address', // where it goes
        'Billing address',  // the same as shipping unless the order bills elsewhere
        'Shipping method',  // needs the lines AND the address
    ];

    private const SIDE = [
        'Customer',
        'Payment method',
        'Status',
        'Message',
    ];

    /**
     * The section titles in DOM order, read off the rendered headings rather than by searching
     * for each label: "Shipping" is a substring of several titles and many field names, so a
     * plain strpos finds the wrong occurrence and passes for the wrong reason.
     *
     * @return array{main: list<string>, side: list<string>}
     */
    private function sections(string $html): array
    {
        $this->assertSame(1, preg_match('~<div class="pform__main">(.*)<aside class="pform__side"[^>]*>(.*)</aside>~s', $html, $m),
            'The form has a main column and a side.');

        $titles = function (string $part): array {
            preg_match_all('~<h2 class="sheet__title" id="order-form-[a-z-]+-title">([^<]+)</h2>~', $part, $t);

            return array_map('trim', $t[1]);
        };

        return ['main' => $titles($m[1]), 'side' => $titles($m[2])];
    }

    private function assertShape(string $html): void
    {
        $sections = $this->sections($html);

        $this->assertSame(self::MAIN, $sections['main'], 'The main column is not in dependency order.');
        $this->assertSame(self::SIDE, $sections['side'], 'The side cards are not in the agreed order.');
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
}
