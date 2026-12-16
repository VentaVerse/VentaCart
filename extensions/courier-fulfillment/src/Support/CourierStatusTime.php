<?php

namespace Extensions\CourierFulfillment\Support;

use App\Models\Order;
use Extensions\CourierFulfillment\CourierManager;
use Illuminate\Support\Carbon;

/**
 * When a courier's status happened, and whether an update is older than what the order already
 * shows. The time of the last status applied is kept with the booking's other facts
 * (courier_meta), so a new booking starts without one.
 */
final class CourierStatusTime
{
    public const KEY = 'status_at';

    /** A courier's time as a Unix time, or null when it sent none that can be read. */
    public static function of(mixed $time): ?int
    {
        if (is_int($time) || (is_string($time) && ctype_digit($time))) {
            return (int) $time > 0 ? (int) $time : null;
        }
        if (! is_string($time) || trim($time) === '') {
            return null;
        }

        try {
            return Carbon::parse($time)->getTimestamp();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * An update is late when it happened before the last one applied. Without a time to compare,
     * it is late only where the parcel is already at its end (delivered, returned, canceled) and
     * the update says it is still on its way; any other update without a time is taken, so a
     * courier that sends none is still heard.
     */
    public static function isLate(Order $order, string $status, ?int $happenedAt): bool
    {
        $meta = $order->courier_meta ? (json_decode((string) $order->courier_meta, true) ?: []) : [];
        $last = $meta[self::KEY] ?? null;
        if ($happenedAt !== null && is_int($last)) {
            return $happenedAt < $last;
        }

        $final = CourierManager::get((string) $order->courier_provider)?->terminalStatuses() ?? [];

        return in_array((string) $order->courier_status, array_map('strval', $final), true) && ! in_array($status, array_map('strval', $final), true);
    }
}
