<?php

namespace Extensions\EmailCampaigns\Jobs;

use App\Models\Setting;
use App\Support\StoreIdentity;
use Extensions\EmailCampaigns\Mail\CampaignMail;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Extensions\EmailCampaigns\Services\CampaignRecipients;
use Extensions\EmailCampaigns\Services\CampaignRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * Sends one email to its recipients, a slice at a time.
 *
 * Customers are walked in id order and the row records the last one reached
 * and the counts after every message, so a send that stops (a worker that
 * dies, a deploy, a mailer outage) continues from the next customer and
 * never mails anyone twice for it. A slice runs for at most SLICE_SECONDS,
 * then queues the next one: a long send never runs into the worker's time
 * limit. A lock keeps two workers off the same send.
 *
 * A message the mailer refuses is counted and logged and the send goes on to
 * the next customer. A failure outside the mailer (the database going away)
 * marks the send stopped, ready to be continued.
 */
class SendCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** How long one slice sends before handing on to the next. */
    public const SLICE_SECONDS = 40;

    /** Kept longer than a slice, so a slice never outlives its own lock. */
    public const LOCK_SECONDS = 120;

    public int $tries = 1;

    public function __construct(public int $campaignId)
    {
    }

    public static function lockName(int $campaignId): string
    {
        return 'email-campaigns:send:' . $campaignId;
    }

    public function handle(): void
    {
        $lock = Cache::lock(self::lockName($this->campaignId), self::LOCK_SECONDS);

        // Another worker holds this send; it carries on from where it is.
        if (! $lock->get()) {
            return;
        }

        $more = false;

        try {
            $more = $this->slice();
        } finally {
            $lock->release();
        }

        if ($more) {
            self::dispatch($this->campaignId);
        }
    }

    /** Sends until the time is up or everyone is reached. True when there is more to send. */
    private function slice(): bool
    {
        $campaign = EmailCampaign::sends()->find($this->campaignId);

        if (! $campaign || $campaign->isFinished()) {
            return false;
        }

        $campaign->update(['status' => EmailCampaign::SENDING]);

        $storeName = StoreIdentity::name();
        $logo = Setting::where('group', 'identity')->where('key', 'logo')->value('value');
        $logoUrl = $logo ? storage_url($logo) : null;
        $newsletter = $campaign->audience_type === 'subscribers';
        $until = microtime(true) + self::SLICE_SECONDS;

        $recipients = CampaignRecipients::for($campaign)
            ->where('id', '>', $campaign->last_customer_id)
            ->select(['id', 'first_name', 'last_name', 'email']);

        foreach ($recipients->lazyById(100) as $customer) {
            if (microtime(true) >= $until) {
                return true;
            }

            try {
                Mail::to($customer->email)->send(new CampaignMail(
                    CampaignRenderer::render($campaign->subject, $customer),
                    CampaignRenderer::render($campaign->body ?? '', $customer),
                    $storeName,
                    $logoUrl,
                    $newsletter ? URL::signedRoute('newsletter.unsubscribe', ['customer' => $customer->id]) : null,
                ));
                $campaign->sent_count++;
            } catch (\Throwable $e) {
                $campaign->refused_count++;
                Log::warning('An email was refused for one recipient', [
                    'campaign_id' => $campaign->id,
                    'customer_id' => $customer->id,
                    'error' => $e->getMessage(),
                ]);
            }

            $campaign->last_customer_id = $customer->id;
            $campaign->save();
        }

        $campaign->update(['status' => EmailCampaign::SENT, 'sent_at' => now()]);

        return false;
    }

    public function failed(\Throwable $e): void
    {
        // A copy of the job the queue gives up on (one a dead worker left
        // behind) must not mark a send that another worker is running.
        $lock = Cache::lock(self::lockName($this->campaignId), self::LOCK_SECONDS);
        if (! $lock->get()) {
            return;
        }
        $lock->release();

        EmailCampaign::where('id', $this->campaignId)
            ->where('status', '!=', EmailCampaign::SENT)
            ->update(['status' => EmailCampaign::STOPPED]);
    }
}
