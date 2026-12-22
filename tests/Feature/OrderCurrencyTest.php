<?php

namespace Tests\Feature;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\OrderStatus;
use App\Models\Store;
use App\Models\User;
use App\Services\ThemeService;
use App\Support\OrderEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * An order keeps the currency it was charged in. Changing the store's default
 * currency afterwards must not relabel what was already charged, and an
 * order's amounts are never converted: they are stored as charged.
 */
class OrderCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private OrderStatus $status;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Currency::create(['code' => 'PHP', 'name' => 'Philippine Peso', 'symbol' => '₱', 'rate' => 1, 'is_default' => true, 'is_enabled' => true]);
        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 0.02, 'is_default' => false, 'is_enabled' => true]);

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com',
            'password' => bcrypt('secret-password'),
        ]);
        $this->status = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1, 'is_default' => true]);
    }

    private function placeOrder(array $attributes = []): Order
    {
        $order = Order::create(array_merge([
            'store_id' => 1, 'customer_id' => $this->customer->id, 'order_status_id' => $this->status->id,
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com', 'phone' => '1',
            'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz', 'shipping_address_1' => '1 Mango St',
            'shipping_city' => 'Makati City', 'shipping_postcode' => '1200', 'payment_method' => 'cod',
            'subtotal' => 1500, 'shipping_cost' => 0, 'total' => 1500,
        ], $attributes));
        OrderProduct::create([
            'order_id' => $order->id, 'name' => 'Demo Kettle', 'sku' => 'DEMO-001',
            'price' => 750, 'quantity' => 2, 'total' => 1500,
        ]);

        return $order;
    }

    /** The store switches its default currency, as the currencies page does. */
    private function makeDefault(string $code): void
    {
        Currency::query()->update(['is_default' => false]);
        Currency::where('code', 'PHP')->update(['rate' => $code === 'PHP' ? 1 : 50]);
        Currency::where('code', 'USD')->update(['rate' => $code === 'USD' ? 1 : 0.02]);
        Currency::where('code', $code)->update(['is_default' => true]);
        app(ThemeService::class)->clearCache();
    }

    public function test_an_order_is_stamped_with_the_default_currency_when_placed(): void
    {
        $this->assertSame('PHP', $this->placeOrder()->fresh()->currency_code);

        $this->makeDefault('USD');

        $this->assertSame('USD', $this->placeOrder()->fresh()->currency_code);
    }

    public function test_a_request_payload_cannot_choose_the_currency(): void
    {
        $order = $this->placeOrder(['currency_code' => 'USD']);

        $this->assertSame('PHP', $order->fresh()->currency_code);
    }

    public function test_the_admin_order_pages_keep_the_currency_the_order_was_charged_in(): void
    {
        $order = $this->placeOrder();
        $this->makeDefault('USD');
        $admin = User::factory()->create();

        foreach ([route('admin.orders.show', $order), route('admin.orders.index')] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('₱1,500.00', $html, $url);
            $this->assertStringNotContainsString('$1,500.00', $html, $url);
            $this->assertStringNotContainsString('75,000.00', $html, $url.' converts nothing.');
        }

        // The edit form writes its own amounts with the order's symbol.
        $edit = $this->actingAs($admin)->get(route('admin.orders.edit', $order))->assertOk()->getContent();
        $this->assertStringContainsString('"storeSymbol":"\u20b1"', $edit);
    }

    public function test_the_customer_account_pages_keep_the_currency_the_order_was_charged_in(): void
    {
        $order = $this->placeOrder();
        $this->makeDefault('USD');

        foreach ([route('account.orders.show', $order), route('account.orders'), route('checkout.confirmation', $order->id)] as $url) {
            $html = $this->actingAs($this->customer, 'customer')->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('₱1,500.00', $html, $url);
            $this->assertStringNotContainsString('$1,500.00', $html, $url);
        }
    }

    public function test_the_order_email_keeps_the_currency_the_order_was_charged_in(): void
    {
        $order = $this->placeOrder();
        $this->makeDefault('USD');

        $data = OrderEmail::forCustomer($order->fresh());

        $this->assertSame('₱1,500.00', $data['order_total']);
        $this->assertSame('₱1,500.00', $data['subtotal']);
        $this->assertStringContainsString('₱750.00', $data['order_items']);
        $this->assertStringContainsString('₱1,500.00', $data['totals']);
        $this->assertStringNotContainsString('$', $data['totals'].$data['order_items']);
    }

    public function test_a_switched_off_currency_still_names_its_orders(): void
    {
        $order = $this->placeOrder();
        $this->makeDefault('USD');
        Currency::where('code', 'PHP')->update(['is_enabled' => false]);
        app(ThemeService::class)->clearCache();

        $this->assertSame('₱1,500.00', $order->fresh()->money(1500));
    }

    public function test_a_deleted_currency_shows_its_code_and_an_order_without_one_reads_in_the_default(): void
    {
        $order = $this->placeOrder();
        $this->makeDefault('USD');
        Currency::where('code', 'PHP')->delete();
        app(ThemeService::class)->clearCache();

        $this->assertSame('PHP 1,500.00', $order->fresh()->money(1500));

        DB::table('orders')->where('id', $order->id)->update(['currency_code' => null]);
        $this->assertSame('$1,500.00', $order->fresh()->money(1500));
        $this->assertSame('$1,500.00', order_money(1500, null));
    }

    public function test_the_api_names_the_order_currency(): void
    {
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->apiKey('erp-test-token');
        $order = $this->placeOrder();
        $this->makeDefault('USD');

        $this->withToken('erp-test-token')->getJson('/api/v1/orders/'.$order->id)->assertOk()
            ->assertJsonPath('currency', 'PHP')
            ->assertJsonPath('totals.total', '1500.00');

        $this->withToken('erp-test-token')->getJson('/api/v1/orders')->assertOk()
            ->assertJsonPath('data.0.currency', 'PHP');
    }

    private function migrate(): void
    {
        $migration = require database_path('migrations/2026_12_22_100000_add_currency_code_to_orders_table.php');
        $migration->up();
    }

    public function test_the_migration_fills_only_orders_without_a_currency_and_can_run_again(): void
    {
        $older = $this->placeOrder();
        $kept = $this->placeOrder();
        DB::table('orders')->where('id', $older->id)->update(['currency_code' => null]);
        DB::table('orders')->where('id', $kept->id)->update(['currency_code' => 'USD']);

        $this->migrate();

        $this->assertSame('PHP', DB::table('orders')->where('id', $older->id)->value('currency_code'));
        $this->assertSame('USD', DB::table('orders')->where('id', $kept->id)->value('currency_code'));

        $this->makeDefault('USD');
        $this->migrate();

        $this->assertSame('PHP', DB::table('orders')->where('id', $older->id)->value('currency_code'), 'A second run changes nothing.');
    }

    public function test_the_migration_leaves_orders_empty_when_the_store_has_no_currencies(): void
    {
        $order = $this->placeOrder();
        DB::table('orders')->update(['currency_code' => null]);
        DB::table('currencies')->delete();

        $this->migrate();

        $this->assertNull(DB::table('orders')->where('id', $order->id)->value('currency_code'));
    }
}
