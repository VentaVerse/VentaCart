<?php

namespace Tests\Feature\Storefront;

use App\Models\HomeSection;
use App\Models\MediaFile;
use App\Models\Store;
use App\Models\User;
use App\Services\ThemeService;
use App\Support\HomePage;
use App\Support\Images\BannerSize;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The banner slider's size and the Banner row type: what they save, and how photos are drawn. */
class HomePageBannersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['id' => 1], ['name' => 'Demo Store', 'code' => 'demo']);
        Storage::fake(config('media.disk'));
        foreach (['big' => [2000, 900], 'small' => [400, 400]] as $name => [$w, $h]) {
            $image = imagecreatetruecolor($w, $h);
            ob_start();
            imagejpeg($image);
            Storage::disk(config('media.disk'))->put("media/banners/{$name}.jpg", (string) ob_get_clean());
        }
        MediaFile::create(['path' => 'media/banners/big.jpg', 'width' => 2000, 'height' => 900, 'bytes' => 1000, 'mime' => 'image/jpeg']);
        MediaFile::create(['path' => 'media/banners/small.jpg', 'width' => 400, 'height' => 400, 'bytes' => 1000, 'mime' => 'image/jpeg']);
    }

    private function section(string $type, array $settings): array
    {
        HomeSection::create([
            'theme' => app(ThemeService::class)->getActiveTheme(),
            'type' => $type, 'is_enabled' => true, 'sort_order' => 1, 'settings' => $settings,
        ]);
        Cache::forget(HomePage::CACHE_KEY);

        return collect(HomePage::sections())->firstWhere('type', $type) ?? [];
    }

    private function item(string $image, array $extra = []): array
    {
        return array_merge(['image' => $image, 'heading' => null, 'text' => null, 'link' => null, 'button' => null], $extra);
    }

    public function test_banner_row_is_offered_after_banner_slider(): void
    {
        $types = array_keys(HomeSection::TYPES);

        $this->assertSame('Banner row', HomeSection::TYPES[HomeSection::TYPE_BANNERS]);
        $this->assertSame(array_search(HomeSection::TYPE_SLIDER, $types, true) + 1, array_search(HomeSection::TYPE_BANNERS, $types, true));
    }

    public function test_a_slider_saved_before_sliders_had_a_size_draws_as_it_did(): void
    {
        $section = $this->section(HomeSection::TYPE_SLIDER, ['slides' => [$this->item('media/banners/small.jpg')]]);

        $this->assertNull($section['size']);
        $this->assertTrue($section['slides'][0]['fills']);
    }

    public function test_a_photo_smaller_than_the_size_is_drawn_at_its_own_size(): void
    {
        $section = $this->section(HomeSection::TYPE_SLIDER, [
            'width' => 1280, 'height' => 560,
            'slides' => [$this->item('media/banners/big.jpg'), $this->item('media/banners/small.jpg')],
        ]);

        $this->assertSame(['width' => 1280, 'height' => 560], $section['size']);
        $this->assertTrue($section['slides'][0]['fills']);
        $this->assertFalse($section['slides'][1]['fills']);
        $this->assertSame(['width' => 400, 'height' => 400], $section['slides'][1]['photo']);
    }

    public function test_a_banner_row_leaves_out_banners_without_an_image_and_draws_nothing_when_none_are_left(): void
    {
        $section = $this->section(HomeSection::TYPE_BANNERS, [
            'width' => 640, 'height' => 400,
            'banners' => [$this->item('media/banners/big.jpg'), $this->item(''), $this->item('media/banners/small.jpg')],
        ]);
        $this->assertSame(['media/banners/big.jpg', 'media/banners/small.jpg'], array_column($section['banners'], 'image'));

        HomeSection::query()->delete();
        $this->assertSame([], $this->section(HomeSection::TYPE_BANNERS, ['width' => 640, 'height' => 400, 'banners' => [$this->item('')]]));
    }

    public function test_saving_checks_the_size_and_the_number_of_banners(): void
    {
        $this->actingAs(User::factory()->create());
        $banner = fn (string $image) => ['image' => $image, 'heading' => 'Demo', 'link' => '/sale'];

        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BANNERS, 'is_enabled' => '1', 'width' => 640, 'height' => 400,
            'banners' => [$banner('media/banners/big.jpg'), $banner('media/banners/small.jpg')],
        ])->assertSessionHasNoErrors();
        $saved = HomeSection::sole();
        $this->assertSame(640, $saved->setting('width'));
        $this->assertSame(400, $saved->setting('height'));
        $this->assertCount(2, $saved->setting('banners'));

        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BANNERS, 'width' => 640, 'height' => 400, 'banners' => [$banner('media/banners/big.jpg')],
        ])->assertSessionHasErrors('banners');
        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BANNERS, 'width' => 640, 'height' => 400,
            'banners' => array_fill(0, 4, $banner('media/banners/big.jpg')),
        ])->assertSessionHasErrors('banners');
        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_SLIDER, 'width' => 50, 'height' => 99999, 'slides' => [$banner('media/banners/big.jpg')],
        ])->assertSessionHasErrors(['width', 'height']);
    }

    public function test_the_form_shows_the_size_and_marks_a_photo_too_small(): void
    {
        $this->actingAs(User::factory()->create());
        $section = HomeSection::create([
            'theme' => app(ThemeService::class)->getActiveTheme(), 'type' => HomeSection::TYPE_SLIDER, 'is_enabled' => true, 'sort_order' => 1,
            'settings' => ['width' => 1280, 'height' => 560, 'slides' => [$this->item('media/banners/big.jpg'), $this->item('media/banners/small.jpg')]],
        ]);

        $html = $this->get(route('admin.home-page.edit', $section))->assertOk()->getContent();

        $this->assertStringContainsString('1280 x 560', $html);
        $this->assertStringContainsString('400 x 400, too small', $html);
        $this->assertStringNotContainsString('2000 x 900, too small', $html);
    }

    public function test_a_new_section_starts_from_the_types_size(): void
    {
        $this->assertSame(['width' => 1280, 'height' => 560], BannerSize::defaults(HomeSection::TYPE_SLIDER));
        $this->assertSame(['width' => 640, 'height' => 400], BannerSize::defaults(HomeSection::TYPE_BANNERS));
        $this->assertFalse(BannerSize::fills(['width' => 1280, 'height' => 500], ['width' => 1280, 'height' => 560]));
        $this->assertTrue(BannerSize::fills(['width' => 1280, 'height' => 560], ['width' => 1280, 'height' => 560]));
    }
}
