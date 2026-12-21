<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\ApiSyncLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Settings > API: the Keys tab (the keys, making one and seeing it once, deleting one) and the
 * Log tab (the logging switch, the calls with their filters, deleting them all), and the
 * addresses the keys page and the log had before.
 */
class ApiSettingsPageTest extends TestCase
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

    public function test_the_page_sits_in_settings_with_both_tabs(): void
    {
        $html = $this->get($this->page())->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">API</h1>', $html);
        $this->assertStringContainsString('data-tabs="tab"', $html);
        $this->assertMatchesRegularExpression('/id="api-tab-keys"[^>]*aria-selected="true"/', $html);
        $this->assertMatchesRegularExpression('/id="api-tab-log"[^>]*aria-selected="false"/', $html);
        $this->assertMatchesRegularExpression('/id="api-panel-log"[^>]*hidden/', $html);
        // The settings list marks API as the open row.
        $this->assertMatchesRegularExpression('#href="'.preg_quote($this->page(), '#').'"\s+class="set-row is-active"#', $html);

        $log = $this->get($this->page(['tab' => 'log']))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/id="api-tab-log"[^>]*aria-selected="true"/', $log);
        $this->assertMatchesRegularExpression('/id="api-panel-keys"[^>]*hidden/', $log);
    }

    public function test_with_no_keys_the_keys_tab_says_so_and_offers_the_form(): void
    {
        $html = $this->get($this->page())->assertOk()->getContent();

        $this->assertStringContainsString('No keys yet', $html);
        $this->assertStringContainsString('<span class="badge badge--count">0</span>', $html);
        $this->assertStringContainsString('id="api-key-form"', $html);
        $this->assertStringContainsString('action="'.route('admin.settings.api-keys.store').'"', $html);
        $this->assertStringNotContainsString('Read has no endpoint yet', $html);
    }

    /** The Catalog area reads Catalog on screen; the ability it saves stays `catalogue`. */
    public function test_the_areas_read_in_us_english_and_keep_their_stored_names(): void
    {
        $html = $this->get($this->page())->assertOk()->getContent();

        foreach (['Catalog', 'Orders', 'Fulfillment', 'Reviews'] as $label) {
            $this->assertStringContainsString('<legend class="label">'.$label.'</legend>', $html);
        }
        $this->assertStringNotContainsString('Catalogue', $html);
        $this->assertStringContainsString('name="abilities[catalogue][]"', $html);
    }

    public function test_the_page_lists_keys_by_prefix_and_never_the_secret(): void
    {
        [$key, $secret] = ApiKey::issue('Reporting', ['orders' => ['read'], 'catalogue' => ['read', 'write']]);

        $this->get($this->page())
            ->assertOk()
            ->assertSee('Reporting')
            ->assertSee($key->prefix)
            ->assertSee('Catalog read and write, Orders read')
            ->assertSee('<span class="badge badge--count">1</span>', false)
            ->assertSee('action="'.route('admin.settings.api-keys.destroy', $key).'"', false)
            ->assertDontSee(substr($secret, 20), false);
    }

    public function test_a_new_key_is_shown_once_and_only_once(): void
    {
        $this->post(route('admin.settings.api-keys.store'), [
            'label' => 'Warehouse',
            'abilities' => ['catalogue' => ['read'], 'fulfillment' => ['read', 'write']],
        ])->assertRedirect($this->page());

        $secret = session('new_api_key');
        $this->assertNotNull($secret);
        $this->assertStringStartsWith('vnt_', $secret);

        $key = ApiKey::where('label', 'Warehouse')->first();
        $this->assertSame(['catalogue' => ['read'], 'fulfillment' => ['read', 'write']], $key->abilities);

        // The flash survives exactly one request, and that request is the
        // page you land on: it must show the secret there.
        $this->get($this->page())->assertOk()->assertSee($secret, false)->assertSee('data-new-key', false);

        // Come back a second time and it is gone for good, because only a
        // fingerprint of it was ever stored.
        $this->get($this->page())->assertOk()->assertDontSee($secret, false);
    }

    /** A key permitted nothing would look like a working key and do nothing. */
    public function test_a_key_with_no_permissions_is_refused(): void
    {
        $this->post(route('admin.settings.api-keys.store'), ['label' => 'Empty'])
            ->assertRedirect($this->page());

        $this->assertSame('Choose at least one permission for this key.', session('error'));
        $this->assertSame(0, ApiKey::count());
    }

    public function test_a_key_can_be_deleted(): void
    {
        [$key] = ApiKey::issue('Old integration', ['orders' => ['read']]);

        $this->delete(route('admin.settings.api-keys.destroy', $key))->assertRedirect($this->page());

        $this->assertSame(0, ApiKey::count());
    }

    /** Keys hand out access to the store, so only a super admin makes or deletes one. */
    public function test_only_a_super_admin_makes_or_deletes_keys(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $role = Role::create(['name' => 'Everything', 'slug' => 'everything']);
        $role->permissions()->sync(Permission::pluck('id'));
        $this->actingAs(User::factory()->role('everything')->create());
        [$key] = ApiKey::issue('Reporting', ['orders' => ['read']]);

        $this->get($this->page())->assertOk();
        $this->post(route('admin.settings.api-keys.store'), ['label' => 'Demo', 'abilities' => ['orders' => ['read']]])->assertRefused();
        $this->delete(route('admin.settings.api-keys.destroy', $key))->assertRefused();

        $this->assertSame(1, ApiKey::count());
    }

    public function test_the_log_tab_reads_the_saved_logging_switch_and_saves_back_to_itself(): void
    {
        $html = $this->get($this->page(['tab' => 'log']))->assertOk()->getContent();
        $this->assertStringContainsString('id="api-log-form"', $html);
        $this->assertStringContainsString('Log API calls', $html);
        $this->assertMatchesRegularExpression('/name="groups\[api\]\[api_sync_log_enabled\]" value="1"\s+checked/', $html);
        $this->assertStringContainsString('name="_redirect" value="'.e($this->page(['tab' => 'log'])).'"', $html);

        $this->post(route('admin.settings.update'), [
            'groups' => ['api' => ['api_sync_log_enabled' => '0']],
            '_redirect' => $this->page(['tab' => 'log']),
        ])->assertRedirect($this->page(['tab' => 'log']));
        $this->assertSame('0', Setting::where('group', 'api')->where('key', 'api_sync_log_enabled')->value('value'));

        $html = $this->get($this->page(['tab' => 'log']))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="groups\[api\]\[api_sync_log_enabled\]" value="1"\s+checked/', $html);
    }

    public function test_the_log_tab_lists_calls_and_keeps_its_filters(): void
    {
        ApiSyncLog::create(['method' => 'PUT', 'endpoint' => '/api/v1/products/DEMO-001/qty', 'sku' => 'DEMO-001', 'status_code' => 200, 'response_time_ms' => 12, 'ip_address' => '192.0.2.10']);
        ApiSyncLog::create(['method' => 'POST', 'endpoint' => '/api/v1/orders', 'sku' => null, 'status_code' => 422, 'response_time_ms' => 9]);

        $this->get($this->page(['tab' => 'log']))
            ->assertOk()
            ->assertSee('/api/v1/products/DEMO-001/qty')
            ->assertSee('/api/v1/orders')
            ->assertSee('192.0.2.10')
            ->assertSee('Delete all logs')
            ->assertSee('action="'.route('admin.settings.api-log.destroy-all').'"', false);

        $this->get($this->page(['tab' => 'log', 'status' => 422]))
            ->assertOk()
            ->assertSee('/api/v1/orders')
            ->assertDontSee('DEMO-001');

        $this->get($this->page(['tab' => 'log', 'search' => 'DEMO-001']))
            ->assertOk()
            ->assertSee('/api/v1/products/DEMO-001/qty')
            ->assertDontSee('/api/v1/orders');

        $this->get($this->page(['tab' => 'log', 'method' => 'DELETE']))
            ->assertOk()
            ->assertSee('No calls match these filters');
    }

    public function test_with_no_calls_the_log_tab_says_so(): void
    {
        $this->get($this->page(['tab' => 'log']))
            ->assertOk()
            ->assertSee('No calls logged yet')
            ->assertDontSee('Delete all logs');
    }

    public function test_delete_all_empties_the_log_and_returns_to_the_log_tab(): void
    {
        ApiSyncLog::create(['method' => 'GET', 'endpoint' => '/api/v1/orders', 'status_code' => 200, 'response_time_ms' => 5]);
        ApiSyncLog::create(['method' => 'GET', 'endpoint' => '/api/v1/brands', 'status_code' => 200, 'response_time_ms' => 5]);

        $this->delete(route('admin.settings.api-log.destroy-all'))
            ->assertRedirect($this->page(['tab' => 'log']))
            ->assertSessionHas('success', '2 log(s) deleted.');

        $this->assertSame(0, ApiSyncLog::count());
    }

    public function test_the_earlier_addresses_land_on_the_api_page(): void
    {
        $admin = '/'.config('admin.prefix', 'admin');

        $this->get($admin.'/extensions/erp-sync')->assertRedirect($this->page())->assertStatus(301);
        $this->get($admin.'/settings/api-logs?status=422')->assertRedirect($this->page(['tab' => 'log', 'status' => 422]))->assertStatus(301);
        $this->get($admin.'/api-sync-logs')->assertRedirect($this->page(['tab' => 'log']))->assertStatus(301);
        $this->get(route('admin.settings.index', ['tab' => 'api']))->assertRedirect($this->page());
    }

    public function test_settings_search_finds_the_api_page_and_logs_no_longer_claims_it(): void
    {
        $nav = collect(config('admin-settings-nav'))->flatMap(fn (array $group) => $group['items'])->keyBy('key');

        $this->assertSame('API', $nav['api']['label']);
        $this->assertSame('key', $nav['api']['icon']);
        foreach (['api', 'keys', 'token', 'log', 'erp'] as $word) {
            $this->assertContains($word, $nav['api']['keywords']);
        }
        $this->assertNotContains('api', $nav['logs']['keywords']);
        $this->assertNotContains('erp', $nav['logs']['keywords']);

        $access = collect(config('admin-settings-nav'))->firstWhere('label', 'Access');
        $this->assertSame(['users', 'user-groups', 'api', 'security'], array_column($access['items'], 'key'));
    }
}
