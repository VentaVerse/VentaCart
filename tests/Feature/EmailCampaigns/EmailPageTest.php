<?php

namespace Tests\Feature\EmailCampaigns;

use App\Models\User;
use Extensions\EmailCampaigns\Jobs\SendCampaignJob;
use Extensions\EmailCampaigns\Mail\CampaignMail;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EmailPageTest extends TestCase
{
    use BuildsEmailData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootEmail();
        $this->actingAs(User::factory()->create());
    }

    private function fields(array $extra = []): array
    {
        return array_merge(['audience_type' => 'all', 'subject' => 'News', 'body' => '<p>Hello</p>'], $extra);
    }

    public function test_the_page_has_the_fields_in_order_and_no_templates(): void
    {
        $html = $this->get(route('admin.email-campaigns.index'))->assertOk()->getContent();

        $to = strpos($html, 'id="ec-audience"');
        $subject = strpos($html, 'id="ec-subject"');
        $message = strpos($html, 'id="ec-body"');
        $this->assertTrue($to < $subject && $subject < $message);
        foreach (['All newsletter subscribers', 'All customers', 'Customer group', 'Customers', 'Products', 'Send test email'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Save as template', $html);
        $this->assertStringNotContainsString('Save draft', $html);
    }

    public function test_sending_records_the_number_of_people_and_queues_the_send(): void
    {
        Queue::fake();
        $this->customer('a@example.com');
        $this->customer('b@example.com', false);

        $this->post(route('admin.email-campaigns.send'), $this->fields())->assertRedirect(route('admin.email-campaigns.index'));

        $send = EmailCampaign::sends()->sole();
        $this->assertSame(2, $send->recipients_total);
        $this->assertSame(EmailCampaign::QUEUED, $send->status);
        Queue::assertPushed(SendCampaignJob::class, fn ($job) => $job->campaignId === $send->id);
    }

    public function test_a_second_send_cannot_start_while_one_is_unfinished(): void
    {
        Queue::fake();
        $this->customer('a@example.com');
        $this->send('all', null, ['status' => EmailCampaign::SENDING]);

        $this->post(route('admin.email-campaigns.send'), $this->fields())->assertSessionHas('error');

        $this->assertSame(1, EmailCampaign::count());
        Queue::assertNothingPushed();
    }

    public function test_a_stalled_send_can_be_continued_and_a_running_one_cannot(): void
    {
        Queue::fake();
        $running = $this->send('all', null, ['status' => EmailCampaign::SENDING]);

        $this->post(route('admin.email-campaigns.continue', $running))->assertSessionHas('error');
        Queue::assertNothingPushed();

        $running->forceFill(['updated_at' => now()->subMinutes(10)])->saveQuietly();
        $this->post(route('admin.email-campaigns.continue', $running))->assertSessionHas('success');
        Queue::assertPushed(SendCampaignJob::class, 1);
    }

    public function test_the_count_follows_the_choice(): void
    {
        $this->customer('a@example.com');
        $this->customer('b@example.com', false);

        $this->getJson(route('admin.email-campaigns.recipient-count', ['audience_type' => 'all']))->assertJson(['count' => 2]);
        $this->getJson(route('admin.email-campaigns.recipient-count', ['audience_type' => 'subscribers']))->assertJson(['count' => 1]);
    }

    public function test_nobody_to_send_to_is_refused(): void
    {
        Queue::fake();

        $this->post(route('admin.email-campaigns.send'), $this->fields())->assertSessionHas('error');

        $this->assertSame(0, EmailCampaign::count());
    }

    public function test_the_test_email_goes_to_the_signed_in_admin_without_leaving_the_page(): void
    {
        Mail::fake();

        $this->postJson(route('admin.email-campaigns.test'), $this->fields())->assertOk()->assertJson(['ok' => true]);

        Mail::assertSent(CampaignMail::class, fn (CampaignMail $m) => $m->hasTo(auth()->user()->email));
    }

    public function test_the_customer_search_reaches_every_customer(): void
    {
        $this->customer('maria.santos@example.com', true, ['first_name' => 'Maria', 'last_name' => 'Santos']);

        $this->getJson(route('admin.email-campaigns.customers', ['q' => 'maria santos']))
            ->assertOk()->assertJsonPath('data.0.note', 'maria.santos@example.com');
        $this->getJson(route('admin.email-campaigns.products', ['q' => 'DEMO']))->assertOk()->assertJsonPath('data', []);
    }

    public function test_products_need_at_least_one_product(): void
    {
        $this->post(route('admin.email-campaigns.send'), $this->fields(['audience_type' => 'products']))
            ->assertSessionHasErrors('product_ids');
    }
}
