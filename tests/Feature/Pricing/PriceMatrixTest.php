<?php

namespace Tests\Feature\Pricing;

use App\Support\Pricing\PriceMatrix;
use App\Support\Pricing\PriceMatrixLowered;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Pricing\Fixtures\PricedRules;
use Tests\Feature\Pricing\Fixtures\PricingRows;
use Tests\TestCase;

/** The numbers check around a move: every cell priced before, then compared with the resolver. */
class PriceMatrixTest extends TestCase
{
    use PricedRules;
    use RefreshDatabase;

    public function test_it_captures_every_row_group_and_quantity_and_names_a_fall(): void
    {
        $this->setUpPricedRules();
        $product = PricingRows::product('1000.00');
        PricingRows::variation($product, '1100.00');
        PricingRows::variation($product, '900.00', false, 'DEMO-001-OFF');
        $group = PricingRows::group('Reseller');
        $matrix = app(PriceMatrix::class);

        $captured = $matrix->capture(
            fn (Model $p, ?Model $v, ?int $g, int $q): string => $v === null ? '1000.00' : '1100.00',
            [$group],
            fn (Model $p): array => [5],
        );

        // The product row and one buyable Variation, for the group and none, at 1 and 5.
        $this->assertCount(8, $captured);
        $this->assertSame(['checked' => 8, 'higher' => []], $matrix->compare($captured, $this->pricedAt()));

        $this->discount($product, 'fixed', '950', $group, 5);
        try {
            $matrix->compare($captured, $this->pricedAt());
            $this->fail('A fall was not caught.');
        } catch (PriceMatrixLowered $e) {
            $this->assertSame('DEMO-001, group Reseller, quantity 5: 1000.00 before, 950.00 after', $e->lowered[0]);
            $this->assertCount(2, $e->lowered);
        }
    }
}
