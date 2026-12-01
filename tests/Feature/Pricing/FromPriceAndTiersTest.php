<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The "from" price over the buyable Variations, and each Variation's own quantity steps. */
class FromPriceAndTiersTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    public function test_from_is_the_lowest_buyable_variation_at_quantity_1(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('1000.00');
        PricingRows::variation($product, '1200.00', sku: 'DEMO-001-A');
        $cheap = PricingRows::variation($product, '900.00', sku: 'DEMO-001-B');
        PricingRows::variation($product, '100.00', false, 'DEMO-001-OFF');
        $this->special($product, 'fixed', '1000', $cheap);

        $resolver = app(PriceResolver::class);
        $this->assertSame('900.00', $resolver->fromPrice($this->productModel($product), null, $this->pricedAt())->price);

        $this->special($product, 'percent', '25');
        $this->assertSame('900.00', $resolver->fromPrice($this->productModel($product), null, $this->pricedAt())->price, 'Its own special replaces the all-Variations one.');

        $plain = PricingRows::product('300.00', 'DEMO-002');
        $this->assertSame('300.00', $resolver->fromPrice($this->productModel($plain), null, $this->pricedAt())->price);
    }

    public function test_each_variation_has_its_own_steps(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('100.00');
        $large = PricingRows::variation($product, '200.00', sku: 'DEMO-001-L');
        $this->discount($product, 'fixed', '80', null, 5);
        $this->discount($product, 'percent', '15', null, 10);
        $resolver = app(PriceResolver::class);

        $this->assertSame([['quantity' => 5, 'price' => '80.00']], $resolver->tiers($this->productModel($product), null, null, $this->pricedAt()));
        $this->assertSame(
            [['quantity' => 5, 'price' => '180.00'], ['quantity' => 10, 'price' => '170.00']],
            $resolver->tiers($this->productModel($product), $this->variationModel($large), null, $this->pricedAt()),
        );
    }
}
