<?php

namespace Tests\Feature\Api;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Store;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A product read through the API carries every picture with an address a client can fetch:
 * the main picture (kept on the product) first, then the gallery. A path alone cannot be
 * fetched, and a product with only a main picture used to read as having none.
 */
class ErpProductImagesReadTest extends TestCase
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

    private function product(array $attributes = []): Product
    {
        return Product::create($attributes + [
            'store_id' => 1, 'name' => 'Demo Kettle', 'slug' => 'demo-kettle', 'sku' => 'DEMO-001',
            'price' => 1200, 'quantity' => 10, 'is_active' => true,
        ]);
    }

    public function test_a_product_with_only_a_main_picture_reads_with_that_picture(): void
    {
        $this->product(['image' => 'media/products/demo/kettle.jpg']);

        $response = $this->withToken('erp-test-token')->getJson('/api/v1/products/DEMO-001')->assertOk();

        $body = $response->json('data') ?? $response->json();
        $this->assertSame(url('/storage/media/products/demo/kettle.jpg'), $body['image']);
        $this->assertSame('media/products/demo/kettle.jpg', $body['image_path']);
        $this->assertCount(1, $body['images']);
        $this->assertSame(['id' => null, 'path' => 'media/products/demo/kettle.jpg', 'url' => url('/storage/media/products/demo/kettle.jpg'), 'sort_order' => 0, 'main' => true], $body['images'][0]);
    }

    public function test_the_gallery_follows_the_main_picture_with_addresses(): void
    {
        $product = $this->product(['image' => 'media/products/demo/kettle.jpg']);
        ProductImage::create(['product_id' => $product->id, 'path' => 'media/products/demo/kettle side.jpg', 'sort_order' => 2]);
        ProductImage::create(['product_id' => $product->id, 'path' => 'media/products/demo/kettle-top.jpg', 'sort_order' => 1]);
        ProductImage::create(['product_id' => $product->id, 'path' => 'media/products/demo/kettle.jpg', 'sort_order' => 3]);

        $response = $this->withToken('erp-test-token')->getJson('/api/v1/products/DEMO-001')->assertOk();

        $images = ($response->json('data') ?? $response->json())['images'];
        $this->assertSame(['media/products/demo/kettle.jpg', 'media/products/demo/kettle-top.jpg', 'media/products/demo/kettle side.jpg'], array_column($images, 'path'));
        $this->assertSame([true, false, false], array_column($images, 'main'));
        $this->assertSame(url('/storage/media/products/demo/kettle%20side.jpg'), $images[2]['url']);
        $this->assertIsInt($images[1]['id']);
    }

    public function test_the_product_list_carries_the_pictures_too(): void
    {
        $this->product(['image' => 'media/products/demo/kettle.jpg']);
        $this->product(['name' => 'Demo Mug', 'slug' => 'demo-mug', 'sku' => 'DEMO-002']);

        $rows = collect($this->withToken('erp-test-token')->getJson('/api/v1/products')->assertOk()->json('data'))->keyBy('sku');

        $this->assertSame(url('/storage/media/products/demo/kettle.jpg'), $rows['DEMO-001']['images'][0]['url']);
        $this->assertSame(url('/storage/media/products/demo/kettle.jpg'), $rows['DEMO-001']['image']);
        $this->assertSame([], $rows['DEMO-002']['images']);
        $this->assertNull($rows['DEMO-002']['image']);
    }
}
