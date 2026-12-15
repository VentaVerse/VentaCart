<?php

namespace Tests\Feature\Images;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\TestCase;

/** media:cache makes the copies pages show ahead of time. */
class MakeImageCacheTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['media.root' => 'media', 'media.cache_dir' => 'cache', 'images.widths' => [480]]);
    }

    public function test_every_box_of_a_product_picture_is_made(): void
    {
        Storage::disk('public')->put('media/products/demo-001.jpg', Images::jpeg(600, 600));
        Product::create(['store_id' => 1, 'name' => 'Demo Product', 'slug' => 'demo-product', 'sku' => 'DEMO-001', 'price' => 100, 'is_active' => true, 'image' => 'media/products/demo-001.jpg']);

        $this->artisan('media:cache')->assertSuccessful();

        Storage::disk('public')->assertExists([
            'cache/media/products/demo-001-400x400.webp',
            'cache/media/products/demo-001-800x800.webp',
            'cache/media/products/demo-001-1600x1600.webp',
            'cache/media/products/demo-001-120x120.webp',
        ]);
        Storage::disk('public')->assertMissing('cache/media/products/demo-001-480w.webp');
    }

    public function test_widths_are_made_for_every_library_picture_when_asked(): void
    {
        Storage::disk('public')->put('media/banners/sale.png', Images::png(900, 300));
        Storage::disk('public')->put('media/banners/notes.txt', 'not a picture');

        $this->artisan('media:cache', ['--widths' => true])->assertSuccessful();

        Storage::disk('public')->assertExists('cache/media/banners/sale-480w.webp');
        $this->assertSame(['cache/media/banners/sale-480w.webp'], Storage::disk('public')->allFiles('cache'));
    }
}
