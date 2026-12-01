<?php

namespace Tests\Feature\Api;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Version 1 of the ERP pricing API writes through the shared pricing writer, but its contract
 * stays as it was: it reads and replaces only the specials for every group and every Variation
 * and the discounts for every Variation, keeps every other row, and takes values at 2 places.
 */
class ErpPricingAdapterTest extends TestCase
{
    use RefreshDatabase;

    private string $previousZone;

    private Product $product;

    private ProductVariant $red;

    private CustomerGroup $resellers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previousZone = date_default_timezone_get();
        config(['app.timezone' => 'Asia/Manila']);
        date_default_timezone_set('Asia/Manila');

        $store = Store::create(['name' => 'Demo Store', 'code' => 'demo']);
        app(\App\Services\ExtensionManager::class)->install('erp-sync');
        app(\App\Services\ExtensionManager::class)->bootEnabled();
        $this->apiKey('erp-test-token');

        CustomerGroup::create(['store_id' => $store->id, 'name' => 'Retail', 'is_default' => true]);
        $this->resellers = CustomerGroup::create(['store_id' => $store->id, 'name' => 'Resellers']);
        $this->product = Product::create([
            'store_id' => $store->id, 'name' => 'Demo Product', 'slug' => 'demo-product', 'sku' => 'DEMO-001',
            'price' => 5000, 'quantity' => 10, 'is_active' => true, 'has_variants' => true,
        ]);
        $this->red = ProductVariant::create(['product_id' => $this->product->id, 'sku' => 'DEMO-001-RED', 'price' => 5000, 'quantity' => 5, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->previousZone);

        parent::tearDown();
    }

    private function api(): self
    {
        return $this->withToken('erp-test-token');
    }

    public function test_a_specials_put_keeps_the_rows_the_api_never_read(): void
    {
        ProductSpecial::create(['product_id' => $this->product->id, 'customer_group_id' => $this->resellers->id, 'price_type' => 'fixed', 'value' => 4000, 'ends_at' => '2026-12-31 23:59:59']);
        $own = ProductSpecial::create(['product_id' => $this->product->id, 'variation_id' => $this->red->id, 'price_type' => 'fixed', 'value' => 3900, 'ends_at' => '2026-12-31 23:59:59']);
        ProductSpecial::create(['product_id' => $this->product->id, 'price_type' => 'fixed', 'value' => 4500, 'ends_at' => '2026-12-31 23:59:59']);

        $listed = $this->api()->getJson('/api/v1/products/DEMO-001/specials')->assertOk()->json('specials');
        $this->assertCount(1, $listed);
        $this->assertEquals(4500, $listed[0]['value']);

        $this->api()->putJson('/api/v1/products/DEMO-001/specials', ['specials' => [
            ['type' => 'fixed', 'value' => 4400, 'starts_at' => null, 'ends_at' => '2026-12-31T23:59:59+08:00'],
        ]])->assertOk()->assertJsonCount(1, 'specials');

        $this->assertSame(['3900.0000', '4000.0000', '4400.0000'], ProductSpecial::where('product_id', $this->product->id)->orderBy('value')->pluck('value')->all());
        $this->assertTrue(ProductSpecial::whereKey($own->id)->exists());
        $kept = ProductSpecial::where('customer_group_id', $this->resellers->id)->sole();
        $this->assertSame('2026-12-31 23:59:59', $kept->getRawOriginal('ends_at'));
    }

    public function test_a_discounts_put_keeps_the_variations_own_rows(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'variation_id' => $this->red->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 3900]);
        ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 4800]);

        $this->assertCount(1, $this->api()->getJson('/api/v1/products/DEMO-001/discounts')->assertOk()->json('discounts'));

        $this->api()->putJson('/api/v1/products/DEMO-001/discounts', ['discounts' => [
            ['customer_group_id' => $this->resellers->id, 'min_quantity' => 5, 'type' => 'percent', 'value' => 10],
        ]])->assertOk()->assertJsonPath('discounts.0.min_quantity', 5);

        $this->assertSame(['3900.0000', '10.0000'], ProductDiscount::where('product_id', $this->product->id)->orderBy('id')->pluck('value')->all());
    }

    public function test_a_read_sends_back_unchanged_and_values_keep_two_places(): void
    {
        $this->api()->putJson('/api/v1/products/DEMO-001/discounts', ['discounts' => [
            ['customer_group_id' => null, 'min_quantity' => 1, 'type' => 'percent', 'value' => 20.0],
            ['customer_group_id' => $this->resellers->id, 'min_quantity' => 2, 'type' => 'fixed', 'value' => 99.995],
        ]])->assertOk();

        $this->assertSame(['20.0000', '100.0000'], ProductDiscount::where('product_id', $this->product->id)->orderBy('id')->pluck('value')->all());

        $read = $this->api()->getJson('/api/v1/products/DEMO-001/discounts')->assertOk()->json('discounts');
        $this->assertSame(20, $read[0]['value']);
        $this->assertEquals(4000, $read[0]['price']);
        $ids = ProductDiscount::orderBy('id')->pluck('id')->all();

        $back = array_map(fn (array $row) => ['customer_group_id' => $row['customer_group_id'], 'min_quantity' => $row['min_quantity'], 'type' => $row['type'], 'value' => $row['value']], $read);
        $this->api()->putJson('/api/v1/products/DEMO-001/discounts', ['discounts' => $back])->assertOk();

        // An unchanged list writes nothing, so the rows keep their ids.
        $this->assertSame($ids, ProductDiscount::orderBy('id')->pluck('id')->all());
    }

    public function test_a_list_the_rules_refuse_answers_422_and_writes_nothing(): void
    {
        ProductDiscount::create(['product_id' => $this->product->id, 'min_quantity' => 1, 'price_type' => 'fixed', 'value' => 4800]);

        $this->api()->putJson('/api/v1/products/DEMO-001/discounts', ['discounts' => [
            ['customer_group_id' => null, 'min_quantity' => 1, 'type' => 'fixed', 'value' => 123456789012],
        ]])->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['discounts.0.value']]);

        $this->assertSame(['4800.0000'], ProductDiscount::pluck('value')->all());
    }
}
