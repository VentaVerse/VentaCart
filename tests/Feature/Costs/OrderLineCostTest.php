<?php

namespace Tests\Feature\Costs;

use App\Support\Costs\OrderLineCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The unit cost an order line records when it is written. */
class OrderLineCostTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_variation_line_takes_the_variations_own_cost(): void
    {
        $product = CostRows::product('1000.00');
        $red = CostRows::variation($product, '1000.00', ['cost_amount' => '600', 'cost_additional' => '20']);
        $blue = CostRows::variation($product, '1100.00', [], 'DEMO-001-BLUE');

        $this->assertSame('620.0000', OrderLineCost::of(CostRows::model('product', $product), CostRows::model('variation', $red)));
        $this->assertNull(OrderLineCost::of(CostRows::model('product', $product), CostRows::model('variation', $blue)));
    }

    public function test_a_product_without_variations_gives_its_own_cost(): void
    {
        $product = CostRows::model('product', CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']));

        $this->assertSame('680.0000', OrderLineCost::of($product, null));
        $this->assertNull(OrderLineCost::of(CostRows::model('product', CostRows::product('1000.00', [], 'DEMO-002')), null));
        $this->assertNull(OrderLineCost::of(null, null));
    }

    public function test_a_product_with_variations_lends_nothing_to_a_line_without_one(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '600']);
        CostRows::variation($product, '1000.00', ['cost_amount' => '650']);

        // Its own row still holds the cost it had before the Variation; the line takes none.
        $this->assertNull(OrderLineCost::of(CostRows::model('product', $product), null));
    }
}
