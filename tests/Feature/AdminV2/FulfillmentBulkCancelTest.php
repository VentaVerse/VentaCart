<?php

namespace Tests\Feature\AdminV2;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Setting;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\CourierFulfillment\PlacementMap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

/**
 * The queue's bulk bar: Cancel orders for the selected rows. Each order goes through the same
 * status change as the single Cancel order, and only where that action is offered (Unpaid or
 * To Pack, no live booking). The check column shows only while a row on the page can be
 * cancelled.
 */
class FulfillmentBulkCancelTest extends TestCase
{
    use RefreshDatabase;

    private function queueUrl(): string
    {
        return '/' . config('admin.prefix', 'admin') . '/extensions/courier-fulfillment';
    }

    protected function setUp(): void
    {
        parent::setUp();
        app(ExtensionManager::class)->install('courier-fulfillment');
        app(ExtensionManager::class)->bootEnabled();
        $this->actingAs(User::factory()->create());

        Setting::create(['group' => 'courier', 'key' => 'quadx_enabled', 'value' => '1']);
        Setting::create(['group' => 'courier', 'key' => 'quadx_mode', 'value' => 'staging']);
        Setting::create(['group' => 'courier', 'key' => 'quadx_staging_api_key', 'value' => Crypt::encryptString('test-api-key')]);
        Setting::create(['group' => 'courier', 'key' => 'quadx_staging_secret_key', 'value' => Crypt::encryptString('test-secret-key')]);
    }

    private function placedStatus(string $placement, string $name): OrderStatus
    {
        $status = OrderStatus::firstOrCreate(['store_id' => 1, 'name' => $name], ['sort_order' => 1]);
        PlacementMap::put($status->id, $placement);
        \Tests\Support\FulfillmentSettings::selectFor($placement, (int) $status->id);

        return $status;
    }

    private function makeOrder(OrderStatus $status, array $extra = []): Order
    {
        $order = Order::create([
            'store_id' => 1,
            'order_status_id' => $status->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com',
            'shipping_first_name' => 'Juan',
            'shipping_last_name' => 'Dela Cruz',
            'shipping_address_1' => '1 Demo Street',
            'shipping_city' => 'Cebu City',
            'shipping_state' => 'Cebu',
            'shipping_postcode' => '6000',
            'payment_method' => 'bank_transfer',
            'subtotal' => 1000,
            'shipping_cost' => 100,
            'total' => 1100,
        ]);
        // The courier fields are not mass assignable.
        $order->forceFill($extra)->save();

        return $order;
    }

    public function test_the_to_pack_view_draws_the_bulk_bar_and_a_pick_box_per_cancellable_row(): void
    {
        $toPack = $this->placedStatus('to_pack', 'Processing');
        $order = $this->makeOrder($toPack);

        $html = $this->get($this->queueUrl() . '?filter=to_ship&sub=to_pack')->assertOk()->getContent();

        $this->assertStringContainsString('action="' . route('admin.fulfillment.bulk-cancel-order') . '"', $html);
        $this->assertStringContainsString('data-bulk-cancel', $html);
        $this->assertStringContainsString('data-all-check', $html);
        $this->assertMatchesRegularExpression('/name="ids\[\]" value="' . $order->id . '"[^>]*data-row-check/', $html);
    }

    public function test_a_view_with_nothing_to_cancel_draws_no_check_column(): void
    {
        $shipping = $this->placedStatus('shipping', 'Shipped');
        $this->makeOrder($shipping, ['courier_provider' => 'quadx', 'courier_tracking_number' => 'QX-BULK-1', 'courier_status' => 'in_transit']);

        $this->get($this->queueUrl() . '?filter=shipping')
            ->assertOk()
            ->assertSee('QX-BULK-1')
            ->assertDontSee('data-all-check', false)
            ->assertDontSee('data-bulk-cancel', false);
    }

    public function test_bulk_cancel_moves_only_the_orders_the_single_cancel_would_take(): void
    {
        $toPack = $this->placedStatus('to_pack', 'Processing');
        $unpaid = $this->placedStatus('unpaid', 'Unpaid');
        $delivered = $this->placedStatus('delivered', 'Delivered');
        $canceled = $this->placedStatus('cancelled', 'Canceled');

        $first = $this->makeOrder($toPack);
        $second = $this->makeOrder($unpaid);
        $booked = $this->makeOrder($toPack, ['courier_provider' => 'quadx', 'courier_tracking_number' => 'QX-BULK-2', 'courier_status' => 'for_pickup']);
        $done = $this->makeOrder($delivered);

        $response = $this->from($this->queueUrl())->post(route('admin.fulfillment.bulk-cancel-order'), [
            'ids' => [$first->id, $second->id, $booked->id, $done->id],
        ]);

        $response->assertRedirect($this->queueUrl());
        $message = (string) session('success');
        $this->assertStringContainsString('2 orders cancelled (Canceled)', $message);
        $this->assertStringContainsString('#' . $booked->id, $message);
        $this->assertStringContainsString('#' . $done->id, $message);

        $this->assertSame($canceled->id, $first->fresh()->order_status_id);
        $this->assertSame($canceled->id, $second->fresh()->order_status_id);
        $this->assertSame($toPack->id, $booked->fresh()->order_status_id);
        $this->assertSame($delivered->id, $done->fresh()->order_status_id);
        $this->assertDatabaseHas('order_histories', ['order_id' => $first->id, 'order_status_id' => $canceled->id]);
        $this->assertDatabaseMissing('order_histories', ['order_id' => $done->id, 'order_status_id' => $canceled->id]);
    }

    public function test_bulk_cancel_with_nothing_eligible_says_so_and_changes_nothing(): void
    {
        $delivered = $this->placedStatus('delivered', 'Delivered');
        $this->placedStatus('cancelled', 'Canceled');
        $done = $this->makeOrder($delivered);

        $this->from($this->queueUrl())->post(route('admin.fulfillment.bulk-cancel-order'), ['ids' => [$done->id]])
            ->assertRedirect($this->queueUrl())
            ->assertSessionHas('error');

        $this->assertSame($delivered->id, $done->fresh()->order_status_id);
    }

    public function test_bulk_cancel_refuses_an_empty_or_malformed_selection(): void
    {
        $this->from($this->queueUrl())->post(route('admin.fulfillment.bulk-cancel-order'), [])
            ->assertRedirect($this->queueUrl())
            ->assertSessionHasErrors('ids');

        $this->from($this->queueUrl())->post(route('admin.fulfillment.bulk-cancel-order'), ['ids' => ['abc']])
            ->assertSessionHasErrors('ids.0');

        $this->from($this->queueUrl())->post(route('admin.fulfillment.bulk-cancel-order'), ['ids' => range(1, 101)])
            ->assertSessionHasErrors('ids');
    }

    public function test_bulk_cancel_needs_a_signed_in_admin(): void
    {
        auth()->logout();

        $this->post(route('admin.fulfillment.bulk-cancel-order'), ['ids' => [1]])
            ->assertRedirect();
        $this->assertGuest();
    }
}
