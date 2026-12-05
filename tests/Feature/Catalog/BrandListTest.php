<?php

namespace Tests\Feature\Catalog;

use App\Models\Brand;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The brand list and the brand page, drawn with the admin UI kit: the header
 * with New brand, the search, the table with each brand's menu, the bulk bar,
 * the pager and the empty states; then the record with its Details, SEO,
 * Status and Image, and Save in the header.
 */
class BrandListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function brand(string $name, array $attributes = []): Brand
    {
        return Brand::create([
            'store_id' => 1,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'is_active' => true,
            ...$attributes,
        ]);
    }

    /** The text inside the page's content region, tags stripped. */
    private function contentText(string $html): string
    {
        preg_match('/<main\b.*?<\/main>/s', $html, $m);

        return preg_replace('/\s+/', ' ', strip_tags($m[0] ?? ''));
    }

    public function test_the_header_offers_new_brand_and_the_tool_row_searches(): void
    {
        $this->brand('Demo Brand');

        $html = $this->get(route('admin.brands.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Brands</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">1 brand.</p>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.brands.create'), '/') . '" class="btn btn--primary">.*?New brand\s*<\/a>/s',
            $html,
        );
        $this->assertStringContainsString('<input class="input" type="search" name="search" value="" placeholder="Brand name"', $html);
        $this->assertStringNotContainsString('Clear search', $html);
    }

    public function test_each_row_shows_the_logo_name_product_count_and_status_and_no_sort_column(): void
    {
        $brand = $this->brand('Demo Brand', ['image' => 'media/brands/demo.png', 'sort_order' => 7]);
        $this->brand('Quiet Brand', ['is_active' => false]);
        Product::create(['store_id' => 1, 'name' => 'Demo Mug', 'slug' => 'demo-mug', 'price' => 10, 'brand_id' => $brand->id]);

        $html = $this->get(route('admin.brands.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<tr data-brand="' . $brand->id . '">.*?<img class="thumb" src="[^"]+" alt=""/s', $html);
        $this->assertStringContainsString('<a class="pname__name rowlink" href="' . route('admin.brands.edit', $brand) . '">Demo Brand</a>', $html);
        $this->assertStringContainsString('<span class="mono" data-products>1</span>', $html);
        $this->assertStringContainsString('<span class="thumb thumb--none" aria-hidden="true">', $html);
        preg_match('/<thead[^>]*>(.*?)<\/thead>/s', $html, $head);
        $this->assertSame(['Brand', 'Products', 'Status'], array_values(array_filter(
            array_map(fn ($cell) => trim(strip_tags($cell)), explode('</th>', $head[1])),
            fn ($text) => $text !== '' && $text !== 'Actions',
        )));
        $text = $this->contentText($html);
        $this->assertStringContainsString('Enabled', $text);
        $this->assertStringContainsString('Disabled', $text);
    }

    public function test_the_row_menu_edits_and_deletes_behind_a_confirm(): void
    {
        $brand = $this->brand('Demo Brand');

        $html = $this->get(route('admin.brands.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Actions for Demo Brand"', $html);
        $this->assertMatchesRegularExpression('/<a href="' . preg_quote(route('admin.brands.edit', $brand), '/') . '" class="menu__item">.*?Edit<\/a>/s', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.brands.destroy', $brand), '/') . '">.*?name="_method" value="DELETE".*?data-confirm="Delete Demo Brand\?"/s',
            $html,
        );
    }

    public function test_the_bulk_bar_enables_disables_and_deletes_behind_a_confirm(): void
    {
        $this->brand('Demo Brand');

        $html = $this->get(route('admin.brands.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-bulk-scope', $html);
        $this->assertStringContainsString('<form id="brands-bulk" method="POST" action="' . route('admin.brands.bulk-status') . '">', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.brands.bulk-status'), '/') . '"[^>]*name="active" value="1"/', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.brands.bulk-status'), '/') . '"[^>]*name="active" value="0"/', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.brands.bulk-delete'), '/') . '"[^>]*data-confirm="Delete the selected brands\?"/', $html);
    }

    public function test_search_keeps_the_matches_and_offers_clear_search(): void
    {
        $this->brand('Demo Brand');
        $this->brand('Other Maker');

        $html = $this->get(route('admin.brands.index', ['search' => 'Demo']))->assertOk()->getContent();

        $this->assertStringContainsString('>Demo Brand</a>', $html);
        $this->assertStringNotContainsString('>Other Maker</a>', $html);
        $this->assertStringContainsString('value="Demo"', $html);
        $this->assertStringContainsString('Clear search', $html);
        $this->assertStringNotContainsString('phead__line', $html);
    }

    public function test_the_empty_states(): void
    {
        // Nothing yet: the empty state holds the one primary, and there is nothing to search.
        $html = $this->get(route('admin.brands.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No brands yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);
        $this->assertMatchesRegularExpression('/<div class="empty">.*?<a href="' . preg_quote(route('admin.brands.create'), '/') . '" class="btn btn--primary">.*?New brand/s', $html);

        // A search that matches nothing keeps the search and offers to clear it.
        $this->brand('Demo Brand');
        $html = $this->get(route('admin.brands.index', ['search' => 'Nothing']))->assertOk()->getContent();
        $this->assertStringContainsString('No brands match this search', $html);
        $this->assertStringContainsString('type="search"', $html);
        $this->assertStringContainsString('Clear search', $html);
    }

    public function test_the_pager_offers_the_rows_choice_and_bounds_it(): void
    {
        foreach (range(1, 21) as $n) {
            $this->brand(sprintf('Demo Brand %02d', $n));
        }

        $this->get(route('admin.brands.index'))->assertOk()
            ->assertSee('name="per"', false)
            ->assertSee('Demo Brand 20')
            ->assertDontSee('Demo Brand 21');
        $this->get(route('admin.brands.index', ['per' => 50]))->assertOk()->assertSee('Demo Brand 21');
        $this->get(route('admin.brands.index', ['per' => 100000]))->assertOk()->assertDontSee('Demo Brand 21');
    }

    public function test_the_new_brand_page_creates_or_goes_back(): void
    {
        $html = $this->get(route('admin.brands.create'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">New brand</h1>', $html);
        $this->assertStringContainsString('<form id="brand-form" method="POST"', $html);
        $this->assertStringContainsString('action="' . route('admin.brands.store') . '"', $html);
        $this->assertStringContainsString('data-save-mode="page"', $html);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="brand-form">\s*<svg[^>]*>.*?<\/svg>\s*Create brand/s', $html);
        // The way out is the header's back link to the list; there is no Cancel.
        $this->assertMatchesRegularExpression('/<a class="phead__back" href="' . preg_quote(route('admin.brands.index'), '/') . '"/', $html);
        $this->assertStringNotContainsString('data-cancel', $html);
        $this->assertStringNotContainsString('More actions for', $html);
        foreach (['Details', 'SEO', 'Status', 'Image'] as $title) {
            $this->assertMatchesRegularExpression('/<h2 class="sheet__title" id="brand-[a-z]+-title">' . $title . '<\/h2>/', $html);
        }
        foreach (['name', 'slug', 'sort_order', 'description', 'meta_title', 'meta_keywords', 'meta_description', 'is_active', 'store_id'] as $field) {
            $this->assertStringContainsString('name="' . $field . '"', $html);
        }
        $this->assertStringContainsString('data-kind="brands"', $html);
        // One page, no tabs.
        $this->assertStringNotContainsString('role="tablist"', $html);
    }

    public function test_the_brand_page_saves_and_deletes_from_its_header(): void
    {
        $brand = $this->brand('Demo Brand', ['meta_title' => 'Demo title']);

        $html = $this->get(route('admin.brands.edit', $brand))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Demo Brand</h1>', $html);
        $this->assertStringContainsString('<span>ID <span class="mono">' . $brand->id . '</span></span>', $html);
        $this->assertStringContainsString('action="' . route('admin.brands.update', $brand) . '"', $html);
        $this->assertStringContainsString('name="_method" value="PUT"', $html);
        $this->assertStringContainsString('value="Demo title"', $html);
        $this->assertStringNotContainsString('data-discard', $html);
        $this->assertStringContainsString('aria-label="More actions for Demo Brand"', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.brands.destroy', $brand), '/') . '">.*?data-confirm="Delete Demo Brand\?"/s',
            $html,
        );
    }
}
