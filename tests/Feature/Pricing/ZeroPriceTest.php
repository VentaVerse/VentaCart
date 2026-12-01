<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** A price of 0 is a price, or no price yet, as the app says. */
class ZeroPriceTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    public function test_unpriced_follows_the_setting(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('0.00');

        config(['pricing.allow_zero_price' => true]);
        $this->assertFalse($this->price($product)->unpriced);

        config(['pricing.allow_zero_price' => false]);
        $this->assertTrue($this->price($product)->unpriced);
        $this->assertSame('0.00', $this->price($product)->price);
    }

    public function test_an_unpriced_variation_never_shows_as_the_from_price(): void
    {
        $this->setUpPricedRules();
        config(['pricing.allow_zero_price' => false]);
        $product = PricingRows::product('500.00');
        PricingRows::variation($product, '0.00', sku: 'DEMO-001-FREE');
        PricingRows::variation($product, '650.00', sku: 'DEMO-001-BIG');

        $from = app(PriceResolver::class)->fromPrice($this->productModel($product), null, $this->pricedAt());

        $this->assertSame('650.00', $from->price);
        $this->assertFalse($from->unpriced);
    }
}
