<?php

namespace Tests\Feature\Marketing;

use App\Models\OrderStatus;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\EmailCampaigns\Jobs\SendCampaignJob;
use Extensions\EmailCampaigns\Models\EmailCampaign;
use Extensions\EmailCampaigns\Models\EmailCampaignTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * The email campaign pages and the SMS gateway page, drawn with the admin UI kit: the campaign
 * list's rows and menus, the composer with Save draft and Send now (behind the kit's confirm) in
 * the header and Save as template in the overflow menu, the saved template record, and the SMS
 * page's tabs, one form and log. The writes are the same as before.
 */
class CampaignAndSmsAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        $manager->install('email-campaigns');
        $manager->install('sms-unisms');
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    public function test_the_campaign_list_is_a_kit_list(): void
    {
        $draft = EmailCampaign::create(['store_id' => 1, 'subject' => 'Weekend sale', 'audience_type' => 'all', 'status' => 'draft']);
        $sent = EmailCampaign::create(['store_id' => 1, 'subject' => 'New arrivals', 'audience_type' => 'all', 'status' => 'sent', 'sent_at' => now(), 'recipients_total' => 12]);

        $html = $this->get(route('admin.email-campaigns.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Email campaigns</h1>', $html);
        $this->assertStringContainsString('table--phone-cards', $html);
        $this->assertStringContainsString('action="'.route('admin.email-campaigns.duplicate', $sent).'"', $html);
        $this->assertStringContainsString('action="'.route('admin.email-campaigns.destroy', $draft).'"', $html);
        // A sent campaign is a record: it cannot be deleted from the list.
        $this->assertStringNotContainsString('action="'.route('admin.email-campaigns.destroy', $sent).'"', $html);
        $this->assertStringContainsString('href="'.route('admin.email-campaigns.templates.index').'"', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);
    }

    public function test_the_composer_has_save_draft_send_now_and_its_menu(): void
    {
        EmailCampaignTemplate::create(['store_id' => 1, 'name' => 'Monthly news', 'subject' => 'News', 'body' => '<p>Hi</p>']);

        $html = $this->get(route('admin.email-campaigns.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New campaign</h1>', $html);
        $this->assertStringContainsString('id="campaign-form"', $html);
        $this->assertMatchesRegularExpression('/form="campaign-form" name="action" value="draft"/', $html);
        $this->assertMatchesRegularExpression('/form="campaign-form" name="action" value="send"[^>]*data-confirm="Send this campaign now\?"/', $html);
        $this->assertStringContainsString('data-open="save-as-template"', $html);
        $this->assertStringContainsString('id="save-as-template"', $html);
        $this->assertStringContainsString('data-send-test', $html);
        $this->assertStringContainsString('data-from-template', $html);
        $this->assertStringContainsString('{unsubscribe_url}', $html);
        $this->assertStringNotContainsString('v-head', $html);
    }

    public function test_send_now_posts_action_send_and_queues(): void
    {
        Bus::fake();

        $this->post(route('admin.email-campaigns.store'), [
            'subject' => 'Weekend sale', 'body' => '<p>Hi</p>', 'audience_type' => 'all', 'action' => 'send',
        ])->assertRedirect(route('admin.email-campaigns.index'));

        Bus::assertDispatched(SendCampaignJob::class);
        $this->assertSame('queued', EmailCampaign::firstOrFail()->status);
    }

    public function test_a_sent_campaign_is_read_only_with_no_actions(): void
    {
        $sent = EmailCampaign::create(['store_id' => 1, 'subject' => 'New arrivals', 'audience_type' => 'all', 'status' => 'sent', 'sent_at' => now()]);

        $html = $this->get(route('admin.email-campaigns.edit', $sent))->assertOk()->getContent();

        $this->assertStringContainsString('Already sent.', $html);
        $this->assertMatchesRegularExpression('/<fieldset class="ec-lock"\s+disabled/', $html);
        $this->assertStringNotContainsString('value="send"', $html);
    }

    public function test_the_template_record(): void
    {
        $template = EmailCampaignTemplate::create(['store_id' => 1, 'name' => 'Monthly news', 'subject' => 'News', 'body' => '<p>Hi</p>']);

        $html = $this->get(route('admin.email-campaigns.templates.edit', $template))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Monthly news</h1>', $html);
        $this->assertStringContainsString('id="campaign-template-form"', $html);
        $this->assertMatchesRegularExpression('/id="campaign-template-more".*?action="'.preg_quote(route('admin.email-campaigns.templates.destroy', $template), '/').'"/s', $html);

        $html = $this->get(route('admin.email-campaigns.templates.index'))->assertOk()->getContent();
        $this->assertStringContainsString('data-template="'.$template->id.'"', $html);
    }

    public function test_the_sms_page_is_tabs_over_one_form_and_the_log(): void
    {
        OrderStatus::create(['store_id' => 1, 'name' => 'Shipped', 'sort_order' => 1]);

        $html = $this->get(route('admin.extensions.unisms.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">UniSMS</h1>', $html);
        $this->assertStringContainsString('data-tabs="tab"', $html);
        foreach (['settings', 'messages', 'log'] as $tab) {
            $this->assertStringContainsString('id="sms-panel-'.$tab.'"', $html);
        }
        $this->assertMatchesRegularExpression('/<form id="sms-form"[^>]*novalidate/', $html);
        $this->assertMatchesRegularExpression('/<button(?=[^>]*type="submit")(?=[^>]*form="sms-form")[^>]*>/', $html);
        $this->assertStringContainsString('name="sender_id"', $html);
        $this->assertStringContainsString('Nothing sent yet', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-smsbook', $html);

        // A refused save opens the tab of its first error.
        $this->from(route('admin.extensions.unisms.index'))->post(route('admin.extensions.unisms.update'), [
            'sender_id' => 'DEMO', 'templates' => [['title' => '', 'message' => '', 'status_id' => '']],
        ]);
        $html = $this->get(route('admin.extensions.unisms.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-tab="messages"[^>]*data-tab-start/s', $html);
    }
}
