<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The ERP's Variation writes keep Variation ids. The payload carries no Variation id, so a
 * row is matched to a stored Variation by its SKU, then by its option values; only the
 * stored Variations no row matches are removed. The request and response fields are the
 * same as before.
 */
class ErpVariationMatchTest extends TestCase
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

    private function row(string $sku, string $color, array $overrides = []): array
    {
        return array_merge(['sku' => $sku, 'name' => $color, 'option_name' => 'Color', 'price' => 1200, 'quantity' => 4], $overrides);
    }

    private function colors(): array
    {
        return [
            $this->row('DEMO-001-RED', 'Red'),
            $this->row('DEMO-001-BLUE', 'Blue'),
            $this->row('DEMO-001-GREEN', 'Green'),
        ];
    }

    private function create(): void
    {
        $this->api()->postJson('/api/v1/products', [
            'name' => 'Demo Strap', 'sku' => 'DEMO-001', 'price' => 1200, 'variants' => $this->colors(),
        ])->assertCreated();
    }

    private function push(array $variants)
    {
        return $this->api()->putJson('/api/v1/products/DEMO-001', ['variants' => $variants]);
    }

    private function ids(): array
    {
        return ProductVariant::where('product_id', Product::where('sku', 'DEMO-001')->value('id'))
            ->orderBy('id')->pluck('id', 'sku')->all();
    }

    public function test_an_unchanged_push_keeps_every_id_and_rule(): void
    {
        $this->create();
        $before = $this->ids();
        $red = $before['DEMO-001-RED'];
        ProductSpecial::create(['product_id' => Product::where('sku', 'DEMO-001')->value('id'), 'variation_id' => $red, 'price_type' => 'fixed', 'value' => '900']);

        $this->push($this->colors())->assertOk()
            ->assertJsonStructure(['id', 'sku', 'has_variants', 'variants' => [['id', 'sku', 'price', 'cost', 'quantity', 'weight', 'is_active', 'image', 'image_path']]]);

        $this->assertSame($before, $this->ids());
        $this->assertSame(1, ProductSpecial::where('variation_id', $red)->count());
    }

    public function test_reordered_rows_keep_their_ids(): void
    {
        $this->create();
        $before = $this->ids();

        $this->push(array_reverse($this->colors()))->assertOk();

        $this->assertSame($before, $this->ids());
    }

    public function test_a_variation_whose_sku_the_erp_changed_keeps_its_id_through_its_option_value(): void
    {
        $this->create();
        $before = $this->ids();

        $this->push([
            $this->row('DEMO-001-RED', 'Red'),
            $this->row('DEMO-001-BLU', 'Blue'),
            $this->row('DEMO-001-GREEN', 'Green'),
        ])->assertOk();

        $this->assertSame($before['DEMO-001-BLUE'], $this->ids()['DEMO-001-BLU']);
    }

    public function test_stored_variations_without_a_sku_are_matched_by_their_option_values(): void
    {
        $this->create();
        $before = $this->ids();
        ProductVariant::whereKey(array_values($before))->update(['sku' => '']);

        $this->push($this->colors())->assertOk();

        $this->assertSame($before, $this->ids());
    }

    public function test_a_dropped_row_removes_only_that_variation(): void
    {
        $this->create();
        $before = $this->ids();

        $this->push([$this->row('DEMO-001-RED', 'Red'), $this->row('DEMO-001-GREEN', 'Green')])->assertOk();

        $this->assertSame(['DEMO-001-RED' => $before['DEMO-001-RED'], 'DEMO-001-GREEN' => $before['DEMO-001-GREEN']], $this->ids());
    }

    public function test_a_kept_variation_keeps_its_photo_when_the_push_sends_none(): void
    {
        $this->create();
        $blue = $this->ids()['DEMO-001-BLUE'];
        ProductVariant::whereKey($blue)->update(['image' => 'products/variants/blue.jpg']);

        // Matched through its option value, the photo stays with the Variation, not the SKU.
        $this->push([$this->row('DEMO-001-BLU', 'Blue')])->assertOk();

        $this->assertSame('products/variants/blue.jpg', ProductVariant::findOrFail($blue)->image);
    }

    public function test_the_variations_endpoint_keeps_ids_across_an_unchanged_post(): void
    {
        $this->api()->postJson('/api/v1/products', ['name' => 'Demo Strap', 'sku' => 'DEMO-001', 'price' => 1200])->assertCreated();
        $payload = [
            'variant_types' => [['name' => 'Color', 'values' => ['Red', 'Blue']]],
            'variants' => [
                ['sku' => 'DEMO-001-RED', 'price' => 1200, 'value_keys' => ['0_0']],
                ['sku' => 'DEMO-001-BLUE', 'price' => 1300, 'value_keys' => ['0_1']],
            ],
        ];

        $first = $this->api()->postJson('/api/v1/products/DEMO-001/variants', $payload)->assertCreated()
            ->assertJsonStructure(['product_id', 'product_sku', 'variants_created', 'variants' => [['id', 'sku', 'price', 'quantity']]])
            ->assertJsonPath('variants_created', 2);
        $before = $this->ids();
        ProductSpecial::create(['product_id' => $first->json('product_id'), 'variation_id' => $before['DEMO-001-BLUE'], 'price_type' => 'fixed', 'value' => '900']);

        $second = $this->api()->postJson('/api/v1/products/DEMO-001/variants', $payload)->assertCreated()
            ->assertJsonPath('variants_created', 2);

        $this->assertSame($before, $this->ids());
        $this->assertSame(array_values($before), array_column($second->json('variants'), 'id'));
        $this->assertSame(1, ProductSpecial::where('variation_id', $before['DEMO-001-BLUE'])->count());

        // A row dropped from the post is removed; one renamed in SKU keeps its id by its value.
        $this->api()->postJson('/api/v1/products/DEMO-001/variants', [
            'variant_types' => [['name' => 'Color', 'values' => ['Blue']]],
            'variants' => [['sku' => 'DEMO-001-B', 'price' => 1300, 'value_keys' => ['0_0']]],
        ])->assertCreated();

        $this->assertSame(['DEMO-001-B' => $before['DEMO-001-BLUE']], $this->ids());
    }
}
