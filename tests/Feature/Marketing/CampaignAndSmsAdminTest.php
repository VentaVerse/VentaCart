<?php

namespace Tests\Feature\Marketing;

use App\Models\OrderStatus;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/**
 * The Email page and the SMS gateway page, drawn with the admin UI kit: the Email page's send
 * behind the kit's confirm and its test send, and the SMS page's tabs, one form and log.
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

    public function test_the_email_page_is_one_kit_page_with_send_behind_a_confirm(): void
    {
        $html = $this->get(route('admin.email-campaigns.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Email</h1>', $html);
        $this->assertMatchesRegularExpression('/form="email-form"[^>]*data-confirm="Send this email\?"/', $html);
        $this->assertStringContainsString('data-send-test', $html);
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
