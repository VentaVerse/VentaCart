<?php

namespace Tests\Feature\Storefront;

use App\Models\CartItem;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * The cart prices a line through the shared resolver with its Variation, so a Variation's own
 * special or discount reaches the shopper, and every other Variation keeps the rules for all
 * Variations.
 */
class CartVariationPricingTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    private ProductVariant $red;

    private ProductVariant $blue;

    private CustomerGroup $retail;

    private CustomerGroup $reseller;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(CustomerGroup::DEFAULT_ID_CACHE_KEY);

        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->retail = CustomerGroup::create(['store_id' => 1, 'name' => 'Retail', 'is_default' => true]);
        $this->reseller = CustomerGroup::create(['store_id' => 1, 'name' => 'Reseller']);

        $this->product = Product::create([
            'store_id' => 1, 'name' => 'Demo Shirt', 'slug' => 'demo-shirt', 'sku' => 'DEMO-001',
            'price' => 1000, 'quantity' => 20, 'is_active' => true, 'has_variants' => true,
        ]);
        $this->red = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 1000, 'quantity' => 10, 'is_active' => true]);
        $this->blue = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-BLUE', 'price' => 1200, 'quantity' => 10, 'is_active' => true]);
    }

    private function fresh(): Product
    {
        return Product::withoutGlobalScopes()->findOrFail($this->product->id);
    }

    public function test_a_variations_own_discount_prices_only_that_variation(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 950]);
        ProductDiscount::create(['product_id' => $this->product->id, 'variation_id' => $this->red->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 700]);

        $this->assertSame(700.0, CartService::resolvePrice($this->fresh(), $this->red, 1, $this->retail->id));
        // The all-Variations row keeps the blue one's 200 gap to the product price.
        $this->assertSame(1150.0, CartService::resolvePrice($this->fresh(), $this->blue, 1, $this->retail->id));
        $this->assertSame(950.0, CartService::resolvePrice($this->fresh(), null, 1, $this->retail->id));
    }

    public function test_a_group_special_for_one_variation_reaches_only_that_group(): void
    {
        ProductSpecial::create([
            'product_id' => $this->product->id, 'variation_id' => $this->blue->id, 'customer_group_id' => $this->reseller->id,
            'price_type' => 'percent', 'value' => 25, 'ends_at' => now()->addWeek(),
        ]);
        $line = new CartItem(['product_id' => $this->product->id, 'product_variant_id' => $this->blue->id, 'quantity' => 2, 'price' => 1200]);

        $this->assertSame(900.0, CartService::currentLinePrice($line, $this->reseller->id));
        $this->assertSame(1200.0, CartService::currentLinePrice($line, $this->retail->id));
        $this->assertSame('special', CartService::currentLineResolution($line, $this->reseller->id)?->source);
    }

    public function test_adding_to_the_cart_charges_the_variations_own_price(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'variation_id' => $this->red->id, 'min_quantity' => 3, 'price_type' => 'fixed', 'value' => 800]);

        $this->postJson(route('cart.add'), ['product_id' => $this->product->id, 'variant_id' => $this->red->id, 'quantity' => 3])
            ->assertOk();

        $this->assertSame('800.00', CartItem::where('product_variant_id', $this->red->id)->sole()->price);
    }
}
