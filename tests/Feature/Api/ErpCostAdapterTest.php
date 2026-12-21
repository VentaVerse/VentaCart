<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The version 1 `cost` field: the ERP writes and reads a unit cost. A cost it sends replaces the
 * whole breakdown, 0 or null is no cost, a read gives 2 places ("0.00" for none), and a
 * product-level cost on a product with Variations is dropped and logged, never refused.
 */
class ErpCostAdapterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::create(['name' => 'Demo Store', 'code' => 'test']);
        app(ExtensionManager::class)->install('erp-sync');
        app(ExtensionManager::class)->bootEnabled();
        $this->apiKey('erp-test-token');
    }

    private function api(): self
    {
        return $this->withToken('erp-test-token');
    }

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1200, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    public function test_a_sent_cost_replaces_the_breakdown(): void
    {
        $product = $this->product(['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20']);

        $this->api()->putJson('/api/v1/products/DEMO-001', ['cost' => 712.5])->assertOk();

        $fresh = $product->fresh();
        $this->assertSame('712.5000', $fresh->cost_amount);
        $this->assertNull($fresh->cost_percentage);
        $this->assertNull($fresh->cost_additional);
        $this->assertSame('712.5000', $fresh->unit_cost);
    }

    public function test_zero_and_null_are_no_cost(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->api()->putJson('/api/v1/products/DEMO-001', ['cost' => 0])->assertOk();
        $this->assertNull($product->fresh()->unit_cost);

        $product->update(['cost_amount' => '600']);
        $this->api()->putJson('/api/v1/products/DEMO-001', ['cost' => null])->assertOk();
        $this->assertNull($product->fresh()->cost_amount);
    }

    public function test_an_update_without_cost_keeps_it(): void
    {
        $product = $this->product(['cost_amount' => '600', 'cost_percentage' => '5']);

        $this->api()->putJson('/api/v1/products/DEMO-001', ['name' => 'Demo Kettle Two'])->assertOk();

        $this->assertSame('660.0000', $product->fresh()->unit_cost);
    }

    public function test_a_base_price_only_update_moves_a_share_of_the_price(): void
    {
        $product = $this->product(['cost_percentage' => '10']);

        $this->api()->putJson('/api/v1/products/DEMO-001', ['price' => 2000])->assertOk();

        $this->assertSame('200.0000', $product->fresh()->unit_cost);
    }

    public function test_reads_give_the_unit_cost_at_two_places(): void
    {
        $this->product(['cost_amount' => '600', 'cost_percentage' => '5', 'cost_additional' => '20.125']);
        $this->product(['name' => 'Demo Cable', 'slug' => 'demo-cable', 'sku' => 'DEMO-002']);

        $this->api()->getJson('/api/v1/products/DEMO-001')->assertOk()->assertJsonPath('cost', '680.13');
        $this->api()->getJson('/api/v1/products/DEMO-002')->assertOk()->assertJsonPath('cost', '0.00');

        $list = collect($this->api()->getJson('/api/v1/products')->assertOk()->json('data'))->keyBy('sku');
        $this->assertSame('680.13', $list['DEMO-001']['cost']);
        $this->assertSame(
            ['id', 'sku', 'name', 'slug', 'price', 'cost', 'quantity', 'weight', 'brand', 'status', 'has_variants', 'created_at', 'updated_at', 'image', 'image_path', 'images'],
            array_keys($list['DEMO-001']),
        );
    }

    public function test_a_product_cost_with_variations_is_dropped_and_logged(): void
    {
        Log::spy();

        $response = $this->api()->postJson('/api/v1/products', [
            'name' => 'Demo Kettle', 'sku' => 'DEMO-001', 'price' => 1000, 'cost' => 500,
            'variants' => [
                ['sku' => 'DEMO-001-RED', 'name' => 'Red', 'option_name' => 'Color', 'price' => 1000, 'cost' => 600],
                ['sku' => 'DEMO-001-BLUE', 'name' => 'Blue', 'option_name' => 'Color', 'price' => 1100],
            ],
        ])->assertCreated();
        $costs = collect($response->json('variants'))->pluck('cost', 'sku')->all();
        $this->assertEquals(['DEMO-001-RED' => '600.00', 'DEMO-001-BLUE' => '0.00'], $costs);

        $product = Product::where('sku', 'DEMO-001')->sole();
        $this->assertNull($product->cost_amount);
        $this->assertNull($product->unit_cost);
        $this->assertSame('600.0000', ProductVariant::where('sku', 'DEMO-001-RED')->sole()->unit_cost);

        $this->api()->putJson('/api/v1/products/DEMO-001', ['cost' => 450])->assertOk();
        $this->assertNull($product->fresh()->cost_amount);

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []) => str_contains($message, 'product cost was dropped') && $context === ['sku' => 'DEMO-001'])->twice();
    }

    public function test_a_push_that_adds_variations_clears_the_product_cost(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->api()->putJson('/api/v1/products/DEMO-001', [
            'variants' => [['sku' => 'DEMO-001-RED', 'name' => 'Red', 'option_name' => 'Color', 'price' => 1200, 'cost' => 610]],
        ])->assertOk();

        $this->assertNull($product->fresh()->unit_cost);
        $this->assertNull($product->fresh()->cost_amount);
        $this->assertSame('610.0000', ProductVariant::where('sku', 'DEMO-001-RED')->sole()->unit_cost);
    }

    public function test_a_push_that_leaves_a_variation_cost_out_keeps_it(): void
    {
        $product = $this->product(['has_variants' => true]);
        $product->variants()->create(['sku' => 'DEMO-001-RED', 'price' => 1200, 'price_modifier' => 0, 'quantity' => 1, 'is_active' => true, 'cost_amount' => '610']);

        $this->api()->putJson('/api/v1/products/DEMO-001', [
            'variants' => [['sku' => 'DEMO-001-RED', 'name' => 'Red', 'option_name' => 'Color', 'price' => 1300]],
        ])->assertOk();

        $this->assertSame('610.0000', ProductVariant::where('sku', 'DEMO-001-RED')->sole()->unit_cost);
    }

    public function test_variant_put_and_store_write_the_variation_cost(): void
    {
        $product = $this->product(['cost_amount' => '600']);

        $this->api()->postJson('/api/v1/products/DEMO-001/variants', [
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => [
                ['sku' => 'DEMO-001-RED', 'price' => 1200, 'cost' => 610, 'value_keys' => ['0_0']],
                ['sku' => 'DEMO-001-BLUE', 'price' => 1300, 'value_keys' => ['0_1']],
            ],
        ])->assertCreated();

        $this->assertSame('610.0000', ProductVariant::where('sku', 'DEMO-001-RED')->sole()->unit_cost);
        $this->assertNull(ProductVariant::where('sku', 'DEMO-001-BLUE')->sole()->unit_cost);
        $this->assertNull($product->fresh()->unit_cost, 'a product with Variations holds no cost');

        $this->api()->putJson('/api/v1/variants/DEMO-001-BLUE', ['cost' => '655.5'])->assertOk()->assertJsonPath('cost', '655.50');
        $this->api()->putJson('/api/v1/variants/DEMO-001-RED', ['cost' => 0])->assertOk()->assertJsonPath('cost', '0.00');
        $this->assertNull(ProductVariant::where('sku', 'DEMO-001-RED')->sole()->cost_amount);
        $this->api()->getJson('/api/v1/variants/DEMO-001-BLUE')->assertOk()->assertJsonPath('cost', '655.50');
    }
}
