<?php

namespace Tests\Feature\AdminV2;

use App\Models\Brand;
use App\Models\Category;
use App\Models\NavMenu;
use App\Models\NavMenuItem;
use App\Models\Page;
use App\Services\ThemeService;
use App\Support\NavTree;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The menu data themes draw: the store menu built from categories switched
 * on for it, with every URL relative and every dropdown attached, and the
 * hand-composed menus still stored in the nav_menus tables, read by key.
 */
class NavTreeTest extends TestCase
{
    use RefreshDatabase;

    private function category(string $name, ?int $parent = null, bool $inMenu = false, bool $active = true): Category
    {
        return Category::create([
            'store_id' => 1, 'parent_id' => $parent, 'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name), 'is_active' => $active, 'show_in_menu' => $inMenu,
        ]);
    }

    private function item(NavMenu $menu, array $attrs): NavMenuItem
    {
        return NavMenuItem::create($attrs + ['menu_id' => $menu->id, 'type' => 'custom', 'sort_order' => NavMenuItem::max('sort_order') + 1, 'is_enabled' => true]);
    }

    public function test_a_menu_cached_under_one_address_still_works_on_another(): void
    {
        $parent = $this->category('Guitars', inMenu: true);
        $this->category('Electric', $parent->id);

        // The menu is cached forever, so whichever address builds it first
        // must not end up in every visitor's links.
        \Illuminate\Support\Facades\URL::forceRootUrl('http://127.0.0.1:8002');
        NavTree::forget();
        $tree = NavTree::for();
        \Illuminate\Support\Facades\URL::forceRootUrl(null);

        $this->assertSame('/category/guitars', $tree[0]['url']);
        $this->assertSame('/category/electric', $tree[0]['dropdown']['columns'][0]['url']);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($tree));
    }

    public function test_a_menu_category_carries_two_levels_of_active_subcategories(): void
    {
        $parent = $this->category('Guitars', inMenu: true);
        $child = $this->category('Electric', $parent->id);
        $this->category('Strat style', $child->id);
        $this->category('Hidden', $parent->id, active: false);

        $tree = NavTree::for();

        $this->assertCount(1, $tree);
        $node = $tree[0];
        $this->assertSame(['id', 'type', 'label', 'url', 'image', 'new_tab', 'accent', 'children', 'dropdown'], array_keys($node));
        $this->assertSame('category', $node['type']);
        $this->assertFalse($node['new_tab']);
        $this->assertNull($node['accent']);
        $this->assertSame([], $node['children']);
        $this->assertSame('list', $node['dropdown']['kind']);
        $this->assertSame('All Guitars', $node['dropdown']['all_label']);
        $this->assertSame(['Electric'], array_column($node['dropdown']['columns'], 'name'), 'Inactive subcategories are left out.');
        $this->assertSame('Strat style', $node['dropdown']['columns'][0]['children'][0]['name']);
    }

    public function test_a_hand_composed_menu_is_still_read_by_its_key(): void
    {
        $menu = NavMenu::create(['key' => 'footer', 'name' => 'Footer menu']);
        $cat = $this->category('Pedals');
        $page = Page::create(['store_id' => 1, 'title' => 'About', 'slug' => 'about', 'body' => 'x', 'is_active' => true]);
        Brand::create(['store_id' => 1, 'name' => 'Boss', 'slug' => 'boss', 'is_active' => true]);

        $this->item($menu, ['label' => 'Pedals', 'type' => 'category', 'category_id' => $cat->id]);
        $this->item($menu, ['label' => 'About', 'type' => 'page', 'page_id' => $page->id]);
        $this->item($menu, ['label' => 'Brands', 'type' => 'brands']);
        $this->item($menu, ['label' => 'Off', 'url' => '/off', 'is_enabled' => false]);

        $tree = NavTree::for('footer');

        $this->assertSame(['Pedals', 'About', 'Brands'], array_column($tree, 'label'));
        $this->assertSame(['/category/pedals', '/about'], [$tree[0]['url'], $tree[1]['url']]);
        $this->assertSame('Boss', $tree[2]['dropdown']['brands'][0]['name']);
        $this->assertSame([], NavTree::for('missing'));
    }

    public function test_the_tree_is_cached_and_the_theme_cache_clear_drops_it(): void
    {
        $this->category('Before', inMenu: true);
        $this->assertSame(['Before'], array_column(NavTree::for(), 'label'));

        // A write that skips the model's events leaves the cached copy alone.
        \Illuminate\Support\Facades\DB::table('categories')->insert([
            'store_id' => 1, 'name' => 'After', 'slug' => 'after', 'is_active' => true, 'show_in_menu' => true, 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertSame(['Before'], array_column(NavTree::for(), 'label'), 'Cached until cleared.');

        app(ThemeService::class)->clearCache();
        $this->assertSame(['Before', 'After'], array_column(NavTree::for(), 'label'));
    }
}
