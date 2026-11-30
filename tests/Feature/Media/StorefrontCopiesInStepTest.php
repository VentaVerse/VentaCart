<?php

namespace Tests\Feature\Media;

use App\Jobs\MakeImageRenditions;
use App\Support\ImageRenditions;
use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/**
 * The store keeps what the storefront derives from library files in step with the library's
 * events: the smaller copies a page draws (ImageRenditions) and the cached settings and menus.
 */
class StorefrontCopiesInStepTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('public')->makeDirectory('media/banners');
        Storage::disk('public')->makeDirectory('media/sale');
    }

    private function library(): MediaLibrary
    {
        return app(MediaLibrary::class);
    }

    /** Copies as ImageRenditions keeps them, so the test can see them go. */
    private function putCopies(string $path): array
    {
        $copies = [ImageRenditions::path($path, 320), ImageRenditions::path($path, 640), ImageRenditions::FOLDER.'/'.$path.'.json'];
        foreach ($copies as $copy) {
            Storage::disk('public')->put($copy, 'copy');
        }

        return $copies;
    }

    public function test_an_upload_queues_the_new_pictures_copies(): void
    {
        // Photos other tests met are still waiting in this process: send them first.
        Queue::fake();
        ImageRenditions::dispatchQueued();
        Queue::fake();

        $paths = $this->library()->upload([Images::upload('summer.png', Images::png(8, 8))], 'media/banners', MediaUser::make());
        ImageRenditions::dispatchQueued();

        $this->assertSame(['media/banners/summer.png'], $paths);
        Queue::assertPushed(MakeImageRenditions::class, fn (MakeImageRenditions $job): bool => $job->path === 'media/banners/summer.png');
        Queue::assertPushed(MakeImageRenditions::class, 1);
    }

    public function test_a_move_forgets_the_old_copies_and_the_cached_settings(): void
    {
        Storage::disk('public')->put('media/banners/summer.png', Images::png(8, 8));
        $copies = $this->putCopies('media/banners/summer.png');
        Cache::put('nav_subcategories', ['cached'], 600);

        $this->library()->move(['media/banners/summer.png'], 'media/sale');

        foreach ($copies as $copy) {
            Storage::disk('public')->assertMissing($copy);
        }
        $this->assertFalse(Cache::has('nav_subcategories'));
    }

    public function test_a_folder_move_forgets_the_copies_of_every_picture_inside(): void
    {
        Storage::disk('public')->put('media/banners/hero/front.png', Images::png(8, 8));
        $copies = $this->putCopies('media/banners/hero/front.png');

        $this->library()->move(['media/banners/hero'], 'media/sale');

        Storage::disk('public')->assertExists('media/sale/hero/front.png');
        foreach ($copies as $copy) {
            Storage::disk('public')->assertMissing($copy);
        }
    }

    public function test_a_delete_forgets_the_copies(): void
    {
        Storage::disk('public')->put('media/banners/old.png', Images::png(8, 8));
        $copies = $this->putCopies('media/banners/old.png');
        $kept = $this->putCopies('media/banners/other.png');

        $this->library()->delete(['media/banners/old.png']);

        foreach ($copies as $copy) {
            Storage::disk('public')->assertMissing($copy);
        }
        foreach ($kept as $copy) {
            Storage::disk('public')->assertExists($copy);
        }
    }
}
