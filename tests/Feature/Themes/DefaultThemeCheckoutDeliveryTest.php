<?php

namespace Tests\Feature\Themes;

use App\Models\Cart;
use App\Models\Country;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CheckoutService;
use App\Services\ExtensionManager;
use App\Services\PaymentManager;
use App\Services\Shipping\ShippingQuoteService;
use App\Services\ThemeService;
use Extensions\ShippingFlatRate\Models\FlatShippingRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The checkout page of the theme VentaCart ships with tells the shopper when the
 * chosen address has no delivery option, where the address is chosen, and keeps
 * the way to payment closed until there is one.
 */
class DefaultThemeCheckoutDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $installsSampleTheme = false;

    private FlatShippingRate $rate;

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_dir(resource_path('themes/default'))) {
            $this->markTestSkipped('The default theme is not here.');
        }
        ShippingQuoteService::reset();
        PaymentManager::reset();

        config(['themes.bundled' => 'default']);
        $extensions = app(ExtensionManager::class);
        $extensions->install(ThemeService::registryName('default'));
        foreach (['shipping-flat-rate', 'payment-cod'] as $name) {
            $extensions->install($name);
        }
        $extensions->bootEnabled();
        app()->forgetInstance(ExtensionManager::class);
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'active_theme'], ['value' => 'default']);
        app(ThemeService::class)->clearCache();
        $this->withoutVite();

        $ph = Country::create(['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true]);
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test', 'password' => bcrypt('secret'),
        ]);
        $customer->addresses()->create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1 Demo Street',
            'country_id' => $ph->id, 'state' => 'Metro Manila', 'city' => 'Manila',
            'district' => 'Sampaloc', 'barangay' => 'Barangay 556', 'postcode' => '1008', 'telephone' => '9170000000',
            'is_default' => true,
        ]);
        $product = Product::create([
            'store_id' => 1, 'name' => 'Demo mug', 'slug' => 'demo-mug', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'is_active' => true,
        ]);
        Cart::create(['store_id' => 1, 'customer_id' => $customer->id])->items()->create([
            'product_id' => $product->id, 'name' => 'Demo mug', 'price' => 500, 'quantity' => 1,
        ]);
        $this->actingAs($customer, 'customer');

        $this->rate = FlatShippingRate::create(['name' => 'Standard Delivery', 'cost' => 150, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        ShippingQuoteService::reset();
        PaymentManager::reset();
        parent::tearDown();
    }

    public function test_an_address_with_no_delivery_option_is_told_so_and_cannot_continue(): void
    {
        $this->rate->update(['is_active' => false]);

        $html = $this->get(route('checkout.index'))->assertOk()->getContent();

        $this->assertStringContainsString(e(json_encode(CheckoutService::NO_DELIVERY_OPTION)), $html);
        $this->assertStringContainsString('role="alert" x-show="!showNewAddressForm && noDeliveryOption"', $html);
        $this->assertStringContainsString(':disabled="!canContinue"', $html);
        $this->assertStringContainsString(':disabled="!selectedPayment || !canContinue || placing || qtySaving > 0"', $html);
    }

    public function test_an_address_with_options_draws_them_and_no_message(): void
    {
        $html = $this->get(route('checkout.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Standard Delivery', $html);
        $this->assertStringNotContainsString(e(json_encode(CheckoutService::NO_DELIVERY_OPTION)), $html);
    }
}
