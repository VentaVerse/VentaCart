<?php

namespace Tests\Feature\Catalog;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The product list's shape: the page header with its count and New product,
 * the tool row, the kit table with each product's Variations under it, the
 * bulk bar, the row menu and the empty states.
 */
class ProductListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function product(string $name, array $attributes = []): Product
    {
        return Product::create([
            'store_id' => 1,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'price' => 100,
            'quantity' => 5,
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

    public function test_the_header_counts_the_products_and_offers_new_product(): void
    {
        $this->product('Demo Mug');
        $this->product('Demo Lamp');

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Products</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">2 products.</p>', $html);
        $this->assertMatchesRegularExpression(
            '/<div class="phead__acts">\s*<a href="' . preg_quote(route('admin.products.create'), '/') . '" class="btn btn--primary">.*?New product\s*<\/a>/s',
            $html,
        );
    }

    public function test_a_filtered_list_draws_no_count_line_and_offers_clear_filters(): void
    {
        $this->product('Demo Mug');

        $html = $this->get(route('admin.products.index', ['search' => 'Mug']))->assertOk()->getContent();

        $this->assertStringNotContainsString('phead__line', $html);
        $this->assertStringContainsString('Clear filters', $html);
    }

    public function test_the_tool_row_holds_search_sort_status_and_the_stores_filters(): void
    {
        $this->product('Demo Mug');

        $html = $this->get(route('admin.products.index', ['status' => 'inactive', 'stock' => 'low']))->assertOk()->getContent();

        $this->assertStringContainsString('<input class="input" type="search" name="search"', $html);
        $this->assertStringContainsString('<select class="select" data-list-sort>', $html);
        $this->assertStringContainsString('<nav class="seg" aria-label="Status">', $html);
        // Each status link keeps the other filters and drops its own.
        $this->assertStringContainsString('href="' . route('admin.products.index') . '?stock=low&amp;status=active"', $html);
        $this->assertMatchesRegularExpression('/<a class="seg__opt" href="[^"]*status=inactive"\s+aria-current="true"\s*>Disabled<\/a>/', $html);
        // The category and stock filters follow the status links and are sent with the search form.
        $this->assertStringContainsString('<select class="select" name="category_id" form="products-filter">', $html);
        $this->assertStringContainsString('<select class="select" name="stock" form="products-filter">', $html);
        $this->assertStringContainsString('<option value="low" selected>Low stock</option>', $html);
        $this->assertLessThan(strpos($html, 'name="category_id"'), strpos($html, 'aria-label="Status"'));
    }

    public function test_each_product_row_shows_its_picture_name_sku_id_and_variation_count(): void
    {
        $product = $this->product('Demo Mug', ['sku' => 'DEMO-001']);
        $red = $product->variants()->create(['sku' => 'DEMO-001-RED', 'price' => 120, 'quantity' => 0, 'is_active' => true]);
        $product->variants()->create(['sku' => '', 'price' => 140, 'quantity' => 4, 'is_active' => false]);
        $plain = $this->product('Demo Lamp', ['quantity' => 0]);

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<span class="mono">DEMO-001</span>', $html);
        $this->assertStringContainsString('<span class="mono hide-phone">ID ' . $product->id . '</span>', $html);
        $this->assertStringContainsString('<span class="pname__vars" data-variation-count>2 variations</span>', $html);
        $this->assertStringContainsString('<span class="thumb thumb--none" aria-hidden="true">', $html);
        $this->assertSame(2, substr_count($html, '<tr class="is-child"'));
        // Each opens the product form on its Variations tab; one with no values reads "Variation".
        $this->assertStringContainsString('href="' . route('admin.products.edit', $product) . '?tab=variations">Variation</a>', $html);
        $this->assertMatchesRegularExpression('/<tr class="is-child" data-variation="' . $red->id . '">.*?<span class="mono">DEMO-001-RED<\/span>.*?<td class="num col-stock is-out">/s', $html);
        $this->assertStringContainsString('For sale', $html);
        $this->assertStringContainsString('Not for sale', $html);
        $this->assertStringContainsString('<span>No SKU</span>', $html);
        // A product with Variations shows the range of their prices.
        $this->assertStringContainsString('120.00 to 140.00', $html);
        // Stock at zero or below reads as out.
        $this->assertMatchesRegularExpression('/<tr data-product="' . $plain->id . '">.*?<td class="num col-stock is-out">/s', $html);
        $this->assertStringContainsString('<th class="num hide-phone">Price</th>', $html);
    }

    public function test_the_screen_says_variation_never_variant(): void
    {
        $product = $this->product('Demo Mug');
        $product->variants()->create(['sku' => 'DEMO-001-RED', 'price' => 120, 'quantity' => 2, 'is_active' => true]);

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertDoesNotMatchRegularExpression('/variant/i', $this->contentText($html));
        $this->assertStringContainsString('1 variation', $html);
    }

    public function test_the_bulk_bar_enables_disables_and_deletes_behind_a_confirm(): void
    {
        $this->product('Demo Mug');

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<form id="products-bulk" method="POST"', $html);
        $this->assertMatchesRegularExpression('/<div data-bulk="" hidden="hidden"[^>]*class="bulk">/', $html);
        $this->assertMatchesRegularExpression('/form="products-bulk" formaction="' . preg_quote(route('admin.products.bulk-status'), '/') . '" name="active" value="1"[^>]*>(?:(?!<\/button>).)*?Enable/s', $html);
        $this->assertMatchesRegularExpression('/form="products-bulk" formaction="' . preg_quote(route('admin.products.bulk-status'), '/') . '" name="active" value="0"[^>]*>(?:(?!<\/button>).)*?Disable/s', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.products.bulk-delete'), '/') . '"\s+data-confirm="Delete the selected products\?"/', $html);
        $this->assertStringContainsString('data-row-check', $html);
        $this->assertStringContainsString('data-all-check', $html);
    }

    public function test_the_row_menu_edits_toggles_and_deletes_behind_a_confirm(): void
    {
        $on = $this->product('Demo Mug');
        $off = $this->product('Demo Lamp', ['is_active' => false]);

        $html = $this->get(route('admin.products.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Actions for Demo Mug"', $html);
        $this->assertStringContainsString('<a href="' . route('admin.products.edit', $on) . '" class="menu__item">', $html);
        $this->assertMatchesRegularExpression('/name="ids\[\]" value="' . $on->id . '">\s*<input type="hidden" name="active" value="0">\s*<button type="submit" class="menu__item">.*?Disable<\/button>/s', $html);
        $this->assertMatchesRegularExpression('/name="ids\[\]" value="' . $off->id . '">\s*<input type="hidden" name="active" value="1">\s*<button type="submit" class="menu__item">.*?Enable<\/button>/s', $html);
        $this->assertStringContainsString('action="' . route('admin.products.destroy', $on) . '"', $html);
        $this->assertStringContainsString('data-confirm="Delete Demo Mug?"', $html);
        // No browser popups and no dialogs of the page's own: the kit's confirm asks.
        $this->assertStringNotContainsString('confirm(', $this->contentText($html));
        $this->assertStringNotContainsString('v-confirm', $html);
    }

    public function test_the_row_menu_toggle_turns_one_product_off_and_on(): void
    {
        $product = $this->product('Demo Mug');

        $this->from(route('admin.products.index'))
            ->post(route('admin.products.bulk-status'), ['ids' => [$product->id], 'active' => 0])
            ->assertRedirect(route('admin.products.index'));
        $this->assertFalse($product->fresh()->is_active);

        $this->post(route('admin.products.bulk-status'), ['ids' => [$product->id], 'active' => 1]);
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_a_refused_bulk_action_shows_as_a_banner(): void
    {
        $this->product('Demo Mug');

        $this->from(route('admin.products.index'))
            ->post(route('admin.products.bulk-delete'), [])
            ->assertRedirect(route('admin.products.index'));

        $this->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('data-refusal', false)
            ->assertSee('Tick at least one row first.');
    }

    public function test_the_empty_states(): void
    {
        $first = $this->get(route('admin.products.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No products yet', $first);
        $this->assertStringNotContainsString('Products you add are listed here.', $first);
        // Nothing to search or sort yet.
        $this->assertStringNotContainsString('class="ltools', $first);

        $this->product('Demo Mug');
        $none = $this->get(route('admin.products.index', ['search' => 'nothing like it']))->assertOk()->getContent();
        $this->assertStringContainsString('No products match these filters', $none);
        $this->assertStringContainsString('class="ltools', $none);
        $this->assertStringNotContainsString('<table', $none);
    }

    public function test_the_pager_keeps_the_rows_choice_in_the_search_form(): void
    {
        $this->product('Demo Mug');

        $this->get(route('admin.products.index', ['per' => 50]))
            ->assertOk()
            ->assertSee('<input type="hidden" name="per" value="50">', false)
            ->assertSee('<option value="50" selected>50</option>', false);
    }
}
