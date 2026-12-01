<?php

namespace Tests\Feature\Pricing;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Pricing\PriceModels;
use Tests\TestCase;

/** The store's pricing settings and model map. */
class PricingConfigTest extends TestCase
{
    public function test_the_store_values(): void
    {
        $this->assertSame(Product::class, PriceModels::model('product'));
        $this->assertSame(ProductVariant::class, PriceModels::model('variation'));
        $this->assertSame(CustomerGroup::class, PriceModels::model('customer_group'));
        $this->assertSame(ProductSpecial::class, PriceModels::model('product_special'));
        $this->assertSame(ProductDiscount::class, PriceModels::model('product_discount'));
        $this->assertSame(User::class, PriceModels::model('user'));

        // A sale is never left on by accident.
        $this->assertTrue(PriceModels::specialEndRequired());
        $this->assertTrue(PriceModels::allowZeroPrice());
        $this->assertSame(50, PriceModels::maxRulesPerList());
        $this->assertSame(10, PriceModels::summaryTiers());
        $this->assertSame(2000, PriceModels::summaryCells());
    }

    public function test_the_store_models_keep_four_places(): void
    {
        $this->assertSame('decimal:4', (new ProductSpecial)->getCasts()['value']);
        $this->assertSame('decimal:4', (new ProductDiscount)->getCasts()['value']);
        $this->assertSame('integer', (new ProductDiscount)->getCasts()['min_quantity']);
    }
}
