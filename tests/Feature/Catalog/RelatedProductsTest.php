<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Support\ProductFeed;
use App\Support\RelatedProducts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Related products picked on the Links tab, and the lists that are about a product. */
class RelatedProductsTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::firstOrCreate(['code' => 'demo'], ['name' => 'Demo Store']);
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::create($extra + ['store_id' => $this->store->id, 'name' => $name, 'slug' => Str::slug($name), 'sku' => 'DEMO-' . Str::slug($name), 'price' => 100, 'quantity' => 5, 'is_active' => true]);
    }

    private function names(array $criteria): array
    {
        return ProductFeed::get($criteria)->pluck('name')->all();
    }

    public function test_the_links_tab_saves_related_products_on_both_sides_in_order(): void
    {
        [$a, $b, $c] = [$this->product('Alpha'), $this->product('Beta'), $this->product('Gamma')];
        $this->actingAs(User::factory()->create());
        $save = fn (Product $p, array $ids) => $this->put(route('admin.products.update', $p), ['store_id' => $this->store->id, 'name' => $p->name, 'sku' => $p->sku, 'price' => 100, 'quantity' => 5, 'is_active' => 1, 'related_ids' => $ids]);

        $save($a, [$c->id, $b->id, $a->id])->assertSessionHasNoErrors();
        $this->assertSame(['Gamma', 'Beta'], $a->relatedProducts()->pluck('name')->all());
        $this->assertSame(['Alpha'], $b->relatedProducts()->pluck('name')->all());

        // Taken off one, it goes from the other; the rest stays.
        $save($b, [$c->id])->assertSessionHasNoErrors();
        $this->assertSame(['Gamma'], $a->relatedProducts()->pluck('name')->all());
        $this->assertSame(['Alpha', 'Beta'], $c->relatedProducts()->pluck('name')->all());

        $this->get(route('admin.products.edit', $c))->assertOk()->assertSee('Related products')->assertSee('related_ids[]', false)->assertSee('Alpha');
        $save($a, [999999])->assertSessionHasErrors('related_ids.0');

        $a->delete();
        $this->assertSame(['Beta'], $c->relatedProducts()->pluck('name')->all());
    }

    public function test_a_link_that_came_in_one_way_stays_so_when_either_product_is_saved(): void
    {
        [$a, $b, $c] = [$this->product('Alpha'), $this->product('Beta'), $this->product('Gamma')];
        \Illuminate\Support\Facades\DB::table('product_related')->insert(['product_id' => $a->id, 'related_id' => $b->id, 'sort_order' => 0]);
        $names = fn (Product $p) => $p->relatedProducts()->pluck('name')->all();

        RelatedProducts::save($a, [$b->id]);
        RelatedProducts::save($b, []);
        $this->assertSame([['Beta'], []], [$names($a), $names($b)]);

        RelatedProducts::save($a, [$b->id, $c->id]);
        $this->assertSame([['Beta', 'Gamma'], [], ['Alpha']], [$names($a), $names($b), $names($c)]);
        RelatedProducts::save($a, []);
        $this->assertSame([[], [], []], [$names($a), $names($b), $names($c)]);
    }

    public function test_the_search_finds_by_name_or_sku_and_leaves_the_product_itself_out(): void
    {
        $a = $this->product('Canvas Bag');
        $this->product('Canvas Belt', ['is_active' => false]);
        $this->getJson(route('admin.products.search', ['q' => 'canvas']))->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->getJson(route('admin.products.search', ['q' => 'canvas', 'except' => $a->id]))->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.name', 'Canvas Belt')->assertJsonPath('0.note', 'DEMO-canvas-belt (off)');
        $this->getJson(route('admin.products.search', ['q' => '%']))->assertOk()->assertJsonCount(0);
    }

    public function test_lists_about_a_product(): void
    {
        $brand = Brand::create(['store_id' => $this->store->id, 'name' => 'Aurora', 'slug' => 'aurora', 'is_active' => true]);
        $cat = fn (string $n, ?int $parent = null) => Category::create(['store_id' => $this->store->id, 'name' => $n, 'slug' => Str::slug($n), 'is_active' => true, 'parent_id' => $parent]);
        $bags = $cat('Bags');
        $totes = $cat('Totes', $bags->id);
        $packs = $cat('Backpacks', $bags->id);
        $main = $this->product('Main', ['brand_id' => $brand->id]);
        $main->categories()->sync([$bags->id, $totes->id]);
        $tote = $this->product('Tote');
        $tote->categories()->sync([$bags->id, $totes->id]);
        $pack = $this->product('Backpack', ['brand_id' => $brand->id]);
        $pack->categories()->sync([$packs->id]);
        $off = $this->product('Switched off', ['brand_id' => $brand->id, 'is_active' => false]);
        $off->categories()->sync([$totes->id]);
        RelatedProducts::save($main, [$off->id, $pack->id]);
        $about = ['about' => [$main->id]];

        $this->assertSame(['Backpack'], $this->names($about + ['relation' => 'related']), 'Only what a shopper may see.');
        $this->assertSame(['Tote'], $this->names($about + ['relation' => 'category']));
        $this->assertEqualsCanonicalizing(['Tote', 'Backpack'], $this->names($about + ['relation' => 'parent_category']));
        $this->assertSame(['Backpack'], $this->names($about + ['relation' => 'brand']));
        $this->assertSame([], $this->names(['relation' => 'brand']), 'A list about nothing is empty.');
        $this->assertSame([], $this->names(['about' => [$tote->id], 'relation' => 'brand']));

        foreach ([[$main, $pack], [$main, $pack, $tote], [$tote]] as $bought) {
            $order = Order::create(['store_id' => $this->store->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.com', 'subtotal' => 1, 'total' => 1]);
            foreach ($bought as $p) {
                OrderProduct::create(['order_id' => $order->id, 'product_id' => $p->id, 'name' => $p->name, 'quantity' => 1, 'price' => 1, 'total' => 1]);
            }
        }
        $this->assertSame(['Backpack', 'Tote'], $this->names($about + ['relation' => 'also_bought']));
        $this->assertSame([$main->id => 2, $tote->id => 2, $off->id => 0], ProductFeed::unitsSold([$main->id, $tote->id, $off->id]));
    }

    public function test_a_list_mixes_categories_brands_prices_stock_and_variations(): void
    {
        $brand = Brand::create(['store_id' => $this->store->id, 'name' => 'Aurora', 'slug' => 'aurora', 'is_active' => true]);
        $a = $this->product('Cheap', ['price' => 50, 'brand_id' => $brand->id]);
        $b = $this->product('Dear', ['price' => 500, 'brand_id' => $brand->id, 'quantity' => 1]);
        $this->product('Other brand', ['price' => 60]);
        $type = $a->variantTypes()->create(['name' => 'Color', 'sort_order' => 0]);
        $type->values()->create(['value' => 'Red', 'sort_order' => 0]);

        $this->assertSame(['Cheap'], $this->names(['brands' => [$brand->id], 'max_price' => 100]));
        $this->assertSame(['Dear'], $this->names(['min_price' => 100]));
        $this->assertSame(['Dear'], $this->names(['brands' => [$brand->id], 'max_quantity' => 2]));
        $this->assertSame(['Cheap'], $this->names(['options' => ['Color' => ['Red', 'Blue']]]));
        $this->assertSame([], $this->names(['brands' => [999999]]), 'A brand that is gone shows nothing, not everything.');
    }
}
