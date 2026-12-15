<?php

namespace Extensions\EmailCampaigns\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One email sent from Marketing > Email: what it said, who it went to, and
 * how far the send got. The send walks customers in id order and records the
 * last one it reached, so a stopped send continues from there.
 *
 * Rows from before sends were recorded this way have no start time; they are
 * kept as they are, but never listed and never sent.
 */
class EmailCampaign extends Model
{
    /** Written, waiting for the queue to pick the send up. */
    public const QUEUED = 'queued';

    /** The queue is working through the recipients. */
    public const SENDING = 'sending';

    /** The send stopped before the end; it can be continued. */
    public const STOPPED = 'stopped';

    /** Everyone was reached. */
    public const SENT = 'sent';

    /** A send that has not moved for this long is treated as stopped, in seconds. */
    public const STALLED_AFTER = 180;

    protected $fillable = [
        'store_id', 'subject', 'body', 'audience_type', 'audience_params',
        'status', 'recipients_total', 'sent_count', 'refused_count', 'last_customer_id',
        'started_at', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'audience_params' => 'array',
            'recipients_total' => 'integer',
            'sent_count' => 'integer',
            'refused_count' => 'integer',
            'last_customer_id' => 'integer',
            'started_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    /** Sends started from the Email page; older rows are left out. */
    public function scopeSends(Builder $query): Builder
    {
        return $query->whereNotNull('started_at');
    }

    /** The send in progress, waiting, or stopped part way: at most one at a time. */
    public static function unfinished(): ?self
    {
        return self::sends()
            ->whereIn('status', [self::QUEUED, self::SENDING, self::STOPPED])
            ->orderByDesc('id')
            ->first();
    }

    public function isFinished(): bool
    {
        return $this->status === self::SENT;
    }

    /** Stopped, or sending with no progress for a while (the worker went away). */
    public function canContinue(): bool
    {
        if ($this->status === self::STOPPED) {
            return true;
        }

        return in_array($this->status, [self::QUEUED, self::SENDING], true)
            && $this->updated_at !== null
            && $this->updated_at->lt(now()->subSeconds(self::STALLED_AFTER));
    }

    /** @return array<string, mixed> what the page shows about this send */
    public function progress(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'subject' => (string) $this->subject,
            'total' => (int) $this->recipients_total,
            'sent' => (int) $this->sent_count,
            'refused' => (int) $this->refused_count,
            'done' => $this->isFinished(),
            'can_continue' => $this->canContinue(),
            'finished_at' => $this->sent_at?->format('Y-m-d H:i'),
        ];
    }
}
