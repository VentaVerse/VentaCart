<?php

namespace Tests\Feature\Api;

use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\ShippingCourier;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An order read through the API carries the store's own tracking page for its
 * parcel, so a reader can make the tracking number clickable. The link saved
 * with the order wins; else the order's courier builds it from the number;
 * else it is null. A general tracking site is never offered.
 */
class ErpOrderTrackingLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->apiKey('erp-test-token');
    }

    private function order(array $attributes = []): Order
    {
        $status = OrderStatus::firstOrCreate(['name' => 'Shipped'], ['store_id' => 1, 'sort_order' => 0]);

        $order = new Order();
        $order->forceFill(array_merge([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'order_status_id' => $status->id,
            'order_status_name' => 'Shipped', 'total' => 100, 'subtotal' => 100,
        ], $attributes))->save();

        return $order;
    }

    private function courier(?string $url): ShippingCourier
    {
        return ShippingCourier::create(['store_id' => 1, 'name' => 'Demo Courier', 'tracking_url' => $url, 'is_active' => true]);
    }

    private function fetch(string $url)
    {
        return $this->withToken('erp-test-token')->getJson($url);
    }

    public function test_the_courier_builds_the_link_from_the_number(): void
    {
        $order = $this->order([
            'tracking_number' => 'DEMO-TRACK-001',
            'shipping_courier_id' => $this->courier('https://track.example.com/{tracking_number}')->id,
        ]);

        $this->fetch('/api/v1/orders/' . $order->id)->assertOk()
            ->assertJsonPath('tracking_number', 'DEMO-TRACK-001')
            ->assertJsonPath('tracking_link', 'https://track.example.com/DEMO-TRACK-001');

        $this->fetch('/api/v1/orders')->assertOk()
            ->assertJsonPath('data.0.tracking_number', 'DEMO-TRACK-001')
            ->assertJsonPath('data.0.tracking_link', 'https://track.example.com/DEMO-TRACK-001');
    }

    public function test_the_link_saved_with_the_order_wins(): void
    {
        $order = $this->order([
            'tracking_number' => 'DEMO-TRACK-002',
            'tracking_link' => 'https://shop.example.com/track/DEMO-TRACK-002',
            'shipping_courier_id' => $this->courier('https://track.example.com/{tracking_number}')->id,
        ]);

        $this->fetch('/api/v1/orders/' . $order->id)
            ->assertJsonPath('tracking_link', 'https://shop.example.com/track/DEMO-TRACK-002');
    }

    public function test_no_link_is_null_never_a_general_tracking_site(): void
    {
        $withoutPage = $this->order([
            'tracking_number' => 'DEMO-TRACK-003',
            'shipping_courier_id' => $this->courier(null)->id,
        ]);
        $withoutNumber = $this->order();

        $this->fetch('/api/v1/orders/' . $withoutPage->id)->assertJsonPath('tracking_link', null);
        $this->fetch('/api/v1/orders/' . $withoutNumber->id)->assertJsonPath('tracking_link', null);
        $this->fetch('/api/v1/orders')->assertJsonPath('data.0.tracking_link', null)
            ->assertJsonPath('data.1.tracking_link', null);
    }
}
