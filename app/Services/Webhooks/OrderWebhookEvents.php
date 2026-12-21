<?php

namespace App\Services\Webhooks;

use App\Models\Order;

/**
 * Reads the Order model's own saves and deletes as webhook events, so every
 * path that places, changes or deletes an order is covered without each one
 * remembering to say so.
 *
 * An order is placed once it has a status. A gateway order is written at
 * checkout with none and only gets one when its payment is confirmed, so an
 * unpaid order that is never paid is never told about, changed or deleted.
 */
class OrderWebhookEvents
{
    /**
     * Columns that change without the order changing for anyone outside the
     * store: bookkeeping flags, a payment page address, the raw courier reply.
     */
    private const QUIET = ['updated_at', 'stock_adjusted', 'review_reason', 'payment_url', 'courier_meta'];

    public static function created(Order $order): void
    {
        if (self::hasStatus($order->order_status_id, $order->order_status_name)) {
            OrderWebhooks::placed($order);
        }
    }

    public static function updated(Order $order): void
    {
        if (! self::hasStatus($order->order_status_id, $order->order_status_name)) {
            return;
        }

        if (! self::hasStatus($order->getOriginal('order_status_id'), $order->getOriginal('order_status_name'))) {
            OrderWebhooks::placed($order);

            return;
        }

        if (array_diff(array_keys($order->getChanges()), self::QUIET) !== []) {
            OrderWebhooks::changed($order);
        }
    }

    public static function deleted(Order $order): void
    {
        if (self::hasStatus($order->order_status_id, $order->order_status_name)) {
            OrderWebhooks::deleted($order);
        }
    }

    /** The same test UnpaidOrderAbandonment::isUnpaid() makes, on any pair of values. */
    private static function hasStatus(mixed $statusId, mixed $statusName): bool
    {
        return $statusId !== null || $statusName !== null;
    }
}
