<?php

namespace Tests\Feature\Costs;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CostAdapters\StoreCosts;
use App\Support\Costs\Contracts\CostedCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Costs\Fixtures\CostRows;
use Tests\TestCase;

/** The store's catalog as the costs module reads it. */
class StoreCostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_store_binds_its_own_catalog(): void
    {
        $this->assertInstanceOf(StoreCosts::class, app(CostedCatalog::class));
        $this->assertSame(app(CostedCatalog::class), app(CostedCatalog::class));
    }

    public function test_variation_rows_decide_whether_a_product_has_variations(): void
    {
        $catalog = app(CostedCatalog::class);
        $plain = CostRows::product('1000.00', [], 'DEMO-001');
        $varied = CostRows::product('1000.00', [], 'DEMO-002');
        CostRows::variation($varied, '1000.00', [], 'DEMO-002-RED');

        // The flag says otherwise on both; the rows win.
        DB::table('products')->where('id', $plain)->update(['has_variants' => true]);
        DB::table('products')->where('id', $varied)->update(['has_variants' => false]);

        $this->assertFalse($catalog->hasVariations(Product::withoutGlobalScopes()->find($plain)));
        $this->assertTrue($catalog->hasVariations(Product::withoutGlobalScopes()->find($varied)));
        $this->assertFalse($catalog->hasVariations(new Product));
    }

    public function test_every_variation_includes_switched_off_ones_in_id_order(): void
    {
        $product = CostRows::product();
        $blue = CostRows::variation($product, '1100.00', [], 'DEMO-001-BLUE', false);
        $red = CostRows::variation($product, '1000.00', [], 'DEMO-001-RED');
        $model = Product::withoutGlobalScopes()->find($product);

        $variations = app(CostedCatalog::class)->everyVariation($model);

        $this->assertSame([$blue, $red], $variations->map(fn ($v) => (int) $v->getKey())->all());
        $this->assertSame($model, $variations->first()->getRelation('product'));
    }

    public function test_a_variation_finds_its_product_through_a_loaded_relation_or_one_query(): void
    {
        $product = CostRows::product();
        $red = ProductVariant::find(CostRows::variation($product, '1000.00'));
        $catalog = app(CostedCatalog::class);

        $this->assertSame($product, (int) $catalog->productOf($red)->getKey());

        $loaded = new Product(['name' => 'Loaded']);
        $red->setRelation('product', $loaded);
        $this->assertSame($loaded, $catalog->productOf($red));
    }
}
