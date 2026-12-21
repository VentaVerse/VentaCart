<?php

namespace Tests\Feature\Webhooks;

use App\Models\Country;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\ShippingCourier;
use App\Models\Store;
use App\Models\User;
use App\Models\Webhook;
use App\Services\CheckoutService;
use App\Services\OrderStatusChanger;
use App\Services\StockService;
use App\Services\Webhooks\OrderWebhooks;
use App\Support\NotifyChoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Order webhooks fire at the real moments: placed when an order first gets a
 * status, changed when a placed order changes, deleted when one is deleted.
 * Once per piece of work, only after the transaction commits, and never for
 * an unpaid order that was not placed.
 */
class OrderWebhookEventsTest extends TestCase
{
    use RefreshDatabase;

    private OrderStatus $pending;
    private OrderStatus $shipped;
    private Webhook $webhook;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::fake(['*' => Http::response('', 200)]);
        Store::firstOrCreate(['id' => 1], ['name' => 'Demo Store', 'code' => 'demo']);
        $this->pending = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1, 'is_default' => true]);
        $this->shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        $this->webhook = Webhook::create([
            'url' => 'https://sync.example.com/hooks',
            'events' => array_keys(Webhook::EVENTS),
            'secret' => Webhook::newSecret(),
        ]);
        $this->actingAs(User::factory()->create());
    }

    private function order(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'order_status_id' => $this->pending->id,
            'total' => 100,
        ], $overrides));
        // Setting up is not part of the test.
        $this->flushWebhooks();
        $this->baseline = Http::recorded()->count();

        return $order;
    }

    private int $baseline = 0;

    private function flushWebhooks(): void
    {
        app(OrderWebhooks::class)->flush();
    }

    /** @return list<string> "event:order_id" for each message sent since the order was made */
    private function sent(): array
    {
        return Http::recorded()
            ->slice($this->baseline)
            ->map(fn (array $pair) => $pair[0])
            ->map(fn (Request $request) => $request->header('X-Webhook-Event')[0] . ':' . ($request->data()['order_id'] ?? 'null'))
            ->values()
            ->all();
    }

    public function test_confirming_a_checkout_order_sends_placed_once(): void
    {
        $order = $this->order(['order_status_id' => null]);

        app(CheckoutService::class)->confirmOrder($order, $this->pending);
        $this->flushWebhooks();

        $this->assertSame(['order.placed:' . $order->id], $this->sent());
    }

    public function test_an_unpaid_order_that_is_never_placed_sends_nothing(): void
    {
        $order = $this->order(['order_status_id' => null]);

        $order->forceFill(['payment_reference' => 'pr_demo', 'payment_url' => 'https://pay.example.com/demo'])->save();
        $order->update(['comment' => 'Leave at the gate.']);
        StockService::deleteOrder($order);
        $this->flushWebhooks();

        $this->assertSame([], $this->sent());
    }

    public function test_a_status_change_sends_changed_once(): void
    {
        $order = $this->order();

        OrderStatusChanger::apply($order, $this->shipped->id, 'Shipped.', NotifyChoice::silent());
        $this->flushWebhooks();

        $this->assertSame(['order.changed:' . $order->id], $this->sent());
    }

    public function test_nothing_is_sent_when_the_change_rolls_back(): void
    {
        $order = $this->order();

        try {
            DB::transaction(function () use ($order) {
                OrderStatusChanger::apply($order, $this->shipped->id, null, NotifyChoice::silent());
                throw new \RuntimeException('Rolled back.');
            });
        } catch (\RuntimeException) {
        }
        $this->flushWebhooks();

        $this->assertSame([], $this->sent());
    }

    public function test_a_tracking_update_sends_changed_once(): void
    {
        $order = $this->order();
        $courier = ShippingCourier::create(['store_id' => 1, 'name' => 'Demo Courier', 'tracking_url' => 'https://track.example.com/{tracking}', 'is_active' => true]);

        $this->post(route('admin.orders.update-tracking', $order), [
            'shipping_courier_id' => $courier->id,
            'tracking_number' => 'DEMO123',
        ])->assertRedirect();

        $this->assertSame(['order.changed:' . $order->id], $this->sent());
    }

    public function test_the_history_form_with_tracking_and_a_new_status_sends_changed_once(): void
    {
        $order = $this->order();

        $this->post(route('admin.orders.history.store', $order), [
            'order_status_id' => $this->shipped->id,
            'tracking_number' => 'DEMO456',
            'comment' => 'On its way.',
        ])->assertRedirect();

        $this->assertSame(['order.changed:' . $order->id], $this->sent());
    }

    public function test_an_admin_edit_with_a_status_change_sends_changed_once(): void
    {
        $order = $this->order();

        $this->put(route('admin.orders.update', $order), [
            'store_id' => 1,
            'order_status_id' => $this->shipped->id,
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.com',
            'items' => [],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['order.changed:' . $order->id], $this->sent());
    }

    public function test_an_admin_edit_of_only_the_lines_sends_changed(): void
    {
        $order = $this->order();
        $item = ['name' => 'Demo item', 'price' => 50, 'quantity' => 1, 'product_id' => null, 'product_variant_id' => null];

        $this->put(route('admin.orders.update', $order), [
            'store_id' => 1, 'order_status_id' => $this->pending->id,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com',
            'items' => [$item],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['order.changed:' . $order->id], $this->sent());
    }

    public function test_an_order_made_in_the_admin_sends_placed_once(): void
    {
        $country = Country::query()->value('id') ?? DB::table('countries')->insertGetId(['name' => 'Philippines', 'iso2' => 'PH', 'iso3' => 'PHL', 'is_active' => true]);

        $this->post(route('admin.orders.store'), [
            'store_id' => 1,
            'order_status_id' => $this->pending->id,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com',
            'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz',
            'shipping_address_1' => '1 Demo St', 'shipping_city' => 'Quezon City',
            'shipping_country_id' => $country,
            'payment_method' => 'cod', 'shipping_method' => 'Flat Rate',
            'items' => [['name' => 'Demo item', 'price' => 100, 'quantity' => 1, 'product_id' => null, 'product_variant_id' => null]],
        ])->assertSessionHasNoErrors();

        $order = Order::latest('id')->first();
        $this->assertSame(['order.placed:' . $order->id], $this->sent());
    }

    public function test_deleting_an_order_sends_deleted_once(): void
    {
        $order = $this->order();

        $this->delete(route('admin.orders.destroy', $order))->assertRedirect(route('admin.orders.index'));

        $this->assertSame(['order.deleted:' . $order->id], $this->sent());
    }

    public function test_a_bulk_delete_sends_deleted_for_each_placed_order(): void
    {
        $first = $this->order();
        $second = $this->order();
        $unpaid = $this->order(['order_status_id' => null]);

        $this->post(route('admin.orders.bulk-delete'), ['ids' => [$first->id, $second->id, $unpaid->id]])->assertRedirect();

        $sent = $this->sent();
        sort($sent);
        $this->assertSame(['order.deleted:' . $first->id, 'order.deleted:' . $second->id], $sent);
    }

    public function test_a_webhook_only_hears_the_events_it_chose_and_nothing_when_off(): void
    {
        $this->webhook->update(['events' => ['order.placed']]);
        $order = $this->order();

        OrderStatusChanger::apply($order, $this->shipped->id, null, NotifyChoice::silent());
        $this->flushWebhooks();
        $this->assertSame([], $this->sent());

        $this->webhook->update(['events' => array_keys(Webhook::EVENTS), 'is_active' => false]);
        OrderStatusChanger::apply($order, $this->pending->id, null, NotifyChoice::silent());
        $this->flushWebhooks();
        $this->assertSame([], $this->sent());
        // Only the placed message from making the order.
        $this->assertDatabaseCount('webhook_deliveries', 1);
    }
}
