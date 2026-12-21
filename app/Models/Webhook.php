<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * An address another app gave the store, told the moment an order event
 * happens. The message carries only the event and the order's id; the app
 * reads the order itself through the API with its own key.
 *
 * The secret is stored encrypted rather than hashed because the store signs
 * every message with it. It is shown once, when it is made.
 */
class Webhook extends Model
{
    /** The events a webhook can be told about, with the word the screen uses for each. */
    public const EVENTS = [
        'order.placed' => 'placed',
        'order.changed' => 'changed',
        'order.deleted' => 'deleted',
    ];

    /** The test message sent from the Webhooks tab. Never subscribed to. */
    public const PING = 'ping';

    protected $fillable = ['url', 'events', 'secret', 'is_active', 'is_failing', 'last_sent_at'];

    protected $casts = [
        'events' => 'array',
        'secret' => 'encrypted',
        'is_active' => 'boolean',
        'is_failing' => 'boolean',
        'last_sent_at' => 'datetime',
    ];

    protected $hidden = ['secret'];

    public static function newSecret(): string
    {
        return 'whsec_' . Str::random(32);
    }

    /** Only events that exist, in their own order. */
    public static function cleanEvents(array $events): array
    {
        return array_values(array_intersect(array_keys(self::EVENTS), $events));
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    /**
     * The webhooks switched on and listening for this event. Filtered here
     * rather than in SQL: a store has a handful at most, and JSON queries
     * differ between database engines.
     *
     * @return \Illuminate\Support\Collection<int, self>
     */
    public static function listeningFor(string $event): \Illuminate\Support\Collection
    {
        return self::where('is_active', true)->orderBy('id')->get()
            ->filter(fn (self $webhook) => in_array($event, (array) $webhook->events, true))
            ->values();
    }

    /** "Orders placed, changed, deleted" */
    public function eventsLabel(): string
    {
        $words = array_map(fn ($e) => self::EVENTS[$e], self::cleanEvents((array) $this->events));

        return 'Orders ' . implode(', ', $words);
    }

    /**
     * The address as this person may see it. A receiver sometimes puts a
     * token in the path, so anyone but a super admin (who manages webhooks)
     * sees only the scheme and host.
     */
    public function addressFor(?User $user): string
    {
        if ($user?->isSuperAdmin()) {
            return (string) $this->url;
        }

        $scheme = parse_url((string) $this->url, PHP_URL_SCHEME);
        $host = parse_url((string) $this->url, PHP_URL_HOST);
        $port = parse_url((string) $this->url, PHP_URL_PORT);

        return $scheme && $host
            ? $scheme . '://' . $host . ($port ? ':' . $port : '') . '/…'
            : '…';
    }

    /** off, failing or on */
    public function state(): string
    {
        return match (true) {
            ! $this->is_active => 'off',
            $this->is_failing => 'failing',
            default => 'on',
        };
    }
}
