<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\HomeSection;
use App\Models\Setting;
use App\Support\Images\BannerSize;
use App\Services\ThemeService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The home page list a theme draws: the sections of the active theme that are
 * switched on and whose schedule includes now, in order, each resolved into
 * what the theme needs to draw it.
 *
 * The list itself (types, headings, schedules, choices) is the same for every
 * shopper, so it is cached until an admin changes it. Products and categories
 * are not cached: which products a shopper may see and which are on sale
 * depend on the shopper's customer group, so they are read for each request
 * through ProductFeed, which holds the storefront's rules (active products,
 * customer-group visibility, card relations loaded in one query each).
 *
 * A theme that has no home page list of its own ignores this class.
 */
final class HomePage
{
    public const CACHE_KEY = 'home_page_sections';

    /** The setting that records that a theme's starting list was added, so deleting it all sticks. */
    private const DEFAULTS_GROUP = 'home_page';

    /** The most logos a brand logos row shows when no brands are picked. */
    public const BRANDS_MAX = 60;

    /**
     * The sections to draw, top to bottom. Every section is a plain array with
     * id, type and heading, plus by type:
     *
     *   slider      size ({width, height}, or null for a slider saved before banners had a size),
     *               slides: list of {image (a media library path), photo ({width, height} or null),
     *               fills (the photo is big enough to fill the size), heading, text, link, button}
     *   banners     size ({width, height}), banners: listed as a slider's slides
     *   products    source, more_url (a page listing more of them, or null), products
     *               (Collection of Product, ready for product cards)
     *   categories  categories (Collection of Category, each with products_count)
     *   brands      brands (Collection of Brand: id, name, slug, image)
     *   text        body (HTML, cleaned when it was saved)
     *
     * A section that resolves to nothing (no slides, no products, no
     * categories, an empty body) is left out.
     *
     * @return list<array<string, mixed>>
     */
    public static function sections(?string $theme = null): array
    {
        $theme ??= app(ThemeService::class)->getActiveTheme();

        return RequestCache::remember('home_page.sections.'.$theme, function () use ($theme) {
            $now = now();
            $out = [];

            foreach (self::definitions($theme) as $row) {
                if (! self::scheduled($row, $now)) {
                    continue;
                }

                $section = self::resolve($row);
                if ($section !== null) {
                    $out[] = $section;
                }
            }

            return $out;
        });
    }

    /** Drop the cached list; the next storefront request reads it again. */
    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        RequestCache::forget('home_page.sections.', true);
    }

    /**
     * True for a link a section may carry: a path on this store ("/sale",
     * "/category/shoes?sort=newest") or an http(s) address. Anything else
     * (javascript:, data:, a protocol-relative "//host") is refused.
     */
    public static function isSafeLink(mixed $link): bool
    {
        if (! is_string($link) || $link === '' || strlen($link) > 2048 || preg_match('/[\x00-\x20\x7F\\\\]/', $link) === 1) {
            return false;
        }

        if (str_starts_with($link, '/')) {
            return ! str_starts_with($link, '//');
        }

        if (! preg_match('#^https?://#i', $link) || filter_var($link, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $host = parse_url($link, PHP_URL_HOST);

        return is_string($host) && $host !== '';
    }

    /**
     * Give a theme its starting list: a row of the latest products, the
     * categories, and a row of products on sale. Done once per theme: a store
     * that later empties its list keeps it empty, however often the seeders
     * run again.
     */
    public static function addDefaults(string $theme): void
    {
        DB::transaction(function () use ($theme) {
            $marker = Setting::firstOrCreate(
                ['group' => self::DEFAULTS_GROUP, 'key' => 'defaults_added_'.$theme],
                ['value' => '1']
            );

            if (! $marker->wasRecentlyCreated || HomeSection::forTheme($theme)->exists()) {
                return;
            }

            $defaults = [
                ['type' => HomeSection::TYPE_PRODUCTS, 'heading' => 'Latest', 'settings' => ['source' => 'latest', 'limit' => HomeSection::LIMIT_DEFAULT]],
                ['type' => HomeSection::TYPE_CATEGORIES, 'heading' => 'Shop by category', 'settings' => ['category_ids' => []]],
                ['type' => HomeSection::TYPE_PRODUCTS, 'heading' => 'On sale', 'settings' => ['source' => 'specials', 'limit' => HomeSection::LIMIT_DEFAULT]],
            ];

            foreach ($defaults as $position => $section) {
                HomeSection::create($section + ['theme' => $theme, 'is_enabled' => true, 'sort_order' => $position + 1]);
            }
        });

        // Seeders may run with model events muted, so the cache is cleared here too.
        self::forget();
    }

    /**
     * The switched-on sections of a theme as stored, in order, from the cache.
     *
     * @return list<array<string, mixed>>
     */
    private static function definitions(string $theme): array
    {
        try {
            $all = Cache::rememberForever(self::CACHE_KEY, fn () => HomeSection::query()
                ->where('is_enabled', true)
                ->orderBy('theme')->orderBy('sort_order')->orderBy('id')
                ->get()
                ->groupBy('theme')
                ->map(fn (Collection $rows) => $rows->map(fn (HomeSection $row) => [
                    'id' => (int) $row->id,
                    'type' => (string) $row->type,
                    'heading' => $row->heading,
                    'starts_at' => $row->starts_at?->format('Y-m-d H:i:s'),
                    'ends_at' => $row->ends_at?->format('Y-m-d H:i:s'),
                    'settings' => (array) ($row->settings ?? []),
                ])->values()->all())
                ->all());
        } catch (Throwable $e) {
            // A home page that cannot read its list (the table is not migrated
            // yet) draws without it rather than failing the store's front door.
            report($e);

            return [];
        }

        return is_array($all[$theme] ?? null) ? $all[$theme] : [];
    }

    /** @param  array<string, mixed>  $row */
    private static function scheduled(array $row, Carbon $now): bool
    {
        $from = $row['starts_at'] ? Carbon::parse($row['starts_at']) : null;
        $until = $row['ends_at'] ? Carbon::parse($row['ends_at']) : null;

        return ($from === null || $from->lte($now)) && ($until === null || $until->gt($now));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private static function resolve(array $row): ?array
    {
        $base = [
            'id' => $row['id'],
            'type' => $row['type'],
            'heading' => self::text($row['heading']),
        ];
        $settings = $row['settings'];

        return match ($row['type']) {
            HomeSection::TYPE_SLIDER => self::slider($base, $settings),
            HomeSection::TYPE_BANNERS => self::bannerRow($base, $settings),
            HomeSection::TYPE_PRODUCTS => self::products($base, $settings),
            HomeSection::TYPE_CATEGORIES => self::categories($base, $settings),
            HomeSection::TYPE_BRANDS => self::brands($base, $settings),
            HomeSection::TYPE_TEXT => self::textBlock($base, $settings),
            default => null,
        };
    }

    private static function slider(array $base, array $settings): ?array
    {
        $size = BannerSize::of($settings);
        $slides = self::bannerItems((array) ($settings['slides'] ?? []), $size);

        return $slides === [] ? null : $base + ['size' => $size, 'slides' => $slides];
    }

    private static function bannerRow(array $base, array $settings): ?array
    {
        $size = BannerSize::of($settings) ?? BannerSize::defaults(HomeSection::TYPE_BANNERS);
        $banners = array_slice(self::bannerItems((array) ($settings['banners'] ?? []), $size), 0, HomeSection::BANNERS_MAX);

        return $banners === [] ? null : $base + ['size' => $size, 'banners' => $banners];
    }

    /**
     * A slider's slides or a banner row's banners, ready to draw: those whose
     * photo is still in the library, each with the photo's own size and
     * whether it fills the banner or shows at its own size.
     *
     * @param  array{width: int, height: int}|null  $size
     * @return list<array<string, mixed>>
     */
    private static function bannerItems(array $items, ?array $size): array
    {
        $items = array_values(array_filter($items, fn ($item) => is_array($item)
            && is_string($item['image'] ?? null)
            && \App\Support\Media\MediaPath::readable($item['image']) !== null));
        $photos = BannerSize::measure(array_column($items, 'image'));

        return array_map(function (array $item) use ($photos, $size) {
            $photo = $photos[$item['image']] ?? null;
            $link = $item['link'] ?? null;

            return [
                'image' => $item['image'],
                'photo' => $photo,
                'fills' => BannerSize::fills($photo, $size),
                'heading' => self::text($item['heading'] ?? null),
                'text' => self::text($item['text'] ?? null),
                'link' => self::isSafeLink($link) ? $link : null,
                'button' => self::text($item['button'] ?? null),
            ];
        }, $items);
    }

    private static function products(array $base, array $settings): ?array
    {
        $source = array_key_exists($settings['source'] ?? null, HomeSection::SOURCES) ? $settings['source'] : 'latest';
        $limit = max(HomeSection::LIMIT_MIN, min(HomeSection::LIMIT_MAX, (int) ($settings['limit'] ?? HomeSection::LIMIT_DEFAULT)));
        $moreUrl = null;

        $criteria = match ($source) {
            'hand_picked' => ['ids' => array_slice((array) ($settings['product_ids'] ?? []), 0, HomeSection::PICKS_MAX), 'limit' => HomeSection::PICKS_MAX],
            'best_sellers' => ['filter' => 'best_sellers', 'limit' => $limit],
            'specials' => ['filter' => 'on_sale', 'limit' => $limit],
            'category' => ['filter' => 'new', 'category' => $settings['category_id'] ?? null, 'limit' => $limit],
            default => ['filter' => 'new', 'limit' => $limit],
        };

        if ($source === 'category' && empty($criteria['category'])) {
            return null;
        }

        $products = ProductFeed::get($criteria);
        if ($products->isEmpty()) {
            return null;
        }

        $moreUrl = match ($source) {
            'latest' => route('search.results', ['sort' => 'date_added']),
            'best_sellers' => route('search.results', ['sort' => 'best_sellers']),
            'specials' => route('search.results', [ProductListing::ON_SALE => 1]),
            'category' => self::categoryUrl((int) $criteria['category']),
            default => null,
        };

        return $base + [
            'source' => $source,
            'more_url' => $moreUrl,
            'products' => collect($products->all()),
        ];
    }

    private static function categories(array $base, array $settings): ?array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) ($settings['category_ids'] ?? [])),
            fn (int $id) => $id > 0
        )));
        $ids = array_slice($ids, 0, HomeSection::PICKS_MAX);

        // Counted through Product, so the count follows the shopper's
        // customer-group visibility like every listing does.
        $query = Category::query()
            ->where('is_active', true)
            ->withCount(['products as products_count' => fn ($q) => $q->where('products.is_active', true)]);

        if ($ids === []) {
            $categories = $query->whereNull('parent_id')
                ->orderBy('sort_order')->orderBy('name')
                ->limit(HomeSection::PICKS_MAX)
                ->get();
        } else {
            $position = array_flip($ids);
            $categories = $query->whereIn('id', $ids)->get()
                ->sortBy(fn (Category $category) => $position[$category->id])
                ->values();
        }

        return $categories->isEmpty() ? null : $base + ['categories' => collect($categories->all())];
    }

    /**
     * The brands whose logos a brand logos row shows: the picked ones in the
     * picked order, else every active brand, in the brands' own order. Only
     * brands with a logo count, since the row is pictures.
     */
    private static function brands(array $base, array $settings): ?array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', (array) ($settings['brand_ids'] ?? [])),
            fn (int $id) => $id > 0
        )));
        $ids = array_slice($ids, 0, HomeSection::PICKS_MAX);

        $query = Brand::query()
            ->where('is_active', true)
            ->whereNotNull('image')
            ->where('image', '!=', '');

        if ($ids === []) {
            $brands = $query->orderBy('sort_order')->orderBy('name')
                ->limit(self::BRANDS_MAX)
                ->get(['id', 'name', 'slug', 'image']);
        } else {
            $position = array_flip($ids);
            $brands = $query->whereIn('id', $ids)->get(['id', 'name', 'slug', 'image'])
                ->sortBy(fn (Brand $brand) => $position[$brand->id])
                ->values();
        }

        return $brands->isEmpty() ? null : $base + ['brands' => collect($brands->all())];
    }

    private static function textBlock(array $base, array $settings): ?array
    {
        $body = is_string($settings['body'] ?? null) ? $settings['body'] : '';

        return trim($body) === '' ? null : $base + ['body' => $body];
    }

    private static function categoryUrl(int $id): ?string
    {
        $slug = Category::whereKey($id)->where('is_active', true)->value('slug');

        return is_string($slug) && $slug !== '' ? route('category.show', $slug) : null;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
