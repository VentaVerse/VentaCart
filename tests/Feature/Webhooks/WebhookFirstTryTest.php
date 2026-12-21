<?php

namespace Tests\Feature\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\Order;
use App\Models\OrderStatus;
use App\Models\Store;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\WebhookSender;
use App\Support\Queue\SendRightAway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * A webhook's first try goes out as soon as the work that caused it ends,
 * without waiting for a queue worker; tries two to five wait on the queue
 * with their 1, 5, 15 and 40 minute backoff.
 *
 * These tests run on the database queue the stores use; the rest of the
 * suite runs on the sync queue, where a dispatch never reaches a table.
 */
class WebhookFirstTryTest extends TestCase
{
    use RefreshDatabase;

    private Webhook $webhook;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'database']);
        $this->webhook = Webhook::create([
            'url' => 'https://sync.example.com/hooks',
            'events' => array_keys(Webhook::EVENTS),
            'secret' => Webhook::newSecret(),
        ]);
    }

    private function queued(): int
    {
        return DB::table('jobs')->count();
    }

    private function drainLater(int $seconds): void
    {
        $this->travel($seconds)->seconds();
        $this->artisan('queue:drain')->assertExitCode(0);
    }

    public function test_an_api_status_change_reaches_the_webhook_right_after_the_request(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response('', 200)]);
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->apiKey('erp-test-token');
        $packing = OrderStatus::create(['store_id' => 1, 'name' => 'Packing', 'sort_order' => 1]);
        $shipped = OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 2]);
        $order = Order::create(['store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'order_status_id' => $packing->id]);
        // Creating the order is not part of the test.
        app(\App\Services\Webhooks\OrderWebhooks::class)->flush();
        app(SendRightAway::class)->run();
        $before = Http::recorded()->count();

        $this->withToken('erp-test-token')
            ->putJson('/api/v1/orders/' . $order->id . '/status', ['status_id' => $shipped->id])
            ->assertOk();

        $sent = Http::recorded()->slice($before)->values();
        $this->assertCount(1, $sent);
        $this->assertSame('order.changed', $sent[0][0]->header('X-Webhook-Event')[0]);
        $delivery = WebhookDelivery::where('event', 'order.changed')->sole();
        $this->assertSame(WebhookDelivery::DELIVERED, $delivery->status);
        $this->assertSame(0, $this->queued(), 'Sent without the queue being worked.');
    }

    public function test_the_first_try_is_made_when_the_work_ends_and_a_success_is_not_repeated(): void
    {
        Http::fake(['*' => Http::response('', 200)]);

        WebhookSender::queue('order.placed', 21);

        Http::assertNothingSent();
        $this->assertSame(WebhookDelivery::WAITING, WebhookDelivery::sole()->status);
        $this->assertSame(1, $this->queued(), 'Written to the queue before it is tried.');

        app(SendRightAway::class)->run();

        Http::assertSentCount(1);
        $delivery = WebhookDelivery::sole();
        $this->assertSame(WebhookDelivery::DELIVERED, $delivery->status);
        $this->assertSame(1, $delivery->attempt);
        $this->assertSame(0, $this->queued());

        $this->drainLater(SendRightAway::SAFETY_DELAY_SECONDS + 1);
        Http::assertSentCount(1);
    }

    public function test_a_failed_first_try_queues_the_second_a_minute_later(): void
    {
        $this->freezeTime();
        Http::fake(['*' => Http::response('', 503)]);

        WebhookSender::queue('order.changed', 22);
        app(SendRightAway::class)->run();

        Http::assertSentCount(1);
        $delivery = WebhookDelivery::sole();
        $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
        $this->assertSame(1, $delivery->attempt);
        $next = DB::table('jobs')->sole();
        $this->assertSame(SendWebhook::class, json_decode($next->payload)->displayName);
        $this->assertSame(now()->getTimestamp() + SendWebhook::BACKOFF[0], (int) $next->available_at);

        $this->drainLater(SendWebhook::BACKOFF[0]);

        Http::assertSentCount(2);
        $delivery->refresh();
        $this->assertSame(2, $delivery->attempt);
        $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
        $this->assertSame(now()->getTimestamp() + SendWebhook::BACKOFF[1], (int) DB::table('jobs')->sole()->available_at);
    }

    public function test_the_queue_makes_the_first_try_if_the_work_never_gets_to_it(): void
    {
        Http::fake(['*' => Http::response('', 200)]);

        WebhookSender::queue('order.placed', 23);
        $this->drainLater(SendRightAway::SAFETY_DELAY_SECONDS);

        Http::assertSentCount(1);
        $this->assertSame(WebhookDelivery::DELIVERED, WebhookDelivery::sole()->status);
        $this->assertSame(0, $this->queued());
    }

    public function test_a_webhook_turned_off_before_its_first_try_gets_nothing(): void
    {
        Http::fake();

        WebhookSender::queue('order.placed', 24);
        $this->webhook->update(['is_active' => false]);
        app(SendRightAway::class)->run();

        Http::assertNothingSent();
        $this->assertSame(WebhookDelivery::STOPPED, WebhookDelivery::sole()->status);
        $this->assertSame(0, $this->queued());
    }
}
