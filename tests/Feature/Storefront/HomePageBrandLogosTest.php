<?php

namespace Tests\Feature\Storefront;

use App\Models\Brand;
use App\Models\HomeSection;
use App\Models\Store;
use App\Models\User;
use App\Services\ThemeService;
use App\Support\HomePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The home page list's Brand logos type: what it saves, and which logos it shows. */
class HomePageBrandLogosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['id' => 1], ['name' => 'Demo Store', 'code' => 'demo']);
    }

    private function brand(string $name, ?string $image = 'brands/demo.png', int $sort = 0, bool $active = true): Brand
    {
        return Brand::create([
            'store_id' => 1, 'name' => $name, 'slug' => strtolower($name), 'image' => $image,
            'sort_order' => $sort, 'is_active' => $active,
        ]);
    }

    private function section(array $brandIds = []): array
    {
        HomeSection::create([
            'theme' => app(ThemeService::class)->getActiveTheme(),
            'type' => HomeSection::TYPE_BRANDS,
            'heading' => 'Our brands',
            'is_enabled' => true,
            'sort_order' => 1,
            'settings' => ['brand_ids' => $brandIds],
        ]);
        Cache::forget(HomePage::CACHE_KEY);

        return collect(HomePage::sections())->firstWhere('type', HomeSection::TYPE_BRANDS) ?? [];
    }

    public function test_it_is_offered_after_category_row(): void
    {
        $types = array_keys(HomeSection::TYPES);

        $this->assertSame('Brand logos', HomeSection::TYPES[HomeSection::TYPE_BRANDS]);
        $this->assertSame(array_search(HomeSection::TYPE_CATEGORIES, $types, true) + 1, array_search(HomeSection::TYPE_BRANDS, $types, true));
    }

    public function test_with_none_picked_it_shows_every_active_brand_with_a_logo_in_the_brands_order(): void
    {
        $this->brand('Vireo', sort: 2);
        $this->brand('Aurora', sort: 1);
        $this->brand('Plain', image: null);
        $this->brand('Hidden', active: false);

        $section = $this->section();

        $this->assertSame(['Aurora', 'Vireo'], $section['brands']->pluck('name')->all());
    }

    public function test_picked_brands_show_in_the_picked_order_and_a_brand_without_a_logo_is_left_out(): void
    {
        $a = $this->brand('Aurora');
        $b = $this->brand('Kestrel');
        $plain = $this->brand('Plain', image: '');

        $section = $this->section([$b->id, $plain->id, $a->id]);

        $this->assertSame(['Kestrel', 'Aurora'], $section['brands']->pluck('name')->all());
    }

    public function test_the_section_is_left_out_when_no_logo_is_left(): void
    {
        $plain = $this->brand('Plain', image: null);

        $this->assertSame([], $this->section([$plain->id]));
    }

    public function test_saving_keeps_the_picked_brands_and_checks_them(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->brand('Aurora');
        $b = $this->brand('Kestrel');

        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BRANDS, 'heading' => 'Our brands', 'is_enabled' => '1',
            'brand_ids' => [$b->id, $a->id],
        ])->assertSessionHasNoErrors();
        $this->assertSame([$b->id, $a->id], HomeSection::sole()->setting('brand_ids'));

        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BRANDS, 'brand_ids' => [999999],
        ])->assertSessionHasErrors('brand_ids.0');

        $this->post(route('admin.home-page.store'), [
            'type' => HomeSection::TYPE_BRANDS, 'brand_ids' => range(1, HomeSection::PICKS_MAX + 1),
        ])->assertSessionHasErrors('brand_ids');
    }
}
