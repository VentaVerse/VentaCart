<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An order records the customer group its customer was in when it was
 * placed, beside the group's name.
 */
class OrderGroupIdTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private CustomerGroup $resellers;

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = Store::query()->orderBy('id')->firstOrFail();
        $this->resellers = CustomerGroup::create(['store_id' => $this->store->id, 'name' => 'Resellers']);
    }

    private function customer(?CustomerGroup $group, string $email = 'juan@example.test'): Customer
    {
        return Customer::create([
            'store_id' => $this->store->id,
            'customer_group_id' => $group?->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => $email,
        ]);
    }

    private function order(?Customer $customer, array $attributes = []): Order
    {
        $order = new Order([
            'store_id' => $this->store->id,
            'customer_id' => $customer?->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'total' => 100,
        ]);
        $order->forceFill($attributes)->save();

        return $order->refresh();
    }

    public function test_a_new_order_takes_its_customers_group(): void
    {
        $order = $this->order($this->customer($this->resellers));

        $this->assertSame($this->resellers->id, (int) $order->customer_group_id);
        $this->assertSame('Resellers', $order->customer_group_name);
    }

    public function test_a_customer_without_a_group_leaves_it_empty(): void
    {
        $order = $this->order($this->customer(null));

        $this->assertNull($order->customer_group_id);
    }

    public function test_a_guest_order_has_no_group(): void
    {
        $order = $this->order(null);

        $this->assertNull($order->customer_group_id);
    }

    public function test_a_group_the_caller_set_is_kept(): void
    {
        $wholesale = CustomerGroup::create(['store_id' => $this->store->id, 'name' => 'Wholesale']);

        $order = $this->order($this->customer($this->resellers), ['customer_group_id' => $wholesale->id]);

        $this->assertSame($wholesale->id, (int) $order->customer_group_id);
    }

    public function test_the_group_is_not_mass_assignable(): void
    {
        $order = Order::create([
            'store_id' => $this->store->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'total' => 100,
            'customer_group_id' => $this->resellers->id,
        ]);

        $this->assertNull($order->refresh()->customer_group_id);
    }

    public function test_moving_the_customer_to_another_group_leaves_the_order_alone(): void
    {
        $customer = $this->customer($this->resellers);
        $order = $this->order($customer);
        $wholesale = CustomerGroup::create(['store_id' => $this->store->id, 'name' => 'Wholesale']);

        $customer->update(['customer_group_id' => $wholesale->id]);
        $order->update(['comment' => 'Leave at the gate.']);

        $this->assertSame($this->resellers->id, (int) $order->refresh()->customer_group_id);
    }

    public function test_an_older_order_without_a_group_is_not_guessed_on_save(): void
    {
        $order = $this->order($this->customer($this->resellers));
        DB::table('orders')->where('id', $order->id)->update(['customer_group_id' => null]);

        $order->refresh()->update(['comment' => 'Leave at the gate.']);

        $this->assertNull($order->refresh()->customer_group_id);
    }

    public function test_giving_the_order_to_another_customer_takes_their_group(): void
    {
        $order = $this->order($this->customer(null));
        $other = $this->customer($this->resellers, 'maria@example.test');

        $order->update(['customer_id' => $other->id]);

        $this->assertSame($this->resellers->id, (int) $order->refresh()->customer_group_id);
    }

    public function test_taking_the_customer_off_the_order_clears_the_group(): void
    {
        $order = $this->order($this->customer($this->resellers));

        $order->update(['customer_id' => null]);

        $this->assertNull($order->refresh()->customer_group_id);
    }

    public function test_deleting_the_group_empties_the_order_but_keeps_its_name(): void
    {
        $order = $this->order($this->customer($this->resellers));
        Customer::query()->update(['customer_group_id' => null]);

        $this->resellers->delete();

        $order->refresh();
        $this->assertNull($order->customer_group_id);
        $this->assertSame('Resellers', $order->customer_group_name);
    }
}
