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
 * Buttons in the theme VentaCart ships with show that they are working
 * while the page waits on the server: the shared busy look, bound in the
 * markup or set by the theme's busy helper. Plain forms post without a
 * script of their own, so the helper can mark the pressed button.
 */
class DefaultThemeButtonFeedbackTest extends TestCase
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

    public function test_the_product_page_binds_add_to_cart_and_the_panel_buttons_to_the_busy_look(): void
    {
        $html = $this->get(route('product.show', 'demo-mug'))->assertOk()->getContent();

        $this->assertStringContainsString(':class="pending > 0 && \'is-busy\'" :aria-busy="pending > 0 ? \'true\' : null"', $html);
        $this->assertStringContainsString('href="' . route('cart.index') . '" data-busy-link>View cart</a>', $html);
        $this->assertStringContainsString('@click="checkout($event)"', $html);
        $this->assertStringContainsString(':class="{ \'is-busy\': isRemoving(line) }" :aria-busy="isRemoving(line) ? \'true\' : null"', $html);
        $this->assertStringContainsString('\'is-removing\': isRemoving(line)', $html);
    }

    public function test_the_cart_page_passes_the_pressed_checkout_button_and_marks_removals_and_variation_windows(): void
    {
        $this->signInWithCart();

        $html = $this->get(route('cart.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-fk="checkout" :disabled="!canCheckout" @click="checkout\(\$event\)"/', $html);
        $this->assertMatchesRegularExpression('/data-fk="checkout-bar" :disabled="!canCheckout" @click="checkout\(\$event\)"/', $html);
        $this->assertStringNotContainsString('@click="checkout()"', $html);
        $this->assertStringContainsString('\'is-removing\': isRemoving(line)', $html);
        $this->assertStringContainsString(':class="{ \'is-busy\': opening === line.id }"', $html);
        $this->assertStringContainsString(':class="{ \'is-busy\': sheet.saving }"', $html);
    }

    public function test_the_checkout_page_shows_quantities_and_coupons_as_working(): void
    {
        $this->signInWithCart();

        $response = $this->get(route('checkout.index'));
        if ($response->isRedirect()) {
            $this->markTestSkipped('The checkout sends this cart elsewhere first.');
        }
        $html = $response->assertOk()->getContent();

        $this->assertStringContainsString('class="order-summary-box" :class="{ \'is-updating\': qtySaving > 0 }"', $html);
        $this->assertStringContainsString(':class="{ \'is-updating\': isItemUpdating(item), \'is-removing\': isRemovingItem(item) }"', $html);
        $this->assertStringContainsString(':disabled="!selectedPayment || !selectedShipping || placing || qtySaving > 0"', $html);
    }

    public function test_the_sign_in_form_posts_without_a_script_of_its_own(): void
    {
        $html = $this->get(route('customer.login'))->assertOk()->getContent();

        $this->assertStringContainsString('<form method="POST" action="' . route('customer.login.submit') . '">', $html);
        $this->assertStringNotContainsString('submitLogin', $html);
    }
}
