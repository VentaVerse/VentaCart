<?php

namespace Tests\Feature\Storefront;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Support\Pricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * A special for one customer group shows on the storefront to that group's customers only, and
 * a special for one Variation shows on that Variation only, as the cart charges them.
 */
class DisplayPriceGroupSpecialTest extends TestCase
{
    use RefreshDatabase;

    private CustomerGroup $reseller;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(CustomerGroup::DEFAULT_ID_CACHE_KEY);
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $this->reseller = CustomerGroup::create(['store_id' => 1, 'name' => 'Reseller']);
        $this->product = Product::create(['store_id' => 1, 'name' => 'Demo Lamp', 'slug' => 'demo-lamp', 'sku' => 'DEMO-001', 'price' => 1000, 'quantity' => 5, 'is_active' => true]);
    }

    private function signIn(): void
    {
        $this->actingAs(Customer::create([
            'store_id' => 1, 'customer_group_id' => $this->reseller->id, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.test', 'password' => bcrypt('secret-password'),
        ]), 'customer');
    }

    public function test_a_group_special_shows_to_that_group_only(): void
    {
        $end = now()->addDays(3)->startOfMinute();
        ProductSpecial::create(['product_id' => $this->product->id, 'customer_group_id' => $this->reseller->id, 'price_type' => 'fixed', 'value' => 700, 'ends_at' => $end]);

        $guest = Pricing::display($this->product->fresh());
        $this->assertSame(1000.0, $guest->price);
        $this->assertFalse($guest->isSpecial());

        $this->signIn();
        $reseller = Pricing::display($this->product->fresh());
        $this->assertSame(700.0, $reseller->price);
        $this->assertTrue($reseller->isSpecial());
        $this->assertSame($end->format('Y-m-d H:i:s'), $reseller->endsAt->format('Y-m-d H:i:s'));
    }

    public function test_a_variation_special_shows_on_that_variation_only(): void
    {
        $red = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 1000, 'quantity' => 5, 'is_active' => true]);
        $blue = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-BLUE', 'price' => 1100, 'quantity' => 5, 'is_active' => true]);
        ProductSpecial::create(['product_id' => $this->product->id, 'variation_id' => $red->id, 'price_type' => 'percent', 'value' => 10, 'ends_at' => now()->addWeek()]);

        $this->assertSame(900.0, Pricing::display($this->product->fresh(), $red->id)->price);
        $this->assertSame(1100.0, Pricing::display($this->product->fresh(), $blue->id)->price);
        $this->assertSame(1000.0, Pricing::display($this->product->fresh())->price);
    }
}
