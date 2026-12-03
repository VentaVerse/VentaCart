<?php

namespace Tests\Feature\Marketing;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\ExtensionManager;
use Extensions\StockAlerts\Models\StockNotification;
use Extensions\StoreCredit\Models\CustomerTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The stock alerts page, the store credit settings and ledger, and the ERP sync page, drawn with
 * the admin UI kit. Stock alerts: figures, tabs, the waitlist with the kit's bulk bar, and the
 * template form. Store credit: one settings sheet and a kit list. ERP sync: the keys as a kit
 * list, the new key and logging forms, and the logging switch read from what is saved.
 */
class ExtensionSettingsPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $manager = app(ExtensionManager::class);
        foreach (['stock-alerts', 'store-credit', 'erp-sync'] as $name) {
            $manager->install($name);
        }
        $manager->bootEnabled();
        $this->actingAs(User::factory()->create());
    }

    public function test_stock_alerts_has_figures_tabs_a_bulk_waitlist_and_the_template_form(): void
    {
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10]);
        $alert = StockNotification::create(['product_id' => $product->id, 'name' => 'Maria Santos', 'email' => 'maria@example.test', 'status' => 'waiting']);

        $html = $this->get(route('admin.stock-notifications.index'))->assertOk()->getContent();

        $this->assertSame(3, substr_count($html, 'class="stat__label"'));
        $this->assertStringContainsString('data-tabs="tab"', $html);
        foreach (['waitlist', 'notified', 'template'] as $tab) {
            $this->assertStringContainsString('id="alerts-panel-'.$tab.'"', $html);
        }
        $this->assertStringContainsString('data-bulk-scope', $html);
        $this->assertMatchesRegularExpression('/name="ids\[\]" value="'.$alert->id.'"[^>]*form="alerts-bulk-delete"[^>]*data-row-check/', $html);
        $this->assertStringContainsString('action="'.route('admin.stock-notifications.bulk-delete').'"', $html);
        $this->assertStringContainsString('action="'.route('admin.stock-notifications.destroy', $alert).'"', $html);
        $this->assertStringContainsString('id="stock-template-form"', $html);
        $this->assertStringContainsString('{product_name}', $html);
        $this->assertStringNotContainsString('v-head', $html);
        $this->assertStringNotContainsString('v-table', $html);

        $this->post(route('admin.stock-notifications.bulk-delete'), ['ids' => [$alert->id]])->assertRedirect();
        $this->assertModelMissing($alert);
        $this->post(route('admin.stock-notifications.bulk-delete'), ['ids' => 'not-a-list'])->assertRedirect();
    }

    public function test_store_credit_settings_and_ledger_are_kit_pages(): void
    {
        $html = $this->get(route('admin.store-credit.index'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Store credit</h1>', $html);
        $this->assertStringContainsString('id="store-credit-settings-form"', $html);
        $this->assertStringContainsString('name="settings[store_credit_sort_order]"', $html);
        $this->assertStringContainsString('href="'.route('admin.store-credit.ledger').'"', $html);
        $this->assertStringNotContainsString('v-head', $html);

        $customer = Customer::create(['store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret', 'enabled' => true]);
        CustomerTransaction::create(['customer_id' => $customer->id, 'description' => 'Goodwill credit', 'amount' => 150]);

        $html = $this->get(route('admin.store-credit.ledger'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">Store credit ledger</h1>', $html);
        $this->assertStringContainsString('Goodwill credit', $html);
        $this->assertStringContainsString('+150.00', $html);
        $this->assertStringContainsString('class="pager"', $html);

        $this->get(route('admin.store-credit.ledger', ['search' => 'nobody-like-this']))->assertOk()->assertSee('No entries match');
    }

    public function test_erp_sync_lists_keys_and_reads_the_saved_logging_switch(): void
    {
        $html = $this->get(route('admin.erp-sync.settings'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">ERP sync</h1>', $html);
        $this->assertStringContainsString('id="api-key-form"', $html);
        $this->assertStringContainsString('No keys yet', $html);
        $this->assertMatchesRegularExpression('/name="groups\[api\]\[api_sync_log_enabled\]" value="1"\s+checked/', $html);
        $this->assertStringNotContainsString('v-head', $html);

        Setting::updateOrCreate(['group' => 'api', 'key' => 'api_sync_log_enabled'], ['value' => '0']);
        $html = $this->get(route('admin.erp-sync.settings'))->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/name="groups\[api\]\[api_sync_log_enabled\]" value="1"\s+checked/', $html);
    }
}
