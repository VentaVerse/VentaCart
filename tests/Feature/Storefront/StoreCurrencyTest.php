<?php

namespace Tests\Feature\Storefront;

use App\Models\Currency;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Services\ThemeService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Amounts print in the store's own currency, never a hardcoded one, and an
 * order's amounts are not restated in the shopper's display currency: they
 * are what was charged.
 */
class StoreCurrencyTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;
    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'rate' => 1, 'is_default' => true, 'is_enabled' => true]);
        Currency::create(['code' => 'EUR', 'name' => 'Euro', 'symbol' => 'EUR ', 'rate' => 0.5, 'is_default' => false, 'is_enabled' => true]);

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.com',
            'password' => bcrypt('secret-password'),
        ]);
        $status = OrderStatus::create(['store_id' => 1, 'name' => 'Pending', 'sort_order' => 1, 'is_default' => true]);
        $this->order = Order::create([
            'order_status_id' => $status->id,
            'store_id' => 1, 'customer_id' => $this->customer->id, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.com', 'payment_method' => 'cod',
            'subtotal' => 1234.5, 'shipping_cost' => 150, 'total' => 1384.5,
        ]);
        OrderProduct::create([
            'order_id' => $this->order->id, 'name' => 'Demo Kettle', 'sku' => 'DEMO-001',
            'price' => 617.25, 'quantity' => 2, 'total' => 1234.5,
        ]);
    }

    public function test_the_order_pages_print_the_store_currency_unconverted(): void
    {
        $this->actingAs($this->customer, 'customer')->withUnencryptedCookie(ThemeService::CURRENCY_COOKIE, 'EUR');

        foreach ([
            route('checkout.confirmation', $this->order->id),
            route('account.orders.show', $this->order->id),
            route('account.orders'),
        ] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('$1,384.50', $html, $url);
            $this->assertStringNotContainsString('₱', $html, $url);
            $this->assertStringNotContainsString('EUR 692.25', $html, $url);
        }

        $this->assertStringContainsString('$1,234.50', $this->get(route('checkout.confirmation', $this->order->id))->getContent());
    }

    /**
     * A theme's currency choice writes the cookie in the browser, so it
     * arrives unencrypted. Encrypting it would make core read every choice
     * as missing and always show the default currency.
     */
    public function test_a_currency_cookie_written_by_the_browser_is_read_as_is(): void
    {
        Route::middleware('web')->get('/testing/active-currency', fn () => (string) app(ThemeService::class)->getActiveCurrency()?->code . ' ' . money(10));

        $this->withUnencryptedCookie(ThemeService::CURRENCY_COOKIE, 'EUR')->get('/testing/active-currency')->assertOk()->assertSeeText('EUR EUR 5.00');
    }

    public function test_a_currency_the_store_does_not_offer_falls_back_to_the_default(): void
    {
        Currency::create(['code' => 'GBP', 'name' => 'Pound Sterling', 'symbol' => 'GBP ', 'rate' => 0.4, 'is_default' => false, 'is_enabled' => false]);
        Route::middleware('web')->get('/testing/active-currency', fn () => (string) app(ThemeService::class)->getActiveCurrency()?->code . ' ' . money(10));

        foreach (['GBP', 'XYZ', '<b>'] as $code) {
            $this->app->forgetInstance(ThemeService::class);
            $this->withUnencryptedCookie(ThemeService::CURRENCY_COOKIE, $code)->get('/testing/active-currency')->assertOk()->assertSeeText('USD $10.00');
        }
    }

    public function test_the_sample_theme_and_core_views_name_no_currency(): void
    {
        $files = array_merge(
            File::allFiles(base_path('tests/fixtures/themes/sample')),
            File::allFiles(resource_path('views')),
        );

        foreach ($files as $file) {
            $text = $file->getContents();
            $this->assertStringNotContainsString('₱', $text, $file->getRelativePathname() . ' prints a hardcoded peso.');
            $this->assertDoesNotMatchRegularExpression('/[\'"]PHP[\'"]/', $text, $file->getRelativePathname() . ' names a hardcoded currency code.');
        }
    }

    public function test_a_currency_cookie_another_app_left_on_the_domain_is_not_the_shoppers_choice(): void
    {
        Route::middleware('web')->get('/testing/active-currency', fn () => (string) app(ThemeService::class)->getActiveCurrency()?->code . ' ' . money(10));

        $this->withUnencryptedCookies(['currency' => 'EUR'])->get('/testing/active-currency')->assertOk()->assertSeeText('USD $10.00');
        $this->app->forgetInstance(ThemeService::class);
        $this->withUnencryptedCookies(['currency' => 'USD', ThemeService::CURRENCY_COOKIE => 'EUR'])->get('/testing/active-currency')->assertOk()->assertSeeText('EUR EUR 5.00');
    }

    public function test_the_default_theme_writes_the_cookie_the_store_reads(): void
    {
        $script = resource_path('themes/default/js/ui/header.js');
        if (! is_file($script)) {
            $this->markTestSkipped('The default theme is not here.');
        }

        $this->assertStringContainsString('`' . ThemeService::CURRENCY_COOKIE . '=', (string) file_get_contents($script));
    }
}
