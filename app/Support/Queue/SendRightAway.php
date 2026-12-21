<?php

namespace App\Support\Queue;

use Illuminate\Pipeline\Pipeline;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * Sends a queued message as soon as the work that caused it has finished,
 * without waiting for a queue worker, and leaves only the retries to the queue.
 *
 * Order emails, texts and webhooks are queued so that a slow mail server, SMS
 * gateway or receiver never holds up the request that caused them (a courier
 * expects its webhook answered in seconds), and so a failed send is retried.
 * On a host with no always-on worker, a scheduled task empties the queue once
 * a minute, so a queued message could wait up to that long. Instead:
 *
 * 1. When the database transaction commits, the message is written to the
 *    queue with a short delay (SAFETY_DELAY_SECONDS). Nothing is sent if the
 *    transaction rolls back.
 * 2. When the request, command or queued job ends (after the response has gone
 *    out, see AppServiceProvider), the message is taken back off the queue and
 *    sent there and then. Taking it off is a single delete of a row no worker
 *    has reserved, so either this try or a worker gets it, never both.
 * 3. A try that fails or is told to slow down goes back on the queue with the
 *    delay the message asks for, exactly as a queued try would.
 *
 * If the process ends before step 2 (it was killed, or the tries ran past
 * TIME_BUDGET_SECONDS), the queued copy is still there and the queue sends it.
 *
 * Only the database queue is taken back this way. With the sync connection
 * a message is sent where it is dispatched, and with other queues (Redis,
 * SQS) a worker is expected to be running, so both dispatch as before.
 */
class SendRightAway
{
    /** How long the queued copy waits before a worker may take it. */
    public const SAFETY_DELAY_SECONDS = 60;

    /** How long one piece of work may spend sending; the rest is left to the queue. */
    public const TIME_BUDGET_SECONDS = 30;

    /** @var list<array{job: object, id: int|string, queue: DatabaseQueue, name: string|null}> */
    private array $waiting = [];

    public static function dispatch(object $job): void
    {
        DB::afterCommit(fn () => app(self::class)->hold($job));
    }

    private function hold(object $job): void
    {
        $queue = Queue::connection($job->connection ?? null);

        if (! $queue instanceof DatabaseQueue) {
            dispatch($job);

            return;
        }

        $id = $queue->later(self::SAFETY_DELAY_SECONDS, $job, '', $job->queue ?? null);

        if ($id === null) {
            // A connection set to queue only after commits hands back no id,
            // so there is nothing to take back: the queue sends it.
            return;
        }

        $this->waiting[] = ['job' => $job, 'id' => $id, 'queue' => $queue, 'name' => $job->queue ?? null];
    }

    /**
     * Try every message held so far. Called when a request, command or
     * queued job ends.
     */
    public function run(): void
    {
        $deadline = microtime(true) + self::TIME_BUDGET_SECONDS;

        while ($held = array_shift($this->waiting)) {
            if (microtime(true) >= $deadline) {
                // Left on the queue: the queued copy sends it.
                continue;
            }

            if (! $this->claim($held)) {
                // A worker already has it.
                continue;
            }

            $this->send($held['job'], $held['queue'], $held['name']);
        }
    }

    /** Take the queued copy back, unless a worker has reserved it. */
    private function claim(array $held): bool
    {
        $connection = $held['queue']->getConnectionName();
        $table = config("queue.connections.{$connection}.table", 'jobs');

        return $held['queue']->getDatabase()->table($table)
            ->where('id', $held['id'])
            ->whereNull('reserved_at')
            ->delete() === 1;
    }

    private function send(object $job, DatabaseQueue $queue, ?string $name): void
    {
        $try = clone $job;
        $firstTry = new FirstTry;
        $try->setJob($firstTry);

        try {
            (new Pipeline(app()))
                ->send($try)
                ->through(array_merge(method_exists($try, 'middleware') ? $try->middleware() : [], $try->middleware ?? []))
                ->then(fn ($try) => app()->call([$try, 'handle']));
        } catch (\Throwable $e) {
            // Something broke before the message could answer for itself;
            // the queue tries it again.
            report($e);
            $queue->push($job, '', $name);

            return;
        }

        if ($firstTry->isReleased()) {
            $queue->later($firstTry->releaseDelay, $job, '', $name);
        }
    }
}
