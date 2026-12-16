<?php

namespace Tests\Feature\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The category list and the category page, drawn with the admin UI kit: the
 * indented tree in tree order with each category's full path and counts, the
 * search and status links that keep tree order, reordering among siblings
 * offered only on the whole list and saved as one order field, the bulk bar
 * and the empty states; then the record with its parent, menu switch, SEO,
 * Status and Image.
 */
class CategoryListTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Test Store']);
        $this->actingAs(User::factory()->create());
    }

    private function category(string $name, ?Category $parent = null, array $attributes = []): Category
    {
        static $order = 0;

        return Category::create([
            'store_id' => 1,
            'parent_id' => $parent?->id,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name),
            'is_active' => true,
            'sort_order' => $order++,
            ...$attributes,
        ]);
    }

    /** @return array{Category, Category, Category, Category} */
    private function tree(): array
    {
        $guitars = $this->category('Guitars');
        $electric = $this->category('Electric Guitars', $guitars);
        $acoustic = $this->category('Acoustic Guitars', $guitars);
        $drums = $this->category('Drums');

        return [$guitars, $electric, $acoustic, $drums];
    }

    /** @return list<int> the category rows' ids, in page order */
    private function rowIds(string $html): array
    {
        preg_match_all('/<tr data-category="(\d+)"/', $html, $m);

        return array_map('intval', $m[1]);
    }

    public function test_the_tree_is_drawn_in_tree_order_with_levels_paths_and_counts(): void
    {
        [$guitars, $electric, $acoustic, $drums] = $this->tree();
        $product = Product::create(['store_id' => 1, 'name' => 'Demo Guitar', 'slug' => 'demo-guitar', 'price' => 10]);
        $product->categories()->attach($electric->id);

        $html = $this->get(route('admin.categories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Categories</h1>', $html);
        $this->assertStringContainsString('<p class="phead__line">4 categories.</p>', $html);
        $this->assertSame([$guitars->id, $electric->id, $acoustic->id, $drums->id], $this->rowIds($html));
        $this->assertStringContainsString('<tr data-category="' . $electric->id . '" data-depth="1"  data-tree-id="' . $electric->id . '" >', $html);
        $this->assertStringContainsString('<tr data-category="' . $drums->id . '" data-depth="0"  data-tree-id="' . $drums->id . '" >', $html);
        $this->assertStringContainsString('<span class="who__desc" data-path data-tree-path >Guitars &gt; Electric Guitars</span>', $html);
        // A top-level row's path is its name, so it says it once: its path line stays hidden.
        $this->assertMatchesRegularExpression('/data-tree-name>Drums<\/a>\s*<span class="who__desc" data-path data-tree-path\s+hidden\s*><\/span>/', $html);
        // Guitars has two subcategories; Electric Guitars holds the product.
        $this->assertMatchesRegularExpression('/<tr data-category="' . $guitars->id . '".*?<span class="mono" data-children data-tree-children>2<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/<tr data-category="' . $electric->id . '".*?<span class="mono" data-products>1<\/span>/s', $html);
        $this->assertStringContainsString('<th class="num col-count hide-phone">Subcategories</th>', $html);
    }

    public function test_the_whole_list_offers_reordering_saved_as_one_order_field(): void
    {
        [$guitars, $electric, $acoustic, $drums] = $this->tree();

        $html = $this->get(route('admin.categories.index'))->assertOk()->getContent();

        $this->assertSame(4, substr_count($html, 'data-tree-handle'));
        $this->assertStringContainsString('<th class="col-handle">', $html);
        // The table is the kit's tree list, naming its order field.
        $this->assertStringContainsString('data-tree="category-order-field"', $html);
        // Checkbox, then grip, then the name.
        $this->assertMatchesRegularExpression('/<tr data-category="' . $guitars->id . '"[^>]*>\s*<td class="col-check">.*?<\/td>\s*<td class="col-handle">\s*<button type="button" class="tree-handle" data-tree-handle\s+aria-label="Move Guitars: drag, or use the arrow keys"/s', $html);
        // The arranged order as loaded: every category with its level.
        $order = json_encode([[$guitars->id, 0], [$electric->id, 1], [$acoustic->id, 1], [$drums->id, 0]]);
        $this->assertStringContainsString('<form id="category-order" method="POST" action="' . route('admin.categories.arrange') . '" data-save-mode="supplied" hidden>', $html);
        $this->assertStringContainsString('<input type="hidden" name="order" id="category-order-field" value="' . e($order) . '">', $html);
        // No row menu moves: the handle's arrow keys do that.
        $this->assertStringNotContainsString('Move up', $html);
        // Saved from the header, whose Save order shows only while the order has changed.
        $this->assertMatchesRegularExpression('/<div class="phead__acts">\s*<button(?=[^>]*type="submit")(?=[^>]*form="category-order")(?=[^>]*data-when-dirty)(?=[^>]*hidden)[^>]*>(?:(?!<\/button>).)*Save order\s*<\/button>/s', $html);
        $this->assertStringNotContainsString('order-save', $html);
    }

    public function test_search_keeps_the_matching_paths_in_tree_order_and_turns_reordering_off(): void
    {
        [$guitars, $electric, $acoustic, $drums] = $this->tree();

        $html = $this->get(route('admin.categories.index', ['search' => 'Guitars']))->assertOk()->getContent();

        $this->assertSame([$guitars->id, $electric->id, $acoustic->id], $this->rowIds($html));
        $this->assertStringContainsString('<span class="who__desc" data-path data-tree-path >Guitars &gt; Acoustic Guitars</span>', $html);
        $this->assertStringContainsString('Clear search', $html);
        $this->assertStringNotContainsString('data-tree-handle', $html);
        $this->assertStringNotContainsString('data-tree=', $html);
        $this->assertStringNotContainsString('data-tree-id', $html);
        $this->assertStringNotContainsString('col-handle', $html);
        $this->assertStringNotContainsString('name="order"', $html);
        $this->assertStringNotContainsString('Save order', $html);
    }

    public function test_the_status_links_filter_and_keep_the_search(): void
    {
        [, $electric] = $this->tree();
        $electric->update(['is_active' => false]);

        $html = $this->get(route('admin.categories.index', ['status' => 'inactive', 'search' => 'Electric']))->assertOk()->getContent();

        $this->assertSame([$electric->id], $this->rowIds($html));
        $this->assertStringContainsString('<nav class="seg" aria-label="Status">', $html);
        $this->assertMatchesRegularExpression('/href="[^"]*status=inactive"\s+aria-current="true"\s*>Disabled</', $html);
        $this->assertStringContainsString('href="' . e(route('admin.categories.index', ['search' => 'Electric', 'status' => 'active'])) . '"', $html);
        $this->assertStringContainsString('<input type="hidden" name="status" value="inactive">', $html);
        $this->assertStringNotContainsString('data-tree-handle', $html);
    }

    public function test_the_bulk_bar_and_the_row_menu(): void
    {
        [$guitars] = $this->tree();

        $html = $this->get(route('admin.categories.index'))->assertOk()->getContent();

        $this->assertStringContainsString('Select every category on this page', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.categories.bulk-status'), '/') . '"[^>]*name="active" value="0"/', $html);
        $this->assertMatchesRegularExpression('/formaction="' . preg_quote(route('admin.categories.bulk-delete'), '/') . '"[^>]*data-confirm="Delete the selected categories\?"/', $html);
        $this->assertMatchesRegularExpression(
            '/<form method="POST" action="' . preg_quote(route('admin.categories.destroy', $guitars), '/') . '">.*?data-confirm="Delete Guitars\?"/s',
            $html,
        );
    }

    public function test_the_empty_states(): void
    {
        $html = $this->get(route('admin.categories.index'))->assertOk()->getContent();
        $this->assertStringContainsString('No categories yet', $html);
        $this->assertStringNotContainsString('type="search"', $html);
        $this->assertStringNotContainsString('<div class="phead__acts">', $html);

        $this->tree();
        $html = $this->get(route('admin.categories.index', ['search' => 'Nothing']))->assertOk()->getContent();
        $this->assertStringContainsString('No categories match this search', $html);
        $this->assertStringContainsString('Clear search', $html);
    }

    public function test_a_refused_order_shows_as_a_banner(): void
    {
        $this->tree();

        $this->post(route('admin.categories.arrange'), ['order' => 'not json'])
            ->assertRedirect(route('admin.categories.index'));

        $this->get(route('admin.categories.index'))->assertOk()
            ->assertSee('data-refusal', false)
            ->assertSee('The new order could not be read.');
    }

    public function test_the_category_page_holds_details_seo_status_and_image(): void
    {
        [$guitars, $electric] = $this->tree();

        $html = $this->get(route('admin.categories.edit', $electric))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">Electric Guitars</h1>', $html);
        $this->assertStringContainsString('action="' . route('admin.categories.update', $electric) . '"', $html);
        foreach (['Details', 'SEO', 'Status', 'Image'] as $title) {
            $this->assertMatchesRegularExpression('/<h2 class="sheet__title" id="category-[a-z]+-title">' . $title . '<\/h2>/', $html);
        }
        $this->assertMatchesRegularExpression('/<option value="' . $guitars->id . '" selected>Guitars<\/option>/', $html);
        // Not under itself.
        $this->assertStringNotContainsString('<option value="' . $electric->id . '"', $html);
        $this->assertStringContainsString('Show in the store menu', $html);
        $this->assertStringContainsString('name="show_in_menu"', $html);
        $this->assertStringContainsString('data-kind="categories"', $html);
        $this->assertStringContainsString('aria-label="More actions for Electric Guitars"', $html);
        $this->assertStringNotContainsString('role="tablist"', $html);

        $create = $this->get(route('admin.categories.create'))->assertOk()->getContent();
        $this->assertStringContainsString('<h1 class="phead__title">New category</h1>', $create);
        $this->assertMatchesRegularExpression('/type="submit"[^>]*form="category-form">\s*<svg[^>]*>.*?<\/svg>\s*Create category/s', $create);
        $this->assertStringNotContainsString('More actions for', $create);
    }
}
