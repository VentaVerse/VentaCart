<?php

namespace Tests\Feature\Sales;

use App\Mail\TemplateMail;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Database\Seeders\EmailTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Ticking orders on the order list and changing their status or deleting
 * them. Each order goes through the same path as the single-order action,
 * and the bulk routes sit behind Read/Write on orders.
 */
class OrderBulkActionsTest extends TestCase
{
    use RefreshDatabase;

    private OrderStatus $pending;

    private OrderStatus $shipped;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(EmailTemplateSeeder::class);
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->pending = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1]);
        $this->shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        $this->emailAutomaticallyOn($this->shipped->id);
        Mail::fake();
    }

    private function order(?OrderStatus $status = null): Order
    {
        $status ??= $this->pending;

        return Order::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'order_status_id' => $status->id,
            'order_status_name' => $status->name, 'total' => 100,
        ]);
    }

    public function test_the_list_draws_a_tick_box_per_row_and_the_bulk_actions(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order();

        $this->get(route('admin.orders.index'))->assertOk()
            ->assertSee('aria-label="Select order #' . $order->id . '"', false)
            ->assertSee('Select every order on this page')
            ->assertSee(route('admin.orders.bulk-status'))
            ->assertSee(route('admin.orders.bulk-delete'))
            ->assertSee('Email the customer');
    }

    public function test_changing_status_moves_only_the_ticked_orders_and_writes_their_history(): void
    {
        $this->actingAs(User::factory()->create());
        [$a, $b, $untouched] = [$this->order(), $this->order(), $this->order()];

        $this->post(route('admin.orders.bulk-status'), [
            'ids' => [$a->id, $b->id],
            'order_status_id' => $this->shipped->id,
            'comment' => 'Picked up today',
        ])->assertSessionHasNoErrors()->assertSessionHas('success', '2 orders changed to Shipped.');

        foreach ([$a, $b] as $order) {
            $this->assertSame($this->shipped->id, (int) $order->fresh()->order_status_id);
            $this->assertDatabaseHas('order_histories', [
                'order_id' => $order->id, 'order_status_id' => $this->shipped->id,
                'comment' => 'Picked up today', 'notify_customer' => false,
            ]);
        }
        $this->assertSame($this->pending->id, (int) $untouched->fresh()->order_status_id);
        Mail::assertNothingSent();
    }

    public function test_the_customer_is_emailed_only_when_ticked(): void
    {
        $this->actingAs(User::factory()->create());
        [$a, $b] = [$this->order(), $this->order()];

        $this->post(route('admin.orders.bulk-status'), [
            'ids' => [$a->id, $b->id],
            'order_status_id' => $this->shipped->id,
            'notify_customer' => '1',
        ])->assertSessionHasNoErrors();

        Mail::assertSent(TemplateMail::class, 2);
    }

    public function test_an_order_already_on_the_status_gets_no_second_entry(): void
    {
        $this->actingAs(User::factory()->create());
        $already = $this->order($this->shipped);
        $moving = $this->order();

        $this->post(route('admin.orders.bulk-status'), [
            'ids' => [$already->id, $moving->id],
            'order_status_id' => $this->shipped->id,
            'notify_customer' => '1',
        ])->assertSessionHas('success', '1 order changed to Shipped. 1 already Shipped.');

        $this->assertDatabaseMissing('order_histories', ['order_id' => $already->id]);
        Mail::assertSent(TemplateMail::class, 1);
    }

    public function test_a_status_is_required(): void
    {
        $this->actingAs(User::factory()->create());
        $order = $this->order();

        $this->post(route('admin.orders.bulk-status'), ['ids' => [$order->id]])
            ->assertSessionHasErrors(['order_status_id' => 'Pick a status first.']);
    }

    public function test_deleting_removes_only_the_ticked_orders(): void
    {
        $this->actingAs(User::factory()->create());
        [$a, $b, $kept] = [$this->order(), $this->order(), $this->order()];

        $this->post(route('admin.orders.bulk-delete'), ['ids' => [$a->id, $b->id]])
            ->assertSessionHas('success', '2 orders deleted.')
            ->assertSessionMissing('error');

        $this->assertDatabaseMissing('orders', ['id' => $a->id]);
        $this->assertDatabaseMissing('orders', ['id' => $b->id]);
        $this->assertDatabaseHas('orders', ['id' => $kept->id]);
    }

    public function test_an_order_an_extension_keeps_is_named_and_the_rest_go(): void
    {
        $this->actingAs(User::factory()->create());
        $held = $this->order();
        $free = $this->order();
        Order::deleting(function (Order $order) use ($held) {
            if ($order->id === $held->id) {
                throw new \DomainException('This order still has a payment held on it.');
            }
        });

        $this->post(route('admin.orders.bulk-delete'), ['ids' => [$held->id, $free->id]])
            ->assertSessionHas('success', '1 order deleted.')
            ->assertSessionHas('error', 'Kept #' . $held->id . ': This order still has a payment held on it.');

        $this->assertDatabaseHas('orders', ['id' => $held->id]);
        $this->assertDatabaseMissing('orders', ['id' => $free->id]);
    }

    public function test_read_only_staff_cannot_use_the_bulk_actions(): void
    {
        $role = Role::create(['name' => 'Order Desk', 'slug' => 'order-desk']);
        $role->permissions()->sync([
            Permission::firstOrCreate(['slug' => 'orders.view'], ['name' => 'orders.view', 'group' => 'orders'])->id,
        ]);
        $this->actingAs(User::factory()->role('order-desk')->create());
        $order = $this->order();

        $this->from(route('admin.orders.index'))->post(route('admin.orders.bulk-delete'), ['ids' => [$order->id]])
            ->assertRedirect(route('admin.orders.index'))->assertRefused();
        $this->from(route('admin.orders.index'))->post(route('admin.orders.bulk-status'), [
            'ids' => [$order->id], 'order_status_id' => $this->shipped->id,
        ])->assertRedirect(route('admin.orders.index'))->assertRefused();

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'order_status_id' => $this->pending->id]);
    }
}
