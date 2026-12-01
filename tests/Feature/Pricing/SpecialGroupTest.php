<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceModels;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** A special for one customer group prices that group only, and the lowest price still wins. */
class SpecialGroupTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
    }

    public function test_a_group_special_reaches_that_group_only(): void
    {
        $product = PricingRows::product('1000.00');
        $retail = PricingRows::group('Retail', true);
        $reseller = PricingRows::group('Reseller');
        $this->special($product, 'fixed', '700', group: $reseller);

        $this->assertSame('700.00', $this->price($product, $reseller)->price);
        $this->assertSame('1000.00', $this->price($product, $retail)->price);
        $this->assertSame('1000.00', $this->price($product)->price);
    }

    public function test_between_an_every_group_special_and_a_groups_own_the_lowest_wins(): void
    {
        $product = PricingRows::product('1000.00');
        $reseller = PricingRows::group('Reseller');
        $this->special($product, 'fixed', '900');
        $this->special($product, 'fixed', '950', group: $reseller);

        $this->assertSame('900.00', $this->price($product, $reseller)->price);
    }

    public function test_the_running_and_group_scopes_match_the_resolver(): void
    {
        $product = PricingRows::product('1000.00');
        $reseller = PricingRows::group('Reseller');
        $this->special($product, 'fixed', '900', start: '2026-11-01', end: '2026-11-30');
        $this->special($product, 'fixed', '800', start: '2026-12-01', end: '2026-12-31', group: $reseller);
        $model = PriceModels::model('product_special');

        $this->assertSame(['900.0000'], $model::runningAt($this->pricedAt())->forGroup(null)->pluck('value')->all());
        $this->assertSame(['900.0000'], $model::runningAt($this->pricedAt())->forGroup($reseller)->pluck('value')->all());
        $this->assertSame(['900.0000', '800.0000'], $model::forGroup($reseller)->orderBy('id')->pluck('value')->all());
    }
}
