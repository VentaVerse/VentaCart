<?php

namespace App\Services\Webhooks;

use App\Jobs\SendWebhook;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use App\Support\Queue\SendRightAway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Writes a delivery for each webhook that should hear about an event, and
 * makes one try at sending it. The first try is made as soon as the work
 * that caused the event ends (SendRightAway); later tries ride the queue.
 *
 * The message is a JSON POST carrying only the event and the order's id,
 * signed with the webhook's secret over "{timestamp}.{body}". A 2xx answer
 * is delivered; anything else, or no answer within the timeout, is a failed
 * try. SendWebhook decides what happens after a try.
 */
class WebhookSender
{
    public const TIMEOUT_SECONDS = 10;
    public const USER_AGENT = 'Store-Webhooks/1.0';

    /** Send the event to every webhook switched on and listening for it. */
    public static function queue(string $event, int $orderId): void
    {
        foreach (Webhook::listeningFor($event) as $webhook) {
            self::start($webhook, $event, $orderId);
        }
    }

    /** The Webhooks tab's test message. */
    public static function ping(Webhook $webhook): WebhookDelivery
    {
        return self::start($webhook, Webhook::PING, null);
    }

    private static function start(Webhook $webhook, string $event, ?int $orderId): WebhookDelivery
    {
        $delivery = WebhookDelivery::create([
            'uuid' => (string) Str::uuid(),
            'webhook_id' => $webhook->id,
            'url' => $webhook->url,
            'event' => $event,
            'order_id' => $orderId,
            'attempt' => 0,
            'status' => WebhookDelivery::WAITING,
        ]);

        SendRightAway::dispatch(new SendWebhook($delivery->id));

        return $delivery;
    }

    /**
     * The body, the same on every try so a receiver can tell a retry by its id.
     */
    public static function body(WebhookDelivery $delivery): string
    {
        return json_encode([
            'id' => $delivery->uuid,
            'event' => $delivery->event,
            'order_id' => $delivery->order_id,
            'occurred_at' => $delivery->created_at?->toIso8601String(),
        ], JSON_UNESCAPED_SLASHES);
    }

    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * One try. Never throws: a refused or unreachable address is an answer.
     *
     * @return array{ok: bool, code: ?int, ms: int}
     */
    public static function attempt(Webhook $webhook, WebhookDelivery $delivery): array
    {
        $body = self::body($delivery);
        $timestamp = time();
        $started = hrtime(true);
        $code = null;

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(self::TIMEOUT_SECONDS)
                // A redirect is never followed: a 3xx is a failed try, recorded
                // with its code, so a receiver cannot bounce the store's
                // request on to another address. Private and local addresses
                // are allowed on purpose: a receiving app may run on the same
                // server or network, only a super admin sets the address, and
                // the store never shows a response body, only its code and time.
                ->withoutRedirecting()
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'X-Webhook-Id' => $delivery->uuid,
                    'X-Webhook-Event' => $delivery->event,
                    'X-Webhook-Timestamp' => (string) $timestamp,
                    'X-Webhook-Signature' => self::signature((string) $webhook->secret, $timestamp, $body),
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);

            $code = $response->status();
        } catch (ConnectionException) {
            // No answer in time, or nothing listening: a failed try.
        } catch (\Throwable $e) {
            report($e);
        }

        return [
            'ok' => $code !== null && $code >= 200 && $code < 300,
            'code' => $code,
            'ms' => (int) round((hrtime(true) - $started) / 1_000_000),
        ];
    }
}
