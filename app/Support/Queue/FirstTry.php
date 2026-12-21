<?php

namespace App\Support\Queue;

use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Queue\Jobs\Job;

/**
 * The queue job a message sees while SendRightAway tries it outside the queue.
 *
 * It behaves like the first attempt on a real queue, so the message's own
 * middleware (a rate limiter) and its "try again later" answer work the same
 * way in both places. Nothing is released here: the release is remembered,
 * and SendRightAway puts the message on the real queue with that delay.
 */
class FirstTry extends Job implements JobContract
{
    public int $releaseDelay = 0;

    public function getJobId()
    {
        return null;
    }

    public function getRawBody()
    {
        return '';
    }

    public function attempts()
    {
        return 1;
    }

    public function release($delay = 0)
    {
        $this->released = true;
        $this->releaseDelay = (int) $delay;
    }
}
