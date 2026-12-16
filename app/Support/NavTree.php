<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\NavMenu;
use App\Models\NavMenuItem;
use App\Models\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * The store menu and the footer links as the storefront draws them: plain
 * arrays, nested, with every URL resolved and every dropdown's contents
 * attached, so a theme renders shape and never asks the database what a
 * category is.
 *
 * The main menu is built from the categories switched on with "Show in the
 * store menu", and the footer links from the pages switched on with "Show in
 * the store footer". Any other menu key reads a menu composed by hand in the
 * nav_menus tables, which no admin screen writes any more; they are kept so a
 * theme can import a custom menu, and a later release drops them.
 *
 * Cached and kept for the request (a page draws the main menu in more than
 * one place). A category or page save, and ThemeService::clearCache(), drop
 * every copy.
 */
final class NavTree
{
    public const CACHE_PREFIX = 'nav_tree_';

    public const MAIN = 'main';

    private const FOOTER_KEY = 'footer_links';

    /** @return list<array> */
    public static function for(string $menuKey = self::MAIN): array
    {
        return RequestCache::remember(self::CACHE_PREFIX . $menuKey, fn () => Cache::rememberForever(
            self::CACHE_PREFIX . $menuKey,
            fn () => $menuKey === self::MAIN ? self::categoryMenu() : self::composed($menuKey),
        ));
    }

    /**
     * The links the store footer lists: every active page switched on with
     * "Show in the store footer", in the pages' sort order and then by title.
     *
     * @return list<array{label: string, url: string}>
     */
    public static function footer(): array
    {
        return RequestCache::remember(self::CACHE_PREFIX . self::FOOTER_KEY, fn () => Cache::rememberForever(
            self::CACHE_PREFIX . self::FOOTER_KEY,
            fn () => Page::query()
                ->where('is_active', true)
                ->where('show_in_footer', true)
                ->orderBy('sort_order')->orderBy('title')->orderBy('id')
                ->get(['id', 'title', 'slug'])
                ->map(fn (Page $page) => [
                    'label' => (string) $page->title,
                    'url' => Route::has('page.show') ? route('page.show', $page->slug, false) : '/' . $page->slug,
                ])->all(),
        ));
    }

    /**
     * Top-level items: active categories switched on for the menu. A switched
     * on subcategory is a top item too: the merchant asked for it in the
     * menu, and leaving it out because of where it sits in the catalog would
     * ignore the switch. Each opens onto two levels of its own subcategories.
     *
     * @return list<array>
     */
    private static function categoryMenu(): array
    {
        return Category::query()
            ->where('is_active', true)
            ->where('show_in_menu', true)
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'slug', 'image'])
            ->map(function (Category $category) {
                $columns = self::subcategories((int) $category->id, 2);

                return [
                    'id' => (int) $category->id,
                    'type' => 'category',
                    'label' => (string) $category->name,
                    'url' => self::categoryUrl($category->slug),
                    'image' => $category->image ?: null,
                    'new_tab' => false,
                    'accent' => null,
                    'children' => [],
                    // A department with nothing under it opens onto nothing.
                    'dropdown' => $columns === [] ? null : [
                        'kind' => 'list',
                        'all_label' => 'All ' . $category->name,
                        'columns' => $columns,
                        'banner' => null,
                        'brands' => [],
                    ],
                ];
            })->all();
    }

    /** @return list<array> a hand-composed menu from the nav_menus tables */
    private static function composed(string $menuKey): array
    {
        $menu = NavMenu::where('key', $menuKey)->first();
        if (! $menu) {
            return [];
        }

        $items = NavMenuItem::where('menu_id', $menu->id)->where('is_enabled', true)
            ->with(['category', 'page'])->orderBy('sort_order')->orderBy('id')->get();

        $byParent = $items->groupBy(fn ($i) => $i->parent_id ? (string) $i->parent_id : '');

        $build = function (?int $parentId) use (&$build, $byParent): array {
            $out = [];
            foreach ($byParent->get($parentId ? (string) $parentId : '', collect()) as $item) {
                $out[] = self::node($item, $build((int) $item->id));
            }

            return $out;
        };

        return $build(null);
    }

    public static function forget(): void
    {
        RequestCache::forget(self::CACHE_PREFIX, true);
        Cache::forget(self::CACHE_PREFIX . self::MAIN);
        Cache::forget(self::CACHE_PREFIX . self::FOOTER_KEY);

        if (Schema::hasTable('nav_menus')) {
            foreach (NavMenu::pluck('key') as $key) {
                Cache::forget(self::CACHE_PREFIX . $key);
            }
        }
    }

    /** @param list<array> $children explicit child items, already built */
    private static function node(NavMenuItem $item, array $children): array
    {
        $config = $item->config ?? [];
        $accent = is_string($config['accent'] ?? null) && preg_match('/^#[0-9a-fA-F]{6}$/', $config['accent']) ? strtoupper($config['accent']) : null;

        $node = [
            'id' => $item->id,
            'type' => $item->type,
            'label' => $item->label,
            'url' => $item->resolved_url,
            'new_tab' => (bool) $item->new_tab,
            'accent' => $accent,
            'children' => $children,
            'dropdown' => null,
        ];

        switch ($item->type) {
            case 'category':
                if ($item->category && ($config['dropdown'] ?? 'subcategories') !== 'none') {
                    $columns = self::subcategories($item->category->id, (int) ($config['depth'] ?? 2));
                    $mega = ($config['mega'] ?? 'no') === 'yes';
                    $banner = $mega ? self::banner($config) : null;
                    $brands = $mega && ($config['brands'] ?? 'no') === 'yes' ? self::brands() : [];

                    // A department with nothing under it opens onto nothing.
                    // This used to build the dropdown regardless, so every
                    // category in the menu wore a chevron and the ones without
                    // children dropped an empty box under themselves.
                    if ($columns !== [] || $banner !== null || $brands !== []) {
                        $node['dropdown'] = [
                            'kind' => $mega ? 'mega' : 'list',
                            'all_label' => 'All ' . $item->label,
                            'columns' => $columns,
                            'banner' => $banner,
                            'brands' => $brands,
                        ];
                    }
                }
                break;
            case 'categories':
                $columns = self::subcategories(null, 2);

                if ($columns !== []) {
                    $node['dropdown'] = ['kind' => 'list', 'all_label' => null, 'columns' => $columns, 'banner' => null, 'brands' => []];
                }
                break;
            case 'brands':
                $node['dropdown'] = ['kind' => 'brands', 'all_label' => 'All brands', 'columns' => [], 'banner' => null, 'brands' => self::brands()];
                break;
            case 'html':
                $node['dropdown'] = ['kind' => 'html', 'html' => (string) ($config['html'] ?? ''), 'columns' => [], 'banner' => null, 'brands' => []];
                break;
        }

        return $node;
    }

    /**
     * Subcategories under one category (or the top level when null), each
     * with its own children one level down. Arrays: the theme reads names,
     * slugs, urls and images and nothing else.
     *
     * @return list<array{name: string, url: string, image: ?string, children: list<array>}>
     */
    private static function subcategories(?int $parentId, int $depth): array
    {
        $level = Category::query()
            ->where('is_active', true)
            ->when($parentId === null, fn ($q) => $q->whereNull('parent_id'), fn ($q) => $q->where('parent_id', $parentId))
            ->orderBy('sort_order')->orderBy('name')->get();

        return $level->map(fn ($c) => [
            'name' => $c->name,
            'url' => self::categoryUrl($c->slug),
            'image' => $c->image ?: null,
            'children' => $depth > 1 ? self::subcategories($c->id, $depth - 1) : [],
        ])->all();
    }

    /** @return list<array{name: string, url: string, image: ?string}> */
    private static function brands(): array
    {
        return Brand::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn ($b) => [
                'name' => $b->name,
                'url' => Route::has('brand.show') ? route('brand.show', $b->slug, false) : '/brand/' . $b->slug,
                'image' => $b->image ?: null,
            ])->all();
    }

    private static function categoryUrl(string $slug): string
    {
        return Route::has('category.show') ? route('category.show', $slug, false) : '/category/' . $slug;
    }

    private static function banner(array $config): ?array
    {
        $image = trim((string) ($config['banner'] ?? ''));
        if ($image === '' || str_contains($image, '..')) {
            return null;
        }
        $url = trim((string) ($config['banner_url'] ?? ''));

        return [
            'image' => $image,
            'url' => $url !== '' && (str_starts_with($url, '/') || str_starts_with($url, 'http')) ? $url : null,
        ];
    }
}
