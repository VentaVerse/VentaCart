<?php

namespace Themes\Xelga\Tests\Feature;

use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductVariant;
use App\Models\Store;
use App\Models\VariantType;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Themes\Xelga\Rendering\Storefront;
use Themes\Xelga\Tests\XelgaTestHelpers;

require_once __DIR__ . '/../XelgaTestHelpers.php';

/**
 * A quantity discount for one Variation shows as a step on that Variation only: the page reads
 * every step the product's discounts name and prices each Variation through core.
 */
class XelgaVariationTiersTest extends TestCase
{
    use RefreshDatabase;
    use XelgaTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->installXelga();
        $store = Store::firstOrCreate(['code' => 'demo'], ['name' => 'Demo Store']);
        CustomerGroup::create(['store_id' => $store->id, 'name' => 'Retail', 'is_default' => true]);
        (new \ReflectionProperty(Application::class, 'isRunningInConsole'))->setValue($this->app, false);
    }

    private function productData(TestResponse $response): array
    {
        preg_match('/<script type="application\/json" data-product-data>(.*?)<\/script>/s', $response->getContent(), $m);
        $this->assertNotEmpty($m, 'The page data is missing.');

        return json_decode(html_entity_decode($m[1]), true);
    }

    public function test_a_variations_own_step_shows_on_that_variation_only(): void
    {
        $shirt = Product::create([
            'store_id' => 1, 'name' => 'Linen Shirt', 'slug' => 'linen-shirt', 'sku' => 'DEMO-001',
            'price' => 100, 'quantity' => 0, 'has_variants' => true, 'track_stock' => true, 'is_active' => true,
        ]);
        $size = VariantType::create(['product_id' => $shirt->id, 'name' => 'Size', 'sort_order' => 0]);
        $m = $size->values()->create(['value' => 'M', 'sort_order' => 0]);
        $l = $size->values()->create(['value' => 'L', 'sort_order' => 1]);
        ProductVariant::create(['product_id' => $shirt->id, 'sku' => 'DEMO-001-M', 'price' => 100, 'quantity' => 5, 'is_active' => true])->values()->attach([$m->id]);
        $large = ProductVariant::create(['product_id' => $shirt->id, 'sku' => 'DEMO-001-L', 'price' => 200, 'quantity' => 5, 'is_active' => true]);
        $large->values()->attach([$l->id]);
        ProductDiscount::create(['product_id' => $shirt->id, 'variation_id' => $large->id, 'min_quantity' => 5, 'price_type' => 'fixed', 'value' => 150]);

        Storefront::forgetRequestState();
        $data = $this->productData($this->get('/product/linen-shirt')->assertOk());

        $this->assertSame([['qty' => 1, 'price' => money(200)], ['qty' => 5, 'price' => money(150)]], $data['units'][(string) $l->id]['points']);
        $this->assertSame([['qty' => 1, 'price' => money(100)]], $data['units'][(string) $m->id]['points']);
    }
}
