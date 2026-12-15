<?php

namespace Tests\Feature\Images;

use App\Support\Images\ImageCache;
use App\Support\Images\ImageSizes;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\TestCase;

/** A sized copy is made the first time its address is asked for, and only at the store's sizes. */
class ImageCacheRouteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['media.root' => 'media', 'media.url' => '/storage', 'media.cache_dir' => 'cache']);
        Storage::disk('public')->put('media/products/demo-001.jpg', Images::jpeg(600, 300));
    }

    public function test_a_missing_copy_is_made_and_returned_without_a_cookie(): void
    {
        $url = ImageCache::url('media/products/demo-001.jpg', 'product_card');
        $this->assertSame('/storage/cache/media/products/demo-001-400x400.webp', $url);

        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->assertSame([], $response->headers->getCookies());
        Storage::disk('public')->assertExists('cache/media/products/demo-001-400x400.webp');
        $info = getimagesize(Storage::disk('public')->path('cache/media/products/demo-001-400x400.webp'));
        $this->assertSame([400, 400, IMAGETYPE_WEBP], [$info[0], $info[1], $info[2]]);
    }

    public function test_the_double_size_and_the_widths_are_made_too(): void
    {
        $this->assertSame(
            '/storage/cache/media/products/demo-001-400x400.webp 400w, /storage/cache/media/products/demo-001-800x800.webp 800w',
            ImageCache::srcset('media/products/demo-001.jpg'),
        );
        $this->get('/storage/cache/media/products/demo-001-800x800.webp')->assertOk();
        $this->get('/storage/cache/media/products/demo-001-480w.webp')->assertOk();
    }

    public function test_a_deleted_cache_folder_is_made_again_on_the_next_view(): void
    {
        $this->get('/storage/cache/media/products/demo-001-400x400.webp')->assertOk();
        Storage::disk('public')->deleteDirectory('cache');

        $this->get('/storage/cache/media/products/demo-001-400x400.webp')->assertOk();
        Storage::disk('public')->assertExists('cache/media/products/demo-001-400x400.webp');
    }

    public function test_only_the_stores_sizes_and_real_pictures_are_made(): void
    {
        $this->get('/storage/cache/media/products/demo-001-401x401.webp')->assertNotFound();
        $this->get('/storage/cache/media/products/demo-001-333w.webp')->assertNotFound();
        $this->get('/storage/cache/media/products/missing-400x400.webp')->assertNotFound();
        $this->get('/storage/cache/media/../../.env-400x400.webp')->assertNotFound();
        // A copy is never taken for an original, so copies of copies cannot fill the disk.
        $this->get('/storage/cache/media/products/demo-001-400x400.webp')->assertOk();
        $this->get('/storage/cache/cache/media/products/demo-001-400x400-400x400.webp')->assertNotFound();
        $this->get('/storage/cache/cache%5Cmedia/products/demo-001-400x400-400x400.webp')->assertNotFound();
        Storage::disk('public')->delete('cache/media/products/demo-001-400x400.webp');
        $this->assertFalse($this->get('/storage/cache/media/products/demo-001-400x400.jpg')->isOk());

        $this->assertSame(['demo-001.jpg'], array_map('basename', Storage::disk('public')->allFiles('media/products')));
        $this->assertSame([], Storage::disk('public')->allFiles('cache'));
    }

    public function test_a_theme_may_set_its_own_sizes(): void
    {
        ImageSizes::useTheme(fn () => ['boxes' => ['product_card' => ['width' => 300, 'height' => 450, 'crop' => true]]]);

        $this->assertSame('/storage/cache/media/products/demo-001-300x450c.webp', ImageCache::url('media/products/demo-001.jpg'));
        $this->get('/storage/cache/media/products/demo-001-300x450c.webp')->assertOk();
        $this->assertSame(['width' => 300, 'height' => 450, 'crop' => true], ImageSizes::box('product_card'));
        // The other boxes keep the store's defaults.
        $this->assertSame(['width' => 120, 'height' => 120, 'crop' => false], ImageSizes::box('cart'));
    }
}
