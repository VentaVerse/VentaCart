<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Services\Webhooks\WebhookSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One try at one webhook delivery.
 *
 * Five tries in all: now, then 1, 5, 15 and 40 minutes after the try before,
 * about an hour in total. The first try is made as soon as the work that
 * caused the event ends, without waiting for a queue worker (SendRightAway);
 * the later ones wait on the queue. Each failed try queues the next one itself rather
 * than throwing, so a receiver that is down is an expected answer and not a
 * failed job. After the fifth failure the delivery is Failed and its webhook
 * shows Failing until a message gets through again.
 *
 * A webhook turned off or deleted while tries are queued gets no more.
 */
class SendWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const TRIES = 5;

    /** Seconds to wait before the 2nd, 3rd, 4th and 5th try. */
    public const BACKOFF = [60, 300, 900, 2400];

    public int $tries = 1;

    public function __construct(public int $deliveryId) {}

    public function handle(): void
    {
        $delivery = WebhookDelivery::find($this->deliveryId);
        if (! $delivery || $delivery->isFinished()) {
            return;
        }

        $webhook = $delivery->webhook;
        if (! $webhook || ! $webhook->is_active) {
            $delivery->update(['status' => WebhookDelivery::STOPPED]);

            return;
        }

        $try = $delivery->attempt + 1;
        $result = WebhookSender::attempt($webhook, $delivery);

        $status = match (true) {
            $result['ok'] => WebhookDelivery::DELIVERED,
            $try >= self::TRIES => WebhookDelivery::FAILED,
            default => WebhookDelivery::RETRYING,
        };

        $delivery->update([
            'attempt' => $try,
            'status' => $status,
            'response_code' => $result['code'],
            'response_time_ms' => $result['ms'],
        ]);

        $webhook->forceFill(['last_sent_at' => now()]);
        if ($status === WebhookDelivery::DELIVERED) {
            $webhook->is_failing = false;
        } elseif ($status === WebhookDelivery::FAILED) {
            $webhook->is_failing = true;
        }
        $webhook->save();

        if ($status === WebhookDelivery::RETRYING) {
            self::dispatch($delivery->id)->delay(now()->addSeconds(self::BACKOFF[$try - 1]));
        }
    }
}
