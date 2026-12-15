<?php

namespace Tests\Feature\EmailCampaigns;

use Extensions\EmailCampaigns\Jobs\SendCampaignJob;
use Extensions\EmailCampaigns\Mail\CampaignMail;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendCampaignTest extends TestCase
{
    use BuildsEmailData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootEmail();
    }

    public function test_it_mails_each_recipient_once_and_records_the_send(): void
    {
        Mail::fake();
        $this->customer('a@example.com');
        $this->customer('b@example.com', false);
        $send = $this->send('all', null, ['recipients_total' => 2]);

        (new SendCampaignJob($send->id))->handle();

        Mail::assertSent(CampaignMail::class, 2);
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo('a@example.com') && $m->subject === 'Hello Juan');
        $send->refresh();
        $this->assertSame(EmailCampaign::SENT, $send->status);
        $this->assertSame(2, $send->sent_count);
        $this->assertSame(0, $send->refused_count);
        $this->assertNotNull($send->sent_at);
    }

    public function test_a_stopped_send_continues_after_the_last_customer_without_mailing_anyone_twice(): void
    {
        Mail::fake();
        $first = $this->customer('first@example.com');
        $this->customer('second@example.com');
        $this->customer('third@example.com');
        $send = $this->send('all', null, [
            'status' => EmailCampaign::STOPPED, 'recipients_total' => 3, 'sent_count' => 1, 'last_customer_id' => $first->id,
        ]);

        (new SendCampaignJob($send->id))->handle();

        Mail::assertNotSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo('first@example.com'));
        Mail::assertSent(CampaignMail::class, 2);
        $this->assertSame(3, $send->refresh()->sent_count);
        $this->assertSame(EmailCampaign::SENT, $send->status);
    }

    public function test_a_send_another_worker_holds_is_left_to_it(): void
    {
        Mail::fake();
        $this->customer('a@example.com');
        $send = $this->send();

        $lock = Cache::lock(SendCampaignJob::lockName($send->id), 60);
        $this->assertTrue($lock->get());
        try {
            (new SendCampaignJob($send->id))->handle();
        } finally {
            $lock->release();
        }

        Mail::assertNothingSent();
        $this->assertSame(EmailCampaign::QUEUED, $send->refresh()->status);
    }

    public function test_a_refused_address_is_counted_and_the_send_goes_on(): void
    {
        Mail::shouldReceive('to')->andReturnUsing(function ($address) {
            $pending = \Mockery::mock();
            $pending->shouldReceive('send')->andReturnUsing(function () use ($address) {
                if ($address === 'bad@example.com') {
                    throw new \RuntimeException('Mailbox unavailable');
                }
            });

            return $pending;
        });
        $this->customer('bad@example.com');
        $this->customer('good@example.com');
        $send = $this->send();

        (new SendCampaignJob($send->id))->handle();

        $send->refresh();
        $this->assertSame(1, $send->sent_count);
        $this->assertSame(1, $send->refused_count);
        $this->assertSame(EmailCampaign::SENT, $send->status);
    }

    public function test_only_newsletter_emails_carry_the_unsubscribe_link(): void
    {
        Mail::fake();
        $this->customer('a@example.com');

        (new SendCampaignJob($this->send('subscribers')->id))->handle();
        (new SendCampaignJob($this->send('all')->id))->handle();

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->unsubscribeUrl !== null && str_contains($m->unsubscribeUrl, 'newsletter/unsubscribe'));
        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->unsubscribeUrl === null);
        $mail = new CampaignMail('Hi', '<p>Body</p>', 'Demo Store', null, 'https://example.com/unsubscribe');
        $this->assertStringContainsString('https://example.com/unsubscribe', $mail->render());
    }

    public function test_a_row_from_before_sends_were_recorded_is_never_sent(): void
    {
        Mail::fake();
        $this->customer('a@example.com');
        $old = $this->send('all', null, ['started_at' => null]);

        (new SendCampaignJob($old->id))->handle();

        Mail::assertNothingSent();
        $this->assertSame(EmailCampaign::QUEUED, $old->refresh()->status);
    }

    public function test_a_finished_send_is_not_sent_again(): void
    {
        Mail::fake();
        $this->customer('a@example.com');
        $send = $this->send('all', null, ['status' => EmailCampaign::SENT, 'sent_at' => now()]);

        (new SendCampaignJob($send->id))->handle();

        Mail::assertNothingSent();
    }

    public function test_a_given_up_copy_marks_the_send_stopped_only_when_no_worker_holds_it(): void
    {
        $send = $this->send('all', null, ['status' => EmailCampaign::SENDING]);
        $lock = Cache::lock(SendCampaignJob::lockName($send->id), 60);
        $lock->get();

        (new SendCampaignJob($send->id))->failed(new \RuntimeException('Attempted too many times'));
        $this->assertSame(EmailCampaign::SENDING, $send->refresh()->status);

        $lock->release();
        (new SendCampaignJob($send->id))->failed(new \RuntimeException('Attempted too many times'));
        $this->assertSame(EmailCampaign::STOPPED, $send->refresh()->status);
    }
}
