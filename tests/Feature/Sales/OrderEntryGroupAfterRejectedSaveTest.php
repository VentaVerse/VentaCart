<?php

namespace Tests\Feature\Sales;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A rejected save must come back with the customer's group.
 *
 * The group is not a form field: the page learns it when a customer is picked.
 * After a failed validation Laravel redirects back with the old input only, so
 * a page that does not look the group up again asks for shipping and payment
 * methods as a guest would, and a Reseller's restrictions silently vanish.
 */
class OrderEntryGroupAfterRejectedSaveTest extends TestCase
{
    use RefreshDatabase;

    private function reseller(string $email = 'reseller@example.com'): Customer
    {
        $group = CustomerGroup::create(['store_id' => 1, 'name' => 'Resellers']);

        return Customer::create([
            'store_id' => 1, 'first_name' => 'Rhea', 'last_name' => 'Cruz',
            'email' => $email, 'password' => bcrypt('x'),
            'customer_group_id' => $group->id,
        ]);
    }

    public function test_the_create_page_keeps_the_picked_customers_group_after_a_rejected_save(): void
    {
        $customer = $this->reseller();

        $html = $this->actingAs(User::factory()->create())
            ->withSession(['_old_input' => ['customer_id' => (string) $customer->id]])
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertSame($customer->customer_group_id, $this->customerData($html)['groupId']);
        $this->assertSame('Resellers', $this->customerData($html)['groupName']);
    }

    public function test_a_fresh_create_page_has_no_group(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.create'))
            ->assertOk()
            ->getContent();

        $this->assertNull($this->customerData($html)['groupId']);
    }

    public function test_the_edit_page_follows_the_customer_picked_before_the_rejected_save(): void
    {
        $reseller = $this->reseller();
        $other = Customer::create([
            'store_id' => 1, 'first_name' => 'Jo', 'last_name' => 'Santos',
            'email' => 'jo@example.com', 'password' => bcrypt('x'),
        ]);
        $order = Order::create([
            'store_id' => 1, 'customer_id' => $other->id,
            'first_name' => 'Jo', 'last_name' => 'Santos', 'email' => 'jo@example.com',
            'subtotal' => 0, 'total' => 0,
        ]);

        $html = $this->actingAs(User::factory()->create())
            ->withSession(['_old_input' => ['customer_id' => (string) $reseller->id]])
            ->get(route('admin.orders.edit', $order))
            ->assertOk()
            ->getContent();

        $this->assertSame($reseller->customer_group_id, $this->customerData($html)['groupId']);
        $this->assertSame('Resellers', $this->customerData($html)['groupName']);
    }

    /** The customer the order form starts from, as its page-data block hands it to the page script. */
    private function customerData(string $html): array
    {
        $this->assertSame(1, preg_match('~<script type="application/json" id="order-form-data">(.*?)</script>~s', $html, $m));

        return json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['customer'];
    }
}
