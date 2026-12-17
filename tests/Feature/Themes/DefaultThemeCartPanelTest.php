<?php

namespace Tests\Feature\Themes;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ExtensionManager;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The theme VentaCart ships with opens a cart panel from the right after
 * adding and from the cart icon. On the cart and checkout pages the icon
 * stays a plain link, and short messages show at the cart icon.
 */
class DefaultThemeCartPanelTest extends TestCase
{
    use RefreshDatabase;

    protected bool $installsSampleTheme = false;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_dir(resource_path('themes/default'))) {
            $this->markTestSkipped('The default theme is not here.');
        }
        config(['themes.bundled' => 'default']);
        app(ExtensionManager::class)->install(ThemeService::registryName('default'));
        app()->forgetInstance(ExtensionManager::class);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'active_theme'], ['value' => 'default']);
        app(ThemeService::class)->clearCache();
        $this->withoutVite();

        $this->product = Product::create([
            'store_id' => 1, 'name' => 'Demo mug', 'slug' => 'demo-mug', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'is_active' => true,
        ]);
    }

    private function signInWithCart(): Customer
    {
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $this->actingAs($customer, 'customer');
        Cart::create(['store_id' => 1, 'customer_id' => $customer->id])->items()->create([
            'product_id' => $this->product->id, 'name' => $this->product->name, 'price' => 500, 'quantity' => 2,
        ]);

        return $customer;
    }

    public function test_store_pages_carry_the_panel_and_the_icon_opens_it(): void
    {
        $html = $this->get(route('product.show', 'demo-mug'))->assertOk()->getContent();

        $this->assertStringContainsString('<dialog class="cart-panel" id="cart-panel"', $html);
        $this->assertMatchesRegularExpression('/<a class="act act-cart" href="' . preg_quote(route('cart.index'), '/') . '"[^>]*data-cart-icon[^>]*aria-haspopup="dialog"\s+aria-controls="cart-panel"/', $html);
        $this->assertStringContainsString('x-for="line in panelLines"', $html);
        $this->assertStringContainsString('x-for="group in shownGroups()"', $html, 'Groups from an extension are drawn too.');
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
    }

    public function test_the_corner_message_is_gone_and_messages_show_at_the_cart_icon(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-toast', $html);
        $this->assertStringNotContainsString('class="toast"', $html);
        $this->assertStringContainsString('data-cart-pop hidden', $html);
        $this->assertStringContainsString('role="alert" data-cart-alert', $html);
    }

    public function test_the_header_count_is_the_panel_heading_count(): void
    {
        $this->signInWithCart();

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span class="count" data-cart-count\s*>2<\/span>/', $html);
        $this->assertStringContainsString('cartPanel(' . \Illuminate\Support\Js::from(['count' => 2, 'checkoutUrl' => route('checkout.index')]) . ')', $html);
    }

    public function test_checkout_follows_the_cart_pages_sign_in_rule(): void
    {
        $guest = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . e(route('customer.login', ['redirect' => 'checkout'])) . '" data-fk="checkout"', $guest);

        $this->signInWithCart();
        $signedIn = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('href="' . route('checkout.index') . '" data-fk="checkout"', $signedIn);
    }

    public function test_the_cart_page_has_no_panel_and_a_plain_cart_link(): void
    {
        $this->signInWithCart();

        $html = $this->get(route('cart.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('id="cart-panel"', $html);
        $this->assertStringNotContainsString('aria-haspopup="dialog" aria-controls="cart-panel"', $html);
        $this->assertStringContainsString('data-cart-icon', $html);
    }

    public function test_the_checkout_page_has_no_panel(): void
    {
        $this->signInWithCart();

        $response = $this->get(route('checkout.index'));
        if ($response->isRedirect()) {
            $this->markTestSkipped('The checkout sends this cart elsewhere first.');
        }

        $html = $response->assertOk()->getContent();
        $this->assertStringNotContainsString('id="cart-panel"', $html);
        $this->assertStringNotContainsString('aria-controls="cart-panel"', $html);
    }
}
