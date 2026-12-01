<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostUser;
use Tests\TestCase;

/** Each Variation row's own cost and additional cost on the Variations tab. */
class ProductVariationCostTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(CostUser::make());
        $this->product = Product::create([
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1000, 'quantity' => 0, 'has_variants' => true, 'is_active' => true,
        ]);
    }

    private function save(array $rows)
    {
        return $this->from(route('admin.products.edit', $this->product))->put(route('admin.products.update', $this->product), [
            'store_id' => 1, 'name' => 'Demo Kettle', 'sku' => 'DEMO-001', 'price' => '1000', 'is_active' => '1',
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => $rows,
        ]);
    }

    private function row(string $sku, string $key, array $extra = []): array
    {
        return $extra + ['sku' => $sku, 'value_keys' => [$key], 'modifier_sign' => '+', 'modifier_amount' => '0.00', 'quantity' => 1, 'is_active' => '1'];
    }

    private function variation(string $sku): ProductVariant
    {
        return ProductVariant::where('sku', $sku)->firstOrFail();
    }

    public function test_each_row_saves_its_own_cost_and_unit_cost(): void
    {
        $this->save([
            $this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600', 'cost_additional' => '20']),
            $this->row('DEMO-001-BLUE', '0_1', ['modifier_amount' => '100.00', 'cost_amount' => '650']),
        ])->assertSessionHasNoErrors();

        $this->assertSame('620.0000', $this->variation('DEMO-001-RED')->unit_cost);
        $this->assertSame('650.0000', $this->variation('DEMO-001-BLUE')->unit_cost);
        $this->assertNull($this->variation('DEMO-001-BLUE')->cost_percentage);
    }

    public function test_blank_and_zero_are_no_cost_and_a_missing_key_keeps_the_cost(): void
    {
        $this->save([
            $this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600']),
            $this->row('DEMO-001-BLUE', '0_1', ['cost_amount' => '650']),
        ]);

        $this->save([
            $this->row('DEMO-001-RED', '0_0', ['cost_amount' => '0', 'cost_additional' => '']),
            $this->row('DEMO-001-BLUE', '0_1'),
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->variation('DEMO-001-RED')->cost_amount);
        $this->assertNull($this->variation('DEMO-001-RED')->unit_cost);
        $this->assertSame('650.0000', $this->variation('DEMO-001-BLUE')->unit_cost);
    }

    public function test_a_bad_row_cost_is_refused_on_its_row(): void
    {
        $this->save([
            $this->row('DEMO-001-RED', '0_0', ['cost_amount' => '-5']),
            $this->row('DEMO-001-BLUE', '0_1', ['cost_additional' => '1.23456']),
        ])->assertSessionHasErrors(['variants.0.cost_amount', 'variants.1.cost_additional']);

        $this->assertSame(0, ProductVariant::count());
    }

    public function test_the_table_draws_the_cost_columns_and_the_stored_values(): void
    {
        $this->save([$this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600', 'cost_additional' => '12.345'])]);

        $html = $this->get(route('admin.products.edit', $this->product))->assertOk()->getContent();

        $this->assertStringContainsString('<th class="num">Cost</th>', $html);
        $this->assertStringContainsString('<th class="num">Additional cost</th>', $html);
        $this->assertStringContainsString("'variants[' + vIndex + '][cost_amount]'", $html);
        $this->assertStringContainsString('"cost_amount":"600.00"', $html);
        $this->assertStringContainsString('"cost_additional":"12.345"', $html);
        $this->assertStringNotContainsString('[cost_percentage]', $html);
    }

    public function test_a_product_price_change_moves_variation_prices_and_their_shares(): void
    {
        $this->save([$this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600'])]);
        $red = $this->variation('DEMO-001-RED');
        // A share of the price, as the shared schema allows on a Variation.
        $red->cost_percentage = '10';
        $red->save();
        $this->assertSame('700.0000', $red->fresh()->unit_cost);

        $this->from(route('admin.products.edit', $this->product))->put(route('admin.products.update', $this->product), [
            'store_id' => 1, 'name' => 'Demo Kettle', 'sku' => 'DEMO-001', 'price' => '2000', 'is_active' => '1',
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => [$this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600'])],
        ])->assertSessionHasNoErrors();

        $this->assertSame('800.0000', $this->variation('DEMO-001-RED')->unit_cost);
    }
}
