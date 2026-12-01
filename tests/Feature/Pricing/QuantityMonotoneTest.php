<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceMath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** Buying more never costs more per item, whatever mix of rules a product holds. */
class QuantityMonotoneTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    public function test_the_unit_price_never_rises_with_the_quantity(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('1000.00');
        $red = PricingRows::variation($product, '1100.00');
        $group = PricingRows::group('Reseller');
        $this->discount($product, 'fixed', '950', null, 3);
        $this->discount($product, 'percent', '12', $group, 5);
        $this->discount($product, 'fixed', '990', null, 10);
        $this->discount($product, 'fixed', '1000', null, 7, $red);
        $this->special($product, 'percent', '3');

        foreach ([null, $red] as $variation) {
            foreach ([null, $group] as $buyer) {
                $last = PHP_INT_MAX;
                for ($quantity = 1; $quantity <= 12; $quantity++) {
                    $cents = PriceMath::cents(PriceMath::units($this->price($product, $buyer, $quantity, $variation)->price));
                    $this->assertLessThanOrEqual($last, $cents, "quantity {$quantity}");
                    $last = $cents;
                }
            }
        }
    }
}
