<?php

namespace Tests\Feature\Media;

use App\Support\Images\ImageCache;
use App\Support\Media\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Media\Fixtures\Images;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/** A move refreshes the storefront's cached settings and menus, and takes the picture's copies with it. */
class StorefrontSettingsInStepTest extends TestCase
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

    public function test_a_move_forgets_the_cached_settings_and_the_old_copies(): void
    {
        Storage::disk('public')->put('media/banners/summer.png', Images::png(8, 8));
        $this->get((string) ImageCache::url('media/banners/summer.png'))->assertOk();
        Storage::disk('public')->assertExists('cache/media/banners/summer-400x400.webp');
        Cache::put('nav_subcategories', ['cached'], 600);

        app(MediaLibrary::class)->move(['media/banners/summer.png'], 'media/sale', MediaUser::make());

        Storage::disk('public')->assertMissing('cache/media/banners/summer-400x400.webp');
        $this->assertFalse(Cache::has('nav_subcategories'));
    }

    public function test_a_delete_takes_the_copies_with_it(): void
    {
        Storage::disk('public')->put('media/banners/summer.png', Images::png(8, 8));
        $this->get((string) ImageCache::url('media/banners/summer.png'))->assertOk();

        app(MediaLibrary::class)->delete(['media/banners/summer.png'], MediaUser::make());

        Storage::disk('public')->assertMissing('cache/media/banners/summer-400x400.webp');
    }
}
