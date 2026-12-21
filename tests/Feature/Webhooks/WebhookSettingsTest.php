<?php

namespace Tests\Feature\Webhooks;

use App\Models\ApiSyncLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\Webhook;
use App\Models\WebhookDelivery;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Settings > API, Webhooks tab (adding one and seeing its secret once,
 * testing, a new secret, turning off and on, deleting, super admin only) and
 * the Log tab holding webhook deliveries beside the API calls.
 */
class WebhookSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    private function page(array $query = []): string
    {
        return route('admin.settings.section', ['section' => 'api', ...$query]);
    }

    private function webhook(array $overrides = []): Webhook
    {
        return Webhook::create(array_merge([
            'url' => 'https://sync.example.com/hooks',
            'events' => array_keys(Webhook::EVENTS),
            'secret' => Webhook::newSecret(),
        ], $overrides));
    }

    private function delivery(array $overrides = []): WebhookDelivery
    {
        return WebhookDelivery::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'url' => 'https://sync.example.com/hooks',
            'event' => 'order.placed',
            'order_id' => 1048,
            'attempt' => 1,
            'status' => WebhookDelivery::DELIVERED,
            'response_code' => 200,
            'response_time_ms' => 96,
        ], $overrides));
    }

    public function test_three_tabs_without_counts_and_the_webhooks_tab_opens_from_the_address(): void
    {
        $html = $this->get($this->page(['tab' => 'webhooks']))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/id="api-tab-keys"[^>]*>Keys<\/button>/', $html);
        $this->assertMatchesRegularExpression('/id="api-tab-webhooks"[^>]*aria-selected="true"[^>]*>Webhooks<\/button>/', $html);
        $this->assertMatchesRegularExpression('/id="api-tab-log"[^>]*>Log<\/button>/', $html);
        $this->assertStringNotContainsString('badge--count', $html);
        $this->assertMatchesRegularExpression('/id="api-panel-keys"[^>]*hidden/', $html);
        $this->assertStringContainsString('No webhooks yet', $html);
        $this->assertStringContainsString('action="' . route('admin.settings.webhooks.store') . '"', $html);
        $this->assertStringContainsString('Add webhook', $html);
    }

    public function test_adding_a_webhook_shows_its_secret_once_and_stores_it_encrypted(): void
    {
        $response = $this->post(route('admin.settings.webhooks.store'), [
            'url' => 'https://sync.example.com/hooks',
            'events' => ['order.placed', 'order.deleted'],
        ])->assertRedirect($this->page(['tab' => 'webhooks']));

        $webhook = Webhook::sole();
        $secret = $webhook->secret;
        $this->assertStringStartsWith('whsec_', $secret);
        $this->assertSame(['order.placed', 'order.deleted'], $webhook->events);
        $this->assertTrue($webhook->is_active);
        $raw = DB::table('webhooks')->value('secret');
        $this->assertNotSame($secret, $raw);
        $this->assertStringNotContainsString($secret, $raw);
        $response->assertSessionHas('new_webhook_secret', $secret);

        $this->get($this->page(['tab' => 'webhooks']))
            ->assertSee('Webhook added')->assertSee('data-new-webhook-secret', false)
            ->assertSee('It is shown only once.')
            ->assertSee($secret)
            ->assertSee('Orders placed, deleted');

        $this->get($this->page(['tab' => 'webhooks']))
            ->assertOk()
            ->assertSee('https://sync.example.com/hooks')
            ->assertDontSee($secret);
    }

    public function test_an_event_is_required_and_a_bad_address_is_refused(): void
    {
        $this->post(route('admin.settings.webhooks.store'), ['url' => 'https://sync.example.com/hooks'])
            ->assertSessionHasErrors(['events' => 'Choose at least one event for this webhook.']);

        foreach (['not an address', 'ftp://files.example.com/hooks', 'javascript:alert(1)', 'https://example.com/' . str_repeat('a', 2000)] as $url) {
            $this->post(route('admin.settings.webhooks.store'), ['url' => $url, 'events' => ['order.placed']])
                ->assertSessionHasErrors('url');
        }

        $this->post(route('admin.settings.webhooks.store'), ['url' => 'https://sync.example.com/hooks', 'events' => ['order.refunded']])
            ->assertSessionHasErrors('events.0');

        $this->assertDatabaseCount('webhooks', 0);
    }

    public function test_turning_off_and_on(): void
    {
        $webhook = $this->webhook();

        $this->post(route('admin.settings.webhooks.toggle', $webhook))->assertRedirect($this->page(['tab' => 'webhooks']));
        $this->assertFalse($webhook->fresh()->is_active);
        $this->get($this->page(['tab' => 'webhooks']))
            ->assertSee('Turn on')
            ->assertSee('<span class="badge badge--neutral">Off</span>', false)
            ->assertDontSee(route('admin.settings.webhooks.test', $webhook));

        $this->post(route('admin.settings.webhooks.toggle', $webhook));
        $this->assertTrue($webhook->fresh()->is_active);
        $this->get($this->page(['tab' => 'webhooks']))
            ->assertSee('Turn off')
            ->assertSee('<span class="badge badge--good">On</span>', false)
            ->assertSee(route('admin.settings.webhooks.test', $webhook));

        $webhook->update(['is_failing' => true]);
        $this->get($this->page(['tab' => 'webhooks']))->assertSee('<span class="badge badge--bad">Failing</span>', false);
    }

    public function test_a_new_secret_replaces_the_old_and_shows_once(): void
    {
        $webhook = $this->webhook();
        $old = $webhook->secret;

        $this->post(route('admin.settings.webhooks.rotate', $webhook))->assertRedirect($this->page(['tab' => 'webhooks']));

        $new = $webhook->fresh()->secret;
        $this->assertNotSame($old, $new);
        $this->assertStringStartsWith('whsec_', $new);
        $this->get($this->page(['tab' => 'webhooks']))->assertSee($new)->assertSee('New secret made');
    }

    public function test_send_a_test_sends_a_ping_and_says_so(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        $webhook = $this->webhook();

        $this->post(route('admin.settings.webhooks.test', $webhook))
            ->assertRedirect($this->page(['tab' => 'webhooks']))
            ->assertSessionHas('success', 'Test message sent. Its result shows in the Log tab.');

        Http::assertSentCount(1);
        $this->assertSame('ping', WebhookDelivery::sole()->event);

        $webhook->update(['is_active' => false]);
        $this->post(route('admin.settings.webhooks.test', $webhook))->assertSessionHas('error');
        Http::assertSentCount(1);
    }

    public function test_deleting_keeps_its_deliveries_in_the_log(): void
    {
        $webhook = $this->webhook();
        $this->delivery(['webhook_id' => $webhook->id]);

        $html = $this->get($this->page(['tab' => 'webhooks']))->getContent();
        $this->assertStringContainsString('Delete this webhook?', $html);
        $this->assertStringContainsString('The address stops getting messages at once. This cannot be undone.', $html);

        $this->delete(route('admin.settings.webhooks.destroy', $webhook))->assertRedirect($this->page(['tab' => 'webhooks']));

        $this->assertDatabaseCount('webhooks', 0);
        $this->assertNull(WebhookDelivery::sole()->webhook_id);
    }

    /** A webhook hands order events and a signing secret to another app, so only a super admin manages one. */
    public function test_only_a_super_admin_manages_webhooks(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::create(['name' => 'Everything', 'slug' => 'everything']);
        $role->permissions()->sync(Permission::pluck('id'));
        $this->actingAs(User::factory()->role('everything')->create());
        $webhook = $this->webhook();
        $secret = $webhook->secret;

        $this->get($this->page(['tab' => 'webhooks']))->assertOk();
        $this->post(route('admin.settings.webhooks.store'), ['url' => 'https://reports.example.com/hooks', 'events' => ['order.placed']])->assertRefused();
        $this->post(route('admin.settings.webhooks.test', $webhook))->assertRefused();
        $this->post(route('admin.settings.webhooks.rotate', $webhook))->assertRefused();
        $this->post(route('admin.settings.webhooks.toggle', $webhook))->assertRefused();
        $this->delete(route('admin.settings.webhooks.destroy', $webhook))->assertRefused();

        $webhook->refresh();
        $this->assertSame(1, Webhook::count());
        $this->assertTrue($webhook->is_active);
        $this->assertSame($secret, $webhook->secret);
        $this->assertDatabaseCount('webhook_deliveries', 0);
    }

    /** A receiver may put a token in the path, so only a super admin sees the whole address. */
    public function test_only_a_super_admin_sees_the_full_address(): void
    {
        $this->webhook(['url' => 'https://sync.example.com:8443/hooks/tok_demo_secret_path']);
        $this->delivery(['url' => 'https://sync.example.com:8443/hooks/tok_demo_secret_path']);

        $this->get($this->page(['tab' => 'webhooks']))
            ->assertOk()
            ->assertSee('https://sync.example.com:8443/hooks/tok_demo_secret_path');

        $this->seed(RolePermissionSeeder::class);
        $role = Role::create(['name' => 'Readers', 'slug' => 'readers']);
        $role->permissions()->sync(Permission::pluck('id'));
        $this->actingAs(User::factory()->role('readers')->create());

        foreach (['webhooks', 'log'] as $tab) {
            $html = $this->get($this->page(['tab' => $tab]))->assertOk()->getContent();
            $this->assertStringNotContainsString('tok_demo_secret_path', $html);
        }
        $this->get($this->page(['tab' => 'webhooks']))->assertSee('https://sync.example.com:8443/…');
        $this->get($this->page(['tab' => 'log']))->assertSee('sync.example.com');
    }

    public function test_the_log_lists_calls_and_deliveries_together_with_a_type_filter(): void
    {
        ApiSyncLog::create(['method' => 'GET', 'endpoint' => '/api/v1/orders/1048', 'status_code' => 200, 'response_time_ms' => 84]);
        $this->delivery();
        $this->delivery(['url' => 'https://reports.example.com/hooks', 'attempt' => 3, 'status' => WebhookDelivery::RETRYING, 'response_code' => 500]);
        $this->delivery(['url' => 'https://reports.example.com/hooks', 'order_id' => 1046, 'attempt' => 5, 'status' => WebhookDelivery::FAILED, 'response_code' => null]);
        $this->delivery(['event' => 'order.changed', 'order_id' => 1047]);
        $this->delivery(['event' => 'ping', 'order_id' => null]);

        $html = $this->get($this->page(['tab' => 'log']))->assertOk()->getContent();
        $this->assertStringContainsString('/api/v1/orders/1048', $html);
        $this->assertStringContainsString('<span class="badge badge--neutral">Webhook</span>', $html);
        $this->assertStringContainsString('Order #1048 placed', $html);
        $this->assertStringContainsString('Order #1047 changed', $html);
        $this->assertStringContainsString('Test message', $html);
        $this->assertStringContainsString('sync.example.com', $html);
        $this->assertStringContainsString('<span class="badge badge--warn">Failed, try 3 of 5</span>', $html);
        $this->assertStringContainsString('<span class="badge badge--bad">Failed after 5 tries</span>', $html);
        $this->assertStringContainsString('placeholder="Endpoint, SKU or order"', $html);
        $this->assertStringContainsString('<option value="" selected>API and webhooks</option>', $html);

        $api = $this->get($this->page(['tab' => 'log', 'type' => 'api']))->getContent();
        $this->assertStringContainsString('/api/v1/orders/1048', $api);
        $this->assertStringNotContainsString('Order #1048 placed', $api);

        $hooks = $this->get($this->page(['tab' => 'log', 'type' => 'webhooks']))->getContent();
        $this->assertStringNotContainsString('/api/v1/orders/1048', $hooks);
        $this->assertStringContainsString('Order #1047 changed', $hooks);

        // The method filter is the API's alone.
        $get = $this->get($this->page(['tab' => 'log', 'method' => 'GET']))->getContent();
        $this->assertStringContainsString('/api/v1/orders/1048', $get);
        $this->assertStringNotContainsString('Order #1047 changed', $get);
    }

    public function test_searching_an_order_number_finds_its_deliveries(): void
    {
        ApiSyncLog::create(['method' => 'PUT', 'endpoint' => '/api/v1/products/DEMO-001/qty', 'sku' => 'DEMO-001', 'status_code' => 200, 'response_time_ms' => 12]);
        $this->delivery(['order_id' => 1046]);
        $this->delivery(['order_id' => 1047, 'event' => 'order.changed']);

        foreach (['1046', '#1046'] as $search) {
            $html = $this->get($this->page(['tab' => 'log', 'search' => $search]))->getContent();
            $this->assertStringContainsString('Order #1046 placed', $html);
            $this->assertStringNotContainsString('Order #1047 changed', $html);
            $this->assertStringNotContainsString('DEMO-001', $html);
        }

        $html = $this->get($this->page(['tab' => 'log', 'search' => 'DEMO-001']))->getContent();
        $this->assertStringContainsString('/api/v1/products/DEMO-001/qty', $html);
        $this->assertStringNotContainsString('Order #1046', $html);
    }

    public function test_delete_all_clears_calls_and_deliveries(): void
    {
        ApiSyncLog::create(['method' => 'GET', 'endpoint' => '/api/v1/orders', 'status_code' => 200, 'response_time_ms' => 5]);
        $this->delivery();

        $html = $this->get($this->page(['tab' => 'log']))->getContent();
        $this->assertStringContainsString('Every logged API call and webhook delivery goes. This cannot be undone.', $html);

        $this->delete(route('admin.settings.api-log.destroy-all'))
            ->assertRedirect($this->page(['tab' => 'log']))
            ->assertSessionHas('success', '2 log(s) deleted.');

        $this->assertSame(0, ApiSyncLog::count());
        $this->assertSame(0, WebhookDelivery::count());
    }

    public function test_deliveries_are_recorded_with_the_log_api_calls_switch_off(): void
    {
        Http::fake(['*' => Http::response('', 200)]);
        \App\Models\Setting::updateOrCreate(['group' => 'api', 'key' => 'api_sync_log_enabled'], ['value' => '0']);

        $this->post(route('admin.settings.webhooks.test', $this->webhook()));

        $this->assertSame(1, WebhookDelivery::count());
        $this->get($this->page(['tab' => 'log']))->assertSee('Test message');
    }
}
