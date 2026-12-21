<?php

namespace App\Services\Webhooks;

use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Which order events the webhooks are told about, collected while a
 * request, a queued job or a command runs and sent when it ends.
 *
 * The Order model reports what happened to an order (OrderWebhookEvents);
 * a few callers report what the order row cannot show, such as an admin
 * editing only its lines. One piece of work often saves an order several
 * times: a status change writes the status, then the stock flag; an admin
 * edit writes the fields, the totals, then the status. Collecting first and
 * sending at the end means each order is told once per piece of work, with
 * the strongest event: deleted over placed, placed over changed.
 *
 * An event is only collected once its database transaction commits, so a
 * change that rolls back is never told. The flush is wired in
 * AppServiceProvider: when a request or command ends and after each queued
 * job.
 */
class OrderWebhooks
{
    private const RANK = ['order.changed' => 1, 'order.placed' => 2, 'order.deleted' => 3];

    /** @var array<int, string> order id => event */
    private array $pending = [];

    public static function placed(Order $order): void
    {
        app(self::class)->record('order.placed', (int) $order->getKey());
    }

    /** An order not placed yet (no status) has nothing to change for anyone. */
    public static function changed(Order $order): void
    {
        if ($order->order_status_id === null && $order->order_status_name === null) {
            return;
        }

        app(self::class)->record('order.changed', (int) $order->getKey());
    }

    public static function deleted(Order $order): void
    {
        app(self::class)->record('order.deleted', (int) $order->getKey());
    }

    public function record(string $event, int $orderId): void
    {
        // Runs at once when no transaction is open; dropped if it rolls back.
        DB::afterCommit(function () use ($event, $orderId): void {
            $held = $this->pending[$orderId] ?? null;

            if ($held === null || self::RANK[$event] > self::RANK[$held]) {
                $this->pending[$orderId] = $event;
            }
        });
    }

    /**
     * Start a message for every event collected so far, then forget them.
     * Each message's first try follows straight after (SendRightAway).
     */
    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }

        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as $orderId => $event) {
            try {
                WebhookSender::queue($event, $orderId);
            } catch (\Throwable $e) {
                // An order is never held up by a webhook; the failure is reported.
                report($e);
            }
        }
    }

    /** @return array<int, string> */
    public function pending(): array
    {
        return $this->pending;
    }
}
