<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaPath;
use Tests\TestCase;

/** The store's own values in config/media.php. */
class MediaStoreConfigTest extends TestCase
{
    public function test_media_defaults(): void
    {
        $media = config('media');

        $this->assertSame('public', $media['disk']);
        $this->assertSame('media', $media['root']);
        $this->assertSame('/storage', $media['url']);
        $this->assertSame('cache', $media['cache_dir']);
        $this->assertSame(['thumb' => ['side' => 200], 'preview' => ['side' => 500]], $media['sizes']);
        $this->assertFalse($media['webp_to_jpeg']);
        $this->assertFalse($media['slug_names']);
        $this->assertSame('products', $media['product_folder']);
        $this->assertSame(['products'], $media['fixed_folders']);
        $this->assertSame(36000000, $media['limits']['max_decode_pixels']);
        $this->assertSame(104857600, $media['video']['max_bytes']);
        $this->assertTrue($media['routes']['enabled']);
        $this->assertSame('admin', $media['routes']['prefix']);
        $this->assertSame('admin.shell', $media['layout']);
        MediaPath::assertConfig();
    }
}
