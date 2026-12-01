<?php

namespace Tests\Feature\Pricing;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** A special's window is inclusive to the second at both ends, on the store's clock. */
class PriceBoundariesTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    public function test_the_window_holds_its_first_and_last_second(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('1000.00');
        $this->special($product, 'fixed', '800', null, '2026-11-23 09:00', '2026-11-23 21:30');
        $at = fn (string $time) => Carbon::parse("2026-11-23 {$time}", 'Asia/Manila');

        $this->assertSame('1000.00', $this->price($product, at: $at('08:59:59'))->price);
        $this->assertSame('800.00', $this->price($product, at: $at('09:00:00'))->price);
        $this->assertSame('800.00', $this->price($product, at: $at('21:30:00'))->price);
        $this->assertSame('1000.00', $this->price($product, at: $at('21:30:01'))->price);
        // The same moment on another clock.
        $this->assertSame('800.00', $this->price($product, at: Carbon::parse('2026-11-23 13:30:00', 'UTC'))->price);
    }

    public function test_a_plain_date_covers_the_whole_day(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('1000.00');
        $special = $this->special($product, 'fixed', '800', null, '2026-11-23', '2026-11-23');

        $this->assertSame('2026-11-23 00:00:00', $special->getRawOriginal('starts_at'));
        $this->assertSame('2026-11-23 23:59:59', $special->getRawOriginal('ends_at'));
        $this->assertSame('800.00', $this->price($product, at: Carbon::parse('2026-11-23 23:59:59', 'Asia/Manila'))->price);
    }
}
