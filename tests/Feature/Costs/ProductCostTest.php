<?php

namespace Tests\Feature\Costs;

use App\Support\Costs\ProductCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The cost rules of one save: settling a product's cost against its Variations, and refresh. */
class ProductCostTest extends TestCase
{
    use RefreshDatabase;

    private function costs(): ProductCost
    {
        return app(ProductCost::class);
    }

    public function test_without_variations_the_payload_is_untouched(): void
    {
        $data = ['name' => 'Demo', 'cost_amount' => '600', 'cost_percentage' => '5'];

        $this->assertSame($data, $this->costs()->settle($data, false, false));
        $this->assertSame($data, $this->costs()->settle($data, true, false));
    }

    public function test_the_save_that_adds_the_first_variation_drops_the_product_cost(): void
    {
        $settled = $this->costs()->settle(['name' => 'Demo', 'cost_amount' => '600', 'cost_additional' => '20'], false, true);

        $this->assertSame(['name' => 'Demo', 'cost_amount' => null, 'cost_additional' => null, 'cost_percentage' => null], $settled);
    }

    public function test_a_real_cost_for_a_product_that_had_variations_is_refused_on_its_field(): void
    {
        try {
            $this->costs()->settle(['cost_amount' => '600', 'cost_percentage' => '0', 'cost_additional' => ''], true, true);
            $this->fail('The cost was accepted.');
        } catch (ValidationException $e) {
            $this->assertSame(['cost_amount' => [ProductCost::VARIATIONS_MESSAGE]], $e->errors());
        }
    }

    public function test_blank_and_zero_inputs_with_variations_pass_quietly(): void
    {
        $settled = $this->costs()->settle(['cost_amount' => '', 'cost_percentage' => '0', 'cost_additional' => null], true, true);

        $this->assertSame(['cost_amount' => null, 'cost_percentage' => null, 'cost_additional' => null], $settled);
    }

    public function test_the_product_unit_cost_follows_its_inputs_and_regular_price(): void
    {
        $id = CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']);

        $this->assertSame('680.0000', $this->costs()->unitCost(CostRows::model('product', $id)));
        $this->assertNull($this->costs()->unitCost(CostRows::model('product', CostRows::product('1000.00', [], 'DEMO-002'))));
    }

    public function test_a_variation_uses_only_its_own_inputs_and_price(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '500']);
        $red = CostRows::variation($product, '1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']);
        $blue = CostRows::variation($product, '1100.00', [], 'DEMO-001-BLUE');

        $this->assertSame('680.0000', $this->costs()->variationUnitCost(CostRows::model('variation', $red)));
        $this->assertNull($this->costs()->variationUnitCost(CostRows::model('variation', $blue)));
        $this->assertNull($this->costs()->unitCost(CostRows::model('product', $product)));
    }

    public function test_refresh_writes_only_the_rows_that_differ(): void
    {
        $product = CostRows::product('1000.00', ['cost_percentage' => '10']);
        $this->assertSame('100.0000', CostRows::model('product', $product)->unit_cost);
        $this->assertSame(0, $this->costs()->refresh(CostRows::model('product', $product)));

        CostRows::setPrice('product', $product, '2000.00');
        $this->assertSame('100.0000', CostRows::model('product', $product)->unit_cost);

        $this->assertSame(1, $this->costs()->refresh(CostRows::model('product', $product)));
        $this->assertSame('200.0000', CostRows::model('product', $product)->unit_cost);
        $this->assertSame(0, $this->costs()->refresh(CostRows::model('product', $product)));
    }

    public function test_refresh_clears_the_cost_of_a_product_with_variations_and_prices_each_variation(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '600']);
        $red = CostRows::variation($product, '1000.00', ['cost_percentage' => '10'], 'DEMO-001-RED');
        CostRows::setPrice('variation', $red, '1100.00');

        $differences = $this->costs()->differences(CostRows::model('product', $product));
        $this->assertCount(2, $differences);

        $this->assertSame(2, $this->costs()->refresh(CostRows::model('product', $product)));

        $row = CostRows::model('product', $product);
        foreach (['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'] as $column) {
            $this->assertNull($row->{$column}, $column);
        }
        $this->assertSame('110.0000', CostRows::model('variation', $red)->unit_cost);
        $this->assertSame([], $this->costs()->differences(CostRows::model('product', $product)));
    }
}
