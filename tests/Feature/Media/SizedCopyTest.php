<?php

namespace Tests\Feature\Media;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\InteractsWithMedia;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/** The sized WebP copies pages show: fitted on white, cropped, or at a width. */
class SizedCopyTest extends TestCase
{
    use InteractsWithMedia;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMedia();
    }

    private function cache(): MediaCache
    {
        return app(MediaCache::class);
    }

    /** @return array{0: int, 1: int, 2: int} */
    private function info(string $path): array
    {
        $info = getimagesize(Storage::disk('public')->path($path));

        return [$info[0], $info[1], $info[2]];
    }

    /** @return array{red: int, green: int, blue: int, alpha: int} */
    private function pixel(string $path, int $x, int $y): array
    {
        $image = imagecreatefromwebp(Storage::disk('public')->path($path));

        return imagecolorsforindex($image, imagecolorat($image, $x, $y));
    }

    public function test_the_names_carry_the_size_and_read_back(): void
    {
        $this->assertSame('cache/catalog/x/a-400x300.webp', MediaCache::sizedTarget('catalog/x/a.png', 400, 300));
        $this->assertSame('cache/catalog/x/a-400x300c.webp', MediaCache::sizedTarget('catalog/x/a.png', 400, 300, true));
        $this->assertSame('cache/catalog/a-1280w.webp', MediaCache::sizedTarget('catalog/a.jpg', 1280));

        $this->assertSame(['stem' => 'catalog/x/a', 'width' => 400, 'height' => 300, 'crop' => true], MediaCache::parseSized('cache/catalog/x/a-400x300c.webp'));
        $this->assertSame(['stem' => 'catalog/a', 'width' => 1280, 'height' => 0, 'crop' => false], MediaCache::parseSized('cache/catalog/a-1280w.webp'));
        $this->assertNull(MediaCache::parseSized('cache/catalog/a-200x200.jpg'));
        $this->assertNull(MediaCache::parseSized('catalog/a-400x400.webp'));
    }

    public function test_a_wide_picture_is_fitted_on_white_in_its_box(): void
    {
        $this->putFile('catalog/x/a.png', Images::png(400, 200));

        $copy = $this->cache()->sized('catalog/x/a.png', 300, 300);

        $this->assertSame('cache/catalog/x/a-300x300.webp', $copy);
        $this->assertSame([300, 300, IMAGETYPE_WEBP], $this->info($copy));
        foreach (['red', 'green', 'blue'] as $channel) {
            $this->assertGreaterThanOrEqual(250, $this->pixel($copy, 150, 5)[$channel], "The band above the picture is white ({$channel}).");
        }
        $center = $this->pixel($copy, 150, 150);
        $this->assertGreaterThan(150, $center['red']);
        $this->assertLessThan(80, $center['green']);
    }

    public function test_a_cropped_box_is_filled_by_the_picture(): void
    {
        $this->putFile('catalog/x/a.png', Images::png(400, 200));

        $copy = $this->cache()->sized('catalog/x/a.png', 300, 300, true);

        $this->assertSame([300, 300, IMAGETYPE_WEBP], $this->info($copy));
        $this->assertLessThan(80, $this->pixel($copy, 150, 5)['green'], 'No white band: the picture fills the box.');
    }

    public function test_a_width_keeps_the_shape_and_never_enlarges(): void
    {
        $this->putFile('catalog/a.jpg', Images::jpeg(800, 400));

        $this->assertSame([640, 320, IMAGETYPE_WEBP], $this->info($this->cache()->sized('catalog/a.jpg', 640)));
        $this->assertSame([800, 400, IMAGETYPE_WEBP], $this->info($this->cache()->sized('catalog/a.jpg', 1920)));
    }

    public function test_a_deleted_cache_folder_is_made_again(): void
    {
        $this->putFile('catalog/a.jpg', Images::jpeg(300, 300));
        $copy = $this->cache()->sized('catalog/a.jpg', 100, 100);
        Storage::disk('public')->deleteDirectory('cache');

        $this->assertSame($copy, $this->cache()->sized('catalog/a.jpg', 100, 100));
        Storage::disk('public')->assertExists($copy);
    }

    public function test_no_copy_of_what_is_not_a_picture_or_lies_outside_the_root(): void
    {
        $this->putFile('catalog/a.jpg', 'not a picture');

        $this->assertNull($this->cache()->sized('catalog/a.jpg', 100, 100));
        $this->assertNull($this->cache()->sized('catalog/missing.jpg', 100, 100));
        $this->assertNull($this->cache()->sized('../outside.jpg', 100, 100));
        $this->assertNull($this->cache()->sized('cache/catalog/a-100x100.webp', 50, 50));
        $this->assertNull($this->cache()->sized('cache\\catalog/a-100x100.webp', 50, 50));
        $this->assertNull($this->cache()->sized('/cache/catalog/a-100x100.webp', 50, 50));
    }

    public function test_a_moved_or_deleted_picture_takes_its_sized_copies_with_it(): void
    {
        $user = MediaUser::make();
        $library = app(MediaLibrary::class);
        Storage::disk('public')->makeDirectory('catalog');
        [$path] = $library->upload([Images::upload('front.png', Images::png(300, 300))], 'catalog', $user);
        $box = $this->cache()->sized($path, 100, 100);
        $wide = $this->cache()->sized($path, 200);
        $library->makeFolder('catalog', 'Shelf', $user);

        $library->move([$path], 'catalog/Shelf', $user);

        Storage::disk('public')->assertMissing([$box, $wide]);
    }
}
