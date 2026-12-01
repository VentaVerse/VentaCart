<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Support\Costs\ProductCost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Costs\Fixtures\CostUser;
use Tests\TestCase;

/**
 * The cost fields on the product page: they save on create and edit, the unit cost follows them,
 * blank and 0 are no cost, and a product with Variations holds none of its own.
 */
class ProductCostFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(CostUser::make());
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1200, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['store_id' => 1, 'name' => 'Demo Kettle', 'sku' => 'DEMO-001', 'price' => '1200', 'is_active' => '1'];
    }

    private function variationPayload(array $rows): array
    {
        return [
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => $rows,
        ];
    }

    private function row(string $sku, string $key, array $extra = []): array
    {
        return $extra + ['sku' => $sku, 'value_keys' => [$key], 'modifier_sign' => '+', 'modifier_amount' => '0.00', 'quantity' => 1, 'is_active' => '1'];
    }

    public function test_the_cost_box_saves_on_create(): void
    {
        $this->post(route('admin.products.store'), $this->payload(['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']))
            ->assertRedirect()->assertSessionHasNoErrors();

        $product = Product::where('sku', 'DEMO-001')->first();
        $this->assertSame('600.0000', $product->cost_amount);
        $this->assertSame('5.00', $product->cost_percentage);
        $this->assertSame('20.0000', $product->cost_additional);
        $this->assertSame('680.0000', $product->unit_cost);
    }

    public function test_the_cost_box_saves_on_edit_and_the_unit_cost_follows(): void
    {
        $product = $this->product();

        $this->put(route('admin.products.update', $product), $this->payload(['cost_amount' => '600']))->assertSessionHasNoErrors();
        $this->assertSame('600.0000', $product->fresh()->unit_cost);

        $this->put(route('admin.products.update', $product), $this->payload(['price' => '2400', 'cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']))->assertSessionHasNoErrors();
        $this->assertSame('740.0000', $product->fresh()->unit_cost);
    }

    public function test_blank_and_zero_are_no_cost(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->put(route('admin.products.update', $product), $this->payload(['cost_amount' => '0', 'cost_percentage' => '', 'cost_additional' => '0.00']))->assertSessionHasNoErrors();

        $fresh = $product->fresh();
        $this->assertNull($fresh->cost_amount);
        $this->assertNull($fresh->cost_additional);
        $this->assertNull($fresh->unit_cost);
    }

    public function test_a_save_without_the_cost_fields_leaves_the_cost(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->put(route('admin.products.update', $product), $this->payload())->assertSessionHasNoErrors();

        $this->assertSame('600.0000', $product->fresh()->unit_cost);
    }

    public function test_out_of_range_values_are_refused_on_their_field(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->from(route('admin.products.edit', $product))
            ->put(route('admin.products.update', $product), $this->payload(['cost_amount' => '-1', 'cost_percentage' => '101', 'cost_additional' => '1.23456']))
            ->assertSessionHasErrors(['cost_amount', 'cost_percentage', 'cost_additional']);

        $this->assertSame('600.0000', $product->fresh()->unit_cost);
    }

    public function test_the_page_draws_the_fields_and_the_worked_example(): void
    {
        $product = $this->product(['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']);

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();

        $this->assertStringContainsString('name="cost_amount"', $html);
        $this->assertStringContainsString('name="cost_percentage"', $html);
        $this->assertStringContainsString('name="cost_additional"', $html);
        $this->assertStringNotContainsString('name="cost"', $html);
        $this->assertMatchesRegularExpression('/<dt>Unit cost<\/dt><dd class="mono">[^<]*680\.00<\/dd>/', $html);
        $this->assertMatchesRegularExpression('/<dt>Profit<\/dt><dd class="mono">[^<]*520\.00<\/dd>/', $html);
        $this->assertStringContainsString('<dd class="mono">43.3%</dd>', $html);
        $this->assertStringContainsString('<dd class="mono">76.5%</dd>', $html);
    }

    public function test_with_variations_the_boxes_are_hidden_and_disabled_with_a_note(): void
    {
        $product = $this->product(['has_variants' => true]);
        $product->variants()->create(['sku' => 'DEMO-001-RED', 'price' => 1200, 'price_modifier' => 0, 'quantity' => 1, 'is_active' => true]);

        $html = $this->get(route('admin.products.edit', $product))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div data-own-cost\s+hidden/', $html);
        $this->assertSame(3, preg_match_all('/<input[^>]+name="cost_[a-z]+"[^>]+disabled/', $html));
        $this->assertMatchesRegularExpression('/data-variation-cost-note\s*>Each Variation has its own cost/', $html);
    }

    public function test_a_product_cost_posted_for_a_product_with_variations_is_refused(): void
    {
        $product = $this->product(['has_variants' => true]);
        $product->variants()->create(['sku' => 'DEMO-001-RED', 'price' => 1200, 'price_modifier' => 0, 'quantity' => 1, 'is_active' => true]);

        $this->from(route('admin.products.edit', $product))
            ->put(route('admin.products.update', $product), $this->payload(['cost_amount' => '600'] + $this->variationPayload([$this->row('DEMO-001-RED', '0_0')])))
            ->assertSessionHasErrors(['cost_amount' => ProductCost::VARIATIONS_MESSAGE]);
    }

    public function test_the_save_that_adds_the_first_variation_drops_the_product_cost(): void
    {
        $product = $this->product(['cost_amount' => '600', 'cost_additional' => '20']);

        $this->put(route('admin.products.update', $product), $this->payload(
            ['cost_amount' => '600', 'cost_additional' => '20'] + $this->variationPayload([
                $this->row('DEMO-001-RED', '0_0', ['cost_amount' => '600', 'cost_additional' => '20']),
                $this->row('DEMO-001-BLUE', '0_1', ['cost_amount' => '650']),
            ]),
        ))->assertSessionHasNoErrors();

        $fresh = $product->fresh();
        foreach (['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'] as $column) {
            $this->assertNull($fresh->{$column}, $column);
        }
        $this->assertSame('620.0000', $fresh->variants()->where('sku', 'DEMO-001-RED')->first()->unit_cost);
        $this->assertSame('650.0000', $fresh->variants()->where('sku', 'DEMO-001-BLUE')->first()->unit_cost);
    }
}
