<?php

namespace Tests\Feature\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\WebhookSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * What a webhook message looks like on the wire, and how its tries go: a
 * signed JSON POST with the event and order id only, five tries over about
 * an hour, Failed after the fifth with the webhook Failing until a message
 * gets through again.
 */
class WebhookDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function webhook(array $overrides = []): Webhook
    {
        return Webhook::create(array_merge([
            'url' => 'https://sync.example.com/hooks',
            'events' => array_keys(Webhook::EVENTS),
            'secret' => 'whsec_demo0000000000000000000000000000',
        ], $overrides));
    }

    public function test_the_message_carries_the_event_and_order_only_and_a_signature_the_receiver_can_check(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $webhook = $this->webhook();

        WebhookSender::queue('order.placed', 1048);

        Http::assertSentCount(1);
        $delivery = WebhookDelivery::sole();
        Http::assertSent(function (Request $request) use ($delivery, $webhook) {
            $body = $request->body();
            $data = json_decode($body, true);
            $timestamp = $request->header('X-Webhook-Timestamp')[0];
            $expected = 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $webhook->secret);

            return $request->url() === 'https://sync.example.com/hooks'
                && $request->method() === 'POST'
                && array_keys($data) === ['id', 'event', 'order_id', 'occurred_at']
                && $data['id'] === $delivery->uuid
                && $data['event'] === 'order.placed'
                && $data['order_id'] === 1048
                && \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $data['occurred_at']) !== false
                && $request->header('Content-Type')[0] === 'application/json'
                && $request->header('User-Agent')[0] === 'Store-Webhooks/1.0'
                && $request->header('X-Webhook-Id')[0] === $delivery->uuid
                && $request->header('X-Webhook-Event')[0] === 'order.placed'
                && ctype_digit($timestamp) && abs((int) $timestamp - time()) < 5
                && hash_equals($expected, $request->header('X-Webhook-Signature')[0]);
        });

        $delivery->refresh();
        $this->assertSame(WebhookDelivery::DELIVERED, $delivery->status);
        $this->assertSame(1, $delivery->attempt);
        $this->assertSame(200, $delivery->response_code);
        $this->assertNotNull($webhook->fresh()->last_sent_at);
    }

    public function test_a_ping_has_no_order(): void
    {
        Http::fake(['*' => Http::response('', 204)]);

        WebhookSender::ping($this->webhook());

        Http::assertSent(fn (Request $request) => $request->data()['event'] === 'ping'
            && $request->data()['order_id'] === null
            && $request->header('X-Webhook-Event')[0] === 'ping');
        $this->assertSame(WebhookDelivery::DELIVERED, WebhookDelivery::sole()->status);
    }

    public function test_five_tries_over_about_an_hour_then_failed_and_the_webhook_failing(): void
    {
        Queue::fake();
        $answer = 503;
        Http::fake(function () use (&$answer) {
            return Http::response('', $answer);
        });
        $webhook = $this->webhook();

        WebhookSender::queue('order.changed', 7);
        $delivery = WebhookDelivery::sole();
        Queue::assertPushed(SendWebhook::class, 1);

        foreach ([1 => 60, 2 => 300, 3 => 900, 4 => 2400] as $try => $wait) {
            $this->freezeTime(function () use ($delivery, $try, $wait) {
                (new SendWebhook($delivery->id))->handle();

                $delivery->refresh();
                $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
                $this->assertSame($try, $delivery->attempt);
                $this->assertSame(503, $delivery->response_code);
                Queue::assertPushed(SendWebhook::class, fn (SendWebhook $job) => $job->deliveryId === $delivery->id
                    && $job->delay !== null && (int) round(now()->diffInSeconds($job->delay)) === $wait);
            });
        }
        $this->assertFalse($webhook->fresh()->is_failing);

        (new SendWebhook($delivery->id))->handle();

        $delivery->refresh();
        $this->assertSame(WebhookDelivery::FAILED, $delivery->status);
        $this->assertSame(5, $delivery->attempt);
        $this->assertTrue($webhook->fresh()->is_failing);
        $this->assertSame('failing', $webhook->fresh()->state());
        Queue::assertPushed(SendWebhook::class, 5);

        // A later message that gets through sets it back to On.
        $answer = 200;
        WebhookSender::queue('order.changed', 8);
        (new SendWebhook(WebhookDelivery::latest('id')->first()->id))->handle();
        $this->assertFalse($webhook->fresh()->is_failing);
        $this->assertSame('on', $webhook->fresh()->state());
    }

    public function test_a_redirect_is_not_followed_and_is_a_failed_try(): void
    {
        Queue::fake();
        Http::fake([
            'sync.example.com/*' => Http::response('', 302, ['Location' => 'https://elsewhere.example.com/catch']),
            'elsewhere.example.com/*' => Http::response('', 200),
        ]);
        $this->webhook();

        WebhookSender::queue('order.placed', 13);
        (new SendWebhook(WebhookDelivery::sole()->id))->handle();

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'elsewhere.example.com'));
        $delivery = WebhookDelivery::sole();
        $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
        $this->assertSame(302, $delivery->response_code);
    }

    public function test_no_answer_in_time_is_a_failed_try(): void
    {
        Queue::fake();
        Http::fake(fn () => throw new ConnectionException('Timed out.'));
        $this->webhook();

        WebhookSender::queue('order.placed', 9);
        (new SendWebhook(WebhookDelivery::sole()->id))->handle();

        $delivery = WebhookDelivery::sole();
        $this->assertSame(WebhookDelivery::RETRYING, $delivery->status);
        $this->assertNull($delivery->response_code);
    }

    public function test_on_the_queue_every_try_runs_and_the_last_fails(): void
    {
        Http::fake(['*' => Http::response('', 500)]);
        $this->webhook();

        WebhookSender::queue('order.placed', 10);

        Http::assertSentCount(5);
        $this->assertSame(WebhookDelivery::FAILED, WebhookDelivery::sole()->status);
    }

    public function test_a_webhook_turned_off_or_deleted_gets_no_more_tries(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('', 200)]);
        $off = $this->webhook();
        $gone = $this->webhook(['url' => 'https://reports.example.com/hooks']);

        WebhookSender::queue('order.placed', 11);
        [$first, $second] = WebhookDelivery::orderBy('id')->get()->all();

        $off->update(['is_active' => false]);
        $gone->delete();
        (new SendWebhook($first->id))->handle();
        (new SendWebhook($second->id))->handle();

        Http::assertNothingSent();
        $this->assertSame(WebhookDelivery::STOPPED, $first->fresh()->status);
        $this->assertSame(WebhookDelivery::STOPPED, $second->fresh()->status);
        $this->assertNull($second->fresh()->webhook_id);
        $this->assertSame('https://reports.example.com/hooks', $second->fresh()->url);
    }

    public function test_an_off_webhook_is_not_queued_at_all(): void
    {
        Http::fake();
        $this->webhook(['is_active' => false]);

        WebhookSender::queue('order.placed', 12);

        Http::assertNothingSent();
        $this->assertDatabaseCount('webhook_deliveries', 0);
    }
}
