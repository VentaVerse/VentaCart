<?php

namespace Tests\Feature\Pricing;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\PricingAdapters\StoreCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The store's catalog as the pricing module reads it. */
class StoreCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_prices_variations_and_labels(): void
    {
        $catalog = app(PricedCatalog::class);
        $this->assertInstanceOf(StoreCatalog::class, $catalog);

        $id = PricingRows::product('1000.50');
        $blue = PricingRows::variation($id, '1100.00', true, 'DEMO-001-BLUE');
        $red = PricingRows::variation($id, '1200.00', true, 'DEMO-001-RED');
        PricingRows::variation($id, '900.00', false, 'DEMO-001-OFF');
        $product = Product::withoutGlobalScopes()->findOrFail($id);

        $this->assertSame('1000.5000', $catalog->productPrice($product));
        $this->assertSame('1000.5000', $catalog->regularPrice($product, null));
        $this->assertSame('1200.0000', $catalog->regularPrice($product, ProductVariant::findOrFail($red)));
        $this->assertSame([$blue, $red], $catalog->variations($product)->pluck('id')->all());
        $this->assertSame('DEMO-001-BLUE', $catalog->variationLabel(ProductVariant::findOrFail($blue)));
    }
}
