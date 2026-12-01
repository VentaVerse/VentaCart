<?php

namespace Tests\Feature\Costs;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The models keep their unit cost in step with their inputs and price as they are saved. */
class CostedModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_no_inputs_is_no_cost(): void
    {
        $product = CostRows::model('product', CostRows::product());

        $this->assertNull($product->cost_amount);
        $this->assertNull($product->unit_cost);
    }

    public function test_the_unit_cost_follows_the_inputs(): void
    {
        $product = CostRows::model('product', CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']));

        $this->assertSame('600.0000', $product->cost_amount);
        $this->assertSame('5.00', $product->cost_percentage);
        $this->assertSame('680.0000', $product->unit_cost);

        $product->update(['cost_additional' => '120']);
        $this->assertSame('780.0000', CostRows::model('product', $product->getKey())->unit_cost);
    }

    public function test_a_price_change_moves_a_share_of_the_price(): void
    {
        $product = CostRows::model('product', CostRows::product('1200.00', ['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']));

        $product->update(['price' => '2400.00']);

        $this->assertSame('740.0000', CostRows::model('product', $product->getKey())->unit_cost);
    }

    public function test_zero_is_stored_as_no_cost(): void
    {
        $product = CostRows::model('product', CostRows::product('1000.00', ['cost_amount' => '0', 'cost_percentage' => '0.00', 'cost_additional' => '0']));

        foreach (['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'] as $column) {
            $this->assertNull($product->{$column}, $column);
        }

        $product->update(['cost_amount' => '600']);
        $product->update(['cost_amount' => '0']);
        $this->assertNull(CostRows::model('product', $product->getKey())->cost_amount);
        $this->assertNull(CostRows::model('product', $product->getKey())->unit_cost);
    }

    public function test_a_variation_uses_its_own_inputs_only(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '500']);
        $red = CostRows::model('variation', CostRows::variation($product, '1000.00', ['cost_amount' => '600', 'cost_additional' => '20']));
        $blue = CostRows::model('variation', CostRows::variation($product, '1100.00', [], 'DEMO-001-BLUE'));

        $this->assertSame('620.0000', $red->unit_cost);
        $this->assertNull($blue->unit_cost);
    }

    public function test_a_product_price_change_leaves_variation_unit_costs(): void
    {
        $product = CostRows::product('1000.00');
        $red = CostRows::variation($product, '1000.00', ['cost_percentage' => '10']);

        CostRows::model('product', $product)->update(['price' => '5000.00']);

        $this->assertSame('100.0000', CostRows::model('variation', $red)->unit_cost);
    }

    public function test_a_variation_price_change_recomputes_that_variation(): void
    {
        $product = CostRows::product('1000.00');
        $red = CostRows::variation($product, '1000.00', ['cost_percentage' => '10']);
        $blue = CostRows::variation($product, '1100.00', ['cost_percentage' => '10'], 'DEMO-001-BLUE');

        CostRows::model('variation', $red)->update(['price' => '1200.00']);

        $this->assertSame('120.0000', CostRows::model('variation', $red)->unit_cost);
        $this->assertSame('110.0000', CostRows::model('variation', $blue)->unit_cost);
    }

    public function test_an_unrelated_save_keeps_the_stored_unit_cost(): void
    {
        $product = CostRows::product('1000.00', ['cost_percentage' => '10']);
        CostRows::setPrice('product', $product, '3000.00');

        CostRows::model('product', $product)->update(['quantity' => 4]);

        // Only a change to the price or an input works the cost out again.
        $this->assertSame('100.0000', CostRows::model('product', $product)->unit_cost);
    }

    public function test_a_product_with_variations_holds_no_cost(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '600']);
        CostRows::variation($product, '1000.00', ['cost_amount' => '650']);

        CostRows::model('product', $product)->update(['cost_amount' => '700']);

        $row = CostRows::model('product', $product);
        $this->assertNull($row->cost_amount);
        $this->assertNull($row->unit_cost);
    }

    public function test_losing_the_last_variation_starts_from_no_cost(): void
    {
        $product = CostRows::product('1000.00', ['cost_amount' => '600']);
        $red = CostRows::variation($product, '1000.00', ['cost_amount' => '650']);
        // Any cost sent while it has Variations is cleared, so none comes back below.
        CostRows::model('product', $product)->update(['cost_amount' => '700']);

        CostRows::model('variation', $red)->delete();
        CostRows::model('product', $product)->update(['price' => '1100.00']);

        $row = CostRows::model('product', $product);
        $this->assertNull($row->cost_amount);
        $this->assertNull($row->unit_cost);
    }
}
