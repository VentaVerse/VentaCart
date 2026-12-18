<?php

namespace Tests\Feature\Storefront;

use App\Models\Product;
use App\Models\ProductImage;
use App\Support\Images\ImageCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Search suggestions show each product's picture as its card does: the main picture
 * first, then the first gallery picture, else none. Themes read it from the image field.
 */
class SearchSuggestionPictureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
    }

    private function product(string $name, ?string $image = null): Product
    {
        return Product::create([
            'store_id' => 1, 'name' => $name, 'slug' => \Illuminate\Support\Str::slug($name),
            'sku' => 'DEMO-'.\Illuminate\Support\Str::upper(\Illuminate\Support\Str::random(6)),
            'price' => 500, 'quantity' => 5, 'is_active' => true, 'image' => $image,
        ]);
    }

    private function suggestion(string $query): array
    {
        $items = $this->getJson('/search/autocomplete?q='.urlencode($query))->assertOk()->json();
        $this->assertCount(1, $items);

        return $items[0];
    }

    public function test_a_product_with_only_a_main_picture_shows_it(): void
    {
        $this->product('Demo Cable', 'products/demo-cable.jpg');

        $item = $this->suggestion('Demo Cable');

        $this->assertSame(ImageCache::url('products/demo-cable.jpg', 'product_thumb'), $item['image']);
        $this->assertNotNull($item['image']);
        $this->assertSame(['name', 'slug', 'price', 'image', 'url'], array_keys($item));
    }

    public function test_the_main_picture_comes_before_the_gallery(): void
    {
        $product = $this->product('Demo Charger', 'products/charger-main.jpg');
        ProductImage::create(['product_id' => $product->id, 'path' => 'products/charger-side.jpg', 'sort_order' => 0]);

        $this->assertSame(ImageCache::url('products/charger-main.jpg', 'product_thumb'), $this->suggestion('Demo Charger')['image']);
    }

    public function test_a_product_with_only_gallery_pictures_shows_the_first(): void
    {
        $product = $this->product('Demo Stand');
        ProductImage::create(['product_id' => $product->id, 'path' => 'products/stand-2.jpg', 'sort_order' => 2]);
        ProductImage::create(['product_id' => $product->id, 'path' => 'products/stand-1.jpg', 'sort_order' => 1]);

        $this->assertSame(ImageCache::url('products/stand-1.jpg', 'product_thumb'), $this->suggestion('Demo Stand')['image']);
    }

    public function test_a_product_with_no_picture_has_none(): void
    {
        $this->product('Demo Case');

        $this->assertNull($this->suggestion('Demo Case')['image']);
    }

    public function test_an_inactive_product_is_not_suggested(): void
    {
        $this->product('Demo Hidden', 'products/hidden.jpg')->update(['is_active' => false]);

        $this->getJson('/search/autocomplete?q=Demo+Hidden')->assertOk()->assertExactJson([]);
    }
}
