<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceCandidate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** A Variation's own rows: its own fixed value as is, replacing only its all-Variations twin. */
class VariationRowsTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    private int $product;

    private int $red;

    private int $blue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPricedRules();
        $this->product = PricingRows::product('1000.00');
        $this->red = PricingRows::variation($this->product, '1200.00', sku: 'DEMO-001-RED');
        $this->blue = PricingRows::variation($this->product, '1400.00', sku: 'DEMO-001-BLUE');
    }

    public function test_an_own_fixed_value_is_the_price_and_all_variations_keep_their_gap(): void
    {
        $this->discount($this->product, 'fixed', '900');
        $this->discount($this->product, 'fixed', '1100', variation: $this->red);

        $this->assertSame('1100.00', $this->price($this->product, null, 1, $this->red)->price);
        $this->assertSame('1300.00', $this->price($this->product, null, 1, $this->blue)->price);
    }

    public function test_an_own_discount_replaces_its_twin_even_when_it_is_dearer(): void
    {
        $this->discount($this->product, 'fixed', '800', null, 5);
        $this->discount($this->product, 'fixed', '1150', null, 5, $this->red);

        $red = $this->price($this->product, null, 5, $this->red);

        $this->assertSame('1150.00', $red->price);
        $this->assertSame(PriceCandidate::REPLACED, $red->candidates[0]->reason);
        $this->assertFalse($red->allVariationsRule);
        $this->assertSame('1200.00', $this->price($this->product, null, 5, $this->blue)->price);
    }

    public function test_an_own_special_replaces_only_its_own_group_key(): void
    {
        $reseller = PricingRows::group('Reseller');
        $this->special($this->product, 'fixed', '900');
        $this->special($this->product, 'fixed', '1150', $this->red, group: $reseller);

        // The reseller's own Variation special does not take the every-group sale away.
        $this->assertSame('1100.00', $this->price($this->product, $reseller, 1, $this->red)->price);

        $this->special($this->product, 'fixed', '1180', $this->red);
        $this->assertSame('1180.00', $this->price($this->product, null, 1, $this->red)->price);
    }

    public function test_another_variations_rows_are_not_read(): void
    {
        $this->special($this->product, 'fixed', '500', $this->blue);

        $this->assertSame('1200.00', $this->price($this->product, null, 1, $this->red)->price);
        $this->assertSame('1000.00', $this->price($this->product)->price);
    }
}
