<?php

namespace App\Support;

/**
 * The badge state an order status shows in the admin: good when the order is done, warn while
 * it waits on the customer, info while it moves, bad when it failed. A status the store named
 * itself, and an order with no status at all, read as neutral.
 */
final class OrderStatusTone
{
    private const STATES = [
        'Pending' => 'warn', 'Unpaid' => 'warn',
        'Processing' => 'info', 'Payment Received' => 'info', 'Shipped' => 'info', 'Order Being Shipped' => 'info',
        'Delivered' => 'good', 'Complete' => 'good',
        'Canceled' => 'bad', 'Failed' => 'bad',
        'Refunded' => 'neutral', 'Expired' => 'neutral',
    ];

    /** The kit badge state (good, warn, info, bad or neutral) for a status name. */
    public static function state(?string $name): string
    {
        return $name === null ? 'neutral' : (self::STATES[$name] ?? 'neutral');
    }
}
