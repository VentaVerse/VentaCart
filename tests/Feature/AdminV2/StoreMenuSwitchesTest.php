<?php

namespace Tests\Feature\AdminV2;

use App\Models\Category;
use App\Models\Page;
use App\Models\Store;
use App\Models\User;
use App\Support\NavTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The store menu and footer links come from switches on the records: "Show
 * in the store menu" on a category, "Show in the store footer" on a page.
 * Every theme draws them, so the merchant decides once, where the category
 * or page already is.
 */
class StoreMenuSwitchesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
        $this->actingAs(User::factory()->create());
    }

    private function category(string $name, ?int $parent = null, int $sort = 0, bool $inMenu = false): Category
    {
        return Category::create([
            'store_id' => 1, 'parent_id' => $parent, 'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name), 'sort_order' => $sort, 'is_active' => true,
            'show_in_menu' => $inMenu,
        ]);
    }

    public function test_the_switch_on_the_category_form_puts_it_in_the_menu(): void
    {
        $category = $this->category('Phones');
        $this->assertSame([], NavTree::for(NavTree::MAIN));

        $this->put(route('admin.categories.update', $category), [
            'store_id' => 1, 'name' => 'Phones', 'is_active' => 1, 'show_in_menu' => 1,
        ])->assertRedirect();

        $this->assertTrue($category->fresh()->show_in_menu);
        $this->assertSame(['Phones'], array_column(NavTree::for(NavTree::MAIN), 'label'));
    }

    public function test_switching_it_off_takes_it_out_again(): void
    {
        $category = $this->category('Phones', inMenu: true);
        $this->assertCount(1, NavTree::for(NavTree::MAIN));

        $this->put(route('admin.categories.update', $category), [
            'store_id' => 1, 'name' => 'Phones', 'is_active' => 1, 'show_in_menu' => 0,
        ])->assertRedirect();

        $this->assertFalse($category->fresh()->show_in_menu);
        $this->assertSame([], NavTree::for(NavTree::MAIN));
    }

    /** The menu follows the categories' own order, then their names. */
    public function test_menu_items_follow_the_category_sort_order(): void
    {
        $this->category('Tablets', null, 2, true);
        $this->category('Phones', null, 1, true);
        $this->category('Audio', null, 1, true);

        $this->assertSame(['Audio', 'Phones', 'Tablets'], array_column(NavTree::for(NavTree::MAIN), 'label'));
    }

    /** A category in the menu opens onto its own children, with nobody arranging it. */
    public function test_a_category_in_the_menu_brings_its_subcategories(): void
    {
        $computers = $this->category('Computers', inMenu: true);
        $this->category('Laptops', $computers->id, 0);
        $this->category('Monitors', $computers->id, 1);

        $node = collect(NavTree::for(NavTree::MAIN))->firstWhere('label', 'Computers');

        $this->assertNotNull($node);
        $this->assertSame('category', $node['type']);
        $this->assertSame('list', $node['dropdown']['kind']);
        $this->assertSame('All Computers', $node['dropdown']['all_label']);
        $this->assertSame(['Laptops', 'Monitors'], array_column($node['dropdown']['columns'], 'name'));
    }

    /** A department with nothing under it opens onto nothing. */
    public function test_a_category_with_no_children_has_no_dropdown(): void
    {
        $this->category('Phones', inMenu: true);
        $parent = $this->category('Computers', inMenu: true);
        $this->category('Laptops', $parent->id);

        $tree = collect(NavTree::for(NavTree::MAIN));

        $this->assertNull($tree->firstWhere('label', 'Phones')['dropdown']);
        $this->assertNotNull($tree->firstWhere('label', 'Computers')['dropdown']);
    }

    /** A switched-on subcategory is a top item of its own; inactive ones never show. */
    public function test_a_switched_on_subcategory_is_a_top_item_and_inactive_ones_are_left_out(): void
    {
        $computers = $this->category('Computers');
        $this->category('Laptops', $computers->id, inMenu: true);
        $this->category('Hidden', inMenu: true)->update(['is_active' => false]);

        $this->assertSame(['Laptops'], array_column(NavTree::for(NavTree::MAIN), 'label'));
    }

    public function test_the_switch_on_the_page_form_lists_it_in_the_footer(): void
    {
        $page = Page::create(['store_id' => 1, 'title' => 'Shipping', 'slug' => 'shipping', 'is_active' => true]);
        $this->assertSame([], NavTree::footer());

        $this->put(route('admin.pages.update', $page), [
            'title' => 'Shipping', 'slug' => 'shipping', 'is_active' => 1, 'show_in_footer' => 1,
        ])->assertRedirect();

        $this->assertTrue($page->fresh()->show_in_footer);
        $this->assertSame([['label' => 'Shipping', 'url' => '/shipping']], NavTree::footer());
    }

    public function test_footer_links_skip_inactive_pages_and_follow_the_sort_order(): void
    {
        Page::create(['store_id' => 1, 'title' => 'Returns', 'slug' => 'returns', 'is_active' => true, 'show_in_footer' => true, 'sort_order' => 2]);
        Page::create(['store_id' => 1, 'title' => 'About us', 'slug' => 'about-us', 'is_active' => true, 'show_in_footer' => true, 'sort_order' => 1]);
        Page::create(['store_id' => 1, 'title' => 'Draft', 'slug' => 'draft', 'is_active' => false, 'show_in_footer' => true]);
        Page::create(['store_id' => 1, 'title' => 'Terms', 'slug' => 'terms', 'is_active' => true]);

        $this->assertSame(['About us', 'Returns'], array_column(NavTree::footer(), 'label'));
    }

    /** The menu builder is gone: no screen writes hand-made menus any more. */
    public function test_menus_has_no_entry_in_the_admin_nav(): void
    {
        $content = collect(config('admin-nav'))->firstWhere('segment', 'content');

        $this->assertNotContains('menus', array_column($content['items'] ?? [], 'key'));
    }
}
