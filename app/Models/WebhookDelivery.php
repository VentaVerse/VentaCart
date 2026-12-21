<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message to one webhook, and how its tries went. Always recorded,
 * whatever the Log API calls switch says, because the retries are
 * scheduled from it.
 */
class WebhookDelivery extends Model
{
    public const WAITING = 'waiting';
    public const RETRYING = 'retrying';
    public const DELIVERED = 'delivered';
    public const FAILED = 'failed';
    /** Its webhook was turned off or deleted before the message got through. */
    public const STOPPED = 'stopped';

    protected $fillable = [
        'uuid', 'webhook_id', 'url', 'event', 'order_id',
        'attempt', 'status', 'response_code', 'response_time_ms',
    ];

    protected $casts = [
        'attempt' => 'integer',
        'order_id' => 'integer',
        'response_code' => 'integer',
        'response_time_ms' => 'integer',
    ];

    public function webhook(): BelongsTo
    {
        return $this->belongsTo(Webhook::class);
    }

    public function isFinished(): bool
    {
        return in_array($this->status, [self::DELIVERED, self::FAILED, self::STOPPED], true);
    }
}
