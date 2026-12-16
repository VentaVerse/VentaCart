<?php

namespace App\Support;

use App\Models\Brand;
use App\Models\Category;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Services\CartService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The storefront's product listing for blocks, carousels and tabs.
 *
 * Every storefront list that is not a category, brand or search page should
 * come from here, so the rules a shopper is held to live in one place:
 *
 *  - only active products;
 *  - only products the viewer may see: the query goes through Product, so the
 *    customer-group visibility scope applies exactly as it does on category
 *    pages (a product kept for one group never reaches a guest);
 *  - prices are not computed here: the products carry their specials and
 *    discounts, and a view asks Pricing::display() for the amount the cart
 *    will charge.
 *
 * Criteria (all optional; they narrow one another):
 *
 *   filter         'new' (default): newest first, by date available
 *                  'best_sellers':  most revenue from order lines first (the ranking
 *                                   is cached for an hour, see bestSellerIds())
 *                  'on_sale':       only products with a special running for the shopper's
 *                                 customer group below the regular price, on the product or a
 *                                 variant (a discount alone is not a sale; see
 *                                 Product::scopeOnSaleFor())
 *                  'most_viewed':   most viewed first
 *                  'random':        a random pick
 *                  An unknown value is read as 'new', so a stored block with a
 *                  value this class no longer offers still shows products.
 *   ids            list<int> of hand-picked product ids. The products come
 *                  back in the order given; ids that are unknown, inactive or
 *                  hidden from the viewer are dropped. With ids the filter's
 *                  ordering is not used, though 'on_sale' still narrows.
 *                  An empty list returns nothing.
 *   category       int, a category id. A category that is missing or
 *                  switched off returns nothing rather than everything.
 *   subcategories  bool, default true: include the category's descendants.
 *   brand          int, a brand id. Missing or switched off returns nothing.
 *   limit          int, 1 to 48, default 12. Out-of-range values are clamped.
 *   variants       bool, default false: also eager-load the active variants.
 *   in_stock       bool, default false: only products that can be bought now (stock above
 *                  zero, or stock not tracked), as the listings' "In stock only" filter.
 *   sort           a ProductListing::SORTS key ordering the list instead of the filter's own
 *                  order. Ignored with ids, which keep the order given.
 *   about          list<int>: the products the list is about (the one being viewed, or the
 *                  ones in a cart). None of them is ever in the list. With 'relation':
 *   relation       'related':         the related products picked by hand, in their order
 *                  'category':        products in the same category, the deepest the product is in
 *                  'parent_category': products anywhere under that category's parent
 *                  'brand':           products of the same brand
 *                  'also_bought':     products ordered together with it, most often first
 *                  With a relation and nothing it is about, or no match, the list is empty.
 *   categories, brands   list<int>: products in any of them, when the list mixes several.
 *   on_sale        bool: only products on sale, whatever the filter orders by.
 *   min_price, max_price, min_quantity, max_quantity   numbers, each optional.
 *   attributes     array<int, list<string>>: attribute id => values, any of them; every
 *                  attribute named has to match.
 *   options        array<string, list<string>>: a Variation type's name => values, the same way.
 *
 * Returned: an Eloquent Collection of Product, with images, specials,
 * discounts, brand and the card attributes loaded, and reviews_avg_rating / reviews_count set
 * while the reviews extension is enabled.
 */
final class ProductFeed
{
    public const FILTERS = ['new', 'best_sellers', 'on_sale', 'most_viewed', 'random'];

    public const RELATIONS = ['related', 'category', 'parent_category', 'brand', 'also_bought'];

    public const LIMIT_MIN = 1;

    public const LIMIT_MAX = 48;

    public const LIMIT_DEFAULT = 12;

    /** The most hand-picked ids one call reads. */
    public const IDS_MAX = 100;

    /**
     * @param  array{filter?: string, ids?: array<int|string>, category?: int|string|null, subcategories?: bool, brand?: int|string|null, limit?: int|string|null, variants?: bool, in_stock?: bool, sort?: string, about?: array<int|string>, relation?: string, categories?: array<int|string>, brands?: array<int|string>, on_sale?: bool, min_price?: int|float|string|null, max_price?: int|float|string|null, min_quantity?: int|string|null, max_quantity?: int|string|null, attributes?: array<int|string, array<string>>, options?: array<string, array<string>>}  $criteria
     * @return Collection<int, Product>
     */
    public static function get(array $criteria = []): Collection
    {
        $limit = self::limit($criteria['limit'] ?? null);
        $filter = in_array($criteria['filter'] ?? null, self::FILTERS, true) ? $criteria['filter'] : 'new';
        $ids = array_key_exists('ids', $criteria) ? self::ids($criteria['ids']) : null;

        $about = self::ids($criteria['about'] ?? []);
        $relation = in_array($criteria['relation'] ?? null, self::RELATIONS, true) ? $criteria['relation'] : null;
        if ($relation === 'related' || $relation === 'also_bought') {
            $ids = $relation === 'related' ? RelatedProducts::ids($about) : self::alsoBoughtIds($about);
        }

        if ($ids === [] || ($relation !== null && $about === [])) {
            return new Collection();
        }

        $query = Product::query()
            ->where('is_active', true)
            ->with(self::relations((bool) ($criteria['variants'] ?? false)));

        if ($about !== []) {
            $query->whereNotIn('id', $about);
        }

        if (! self::narrowToCategory($query, $criteria) || ! self::narrowToBrand($query, $criteria)
            || ! self::narrowToRelation($query, $relation, $about) || ! self::narrowToLists($query, $criteria)) {
            return new Collection();
        }
        self::narrowToAmounts($query, $criteria);
        self::narrowToValues($query, $criteria);

        if (Reviews::enabled()) {
            $query->withAvg(['reviews as reviews_avg_rating' => fn ($q) => $q->where('status', 'approved')], 'rating')
                ->withCount(['reviews as reviews_count' => fn ($q) => $q->where('status', 'approved')]);
        }

        if ($filter === 'on_sale' || ($criteria['on_sale'] ?? false) === true) {
            // On sale: an active special price below the regular price.
            $query->onSaleFor(CartService::customerGroupId());
        }

        if (($criteria['in_stock'] ?? false) === true) {
            ProductListing::applyInStock($query, true);
        }

        if ($ids !== null) {
            $position = array_flip($ids);

            return $query->whereIn('id', $ids)->get()
                ->sortBy(fn (Product $product) => $position[$product->id])
                ->take($limit)
                ->values();
        }

        if (ProductListing::isSort($criteria['sort'] ?? null)) {
            ProductListing::applySort($query, $criteria['sort']);
        } else {
            self::order($query, $filter);
        }

        return $query->limit($limit)->get();
    }

    /** Parse a typed list such as "12, 7 31" into ids, keeping order and dropping repeats. @return list<int> */
    public static function parseIds(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\s,]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }

        return self::ids($value);
    }

    private static function limit(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::LIMIT_DEFAULT;
        }

        return max(self::LIMIT_MIN, min(self::LIMIT_MAX, (int) $value));
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $out[(int) $id] = true;
            }
            if (count($out) >= self::IDS_MAX) {
                break;
            }
        }

        return array_keys($out);
    }

    /** @return array<int|string, mixed> */
    private static function relations(bool $variants): array
    {
        $with = ['images', 'specials', 'discounts', 'brand', ProductAttributes::CARD_RELATION];

        if ($variants) {
            $with['variants'] = fn ($q) => $q->where('is_active', true);
        }

        return $with;
    }

    /** False when the named category cannot be shown, which means no products at all. */
    private static function narrowToCategory(Builder $query, array $criteria): bool
    {
        $id = $criteria['category'] ?? null;
        if ($id === null || $id === '') {
            return true;
        }

        $category = is_numeric($id)
            ? Category::whereKey((int) $id)->where('is_active', true)->first()
            : null;

        if (! $category) {
            return false;
        }

        $ids = ($criteria['subcategories'] ?? true) ? $category->selfAndDescendantIds() : [$category->id];
        $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids));

        return true;
    }

    /** False when the named brand cannot be shown, which means no products at all. */
    private static function narrowToBrand(Builder $query, array $criteria): bool
    {
        $id = $criteria['brand'] ?? null;
        if ($id === null || $id === '') {
            return true;
        }

        $exists = is_numeric($id) && Brand::whereKey((int) $id)->where('is_active', true)->exists();
        if (! $exists) {
            return false;
        }

        $query->where('brand_id', (int) $id);

        return true;
    }

    /** False when what the list is about has no category or brand to share. @param list<int> $about */
    private static function narrowToRelation(Builder $query, ?string $relation, array $about): bool
    {
        if ($relation === 'brand') {
            $brands = Product::query()->whereIn('id', $about)->whereNotNull('brand_id')->pluck('brand_id')->unique()->all();
            $query->whereIn('brand_id', $brands ?: [0]);

            return $brands !== [];
        }
        if ($relation === 'category' || $relation === 'parent_category') {
            $ids = self::sharedCategoryIds($about, $relation === 'parent_category');
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $ids ?: [0]));

            return $ids !== [];
        }

        return true;
    }

    /**
     * The categories products in the same place are found in. A product is usually filed under a
     * category and the ones above it, so its place is the deepest: one that has none of its other
     * categories below it. The parent's is that place's parent with everything under it, or the
     * place itself when it has no parent.
     *
     * @param  list<int>  $about
     * @return list<int>
     */
    private static function sharedCategoryIds(array $about, bool $parent): array
    {
        $out = [];
        $products = Product::query()->whereIn('id', $about)->with(['categories' => fn ($q) => $q->where('is_active', true)])->get(['id']);
        foreach ($products as $product) {
            $above = $product->categories->pluck('parent_id')->filter()->all();
            foreach ($product->categories as $category) {
                if (in_array($category->id, $above, true)) {
                    continue;
                }
                $from = $parent && $category->parent_id ? Category::whereKey($category->parent_id)->where('is_active', true)->first() ?? $category : $category;
                array_push($out, ...($parent ? $from->selfAndDescendantIds() : [(int) $category->id]));
            }
        }

        return array_values(array_unique($out));
    }

    /** False when a list of categories or brands names none that can be shown. */
    private static function narrowToLists(Builder $query, array $criteria): bool
    {
        $categories = self::ids($criteria['categories'] ?? []);
        if ($categories !== []) {
            $all = Category::whereIn('id', $categories)->where('is_active', true)->get()
                ->flatMap(fn (Category $c) => ($criteria['subcategories'] ?? true) ? $c->selfAndDescendantIds() : [$c->id])->unique()->all();
            if ($all === []) {
                return false;
            }
            $query->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $all));
        }
        $brands = self::ids($criteria['brands'] ?? []);
        if ($brands !== []) {
            $active = Brand::whereIn('id', $brands)->where('is_active', true)->pluck('id')->all();
            if ($active === []) {
                return false;
            }
            $query->whereIn('brand_id', $active);
        }

        return true;
    }

    private static function narrowToAmounts(Builder $query, array $criteria): void
    {
        foreach (['min_price' => ['price', '>='], 'max_price' => ['price', '<='], 'min_quantity' => ['quantity', '>='], 'max_quantity' => ['quantity', '<=']] as $key => [$column, $is]) {
            if (is_numeric($criteria[$key] ?? null)) {
                $query->where($query->qualifyColumn($column), $is, (float) $criteria[$key]);
            }
        }
    }

    private static function narrowToValues(Builder $query, array $criteria): void
    {
        $values = fn (mixed $list): array => array_slice(array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : '', (array) $list), fn ($v) => $v !== '')), 0, 50);
        foreach ((array) ($criteria['attributes'] ?? []) as $id => $list) {
            if (($any = $values($list)) !== []) {
                $query->whereHas('productAttributes', fn ($q) => $q->where('attribute_id', (int) $id)->whereIn('value', $any));
            }
        }
        foreach ((array) ($criteria['options'] ?? []) as $name => $list) {
            if (($any = $values($list)) !== []) {
                $query->whereHas('variantTypes', fn ($q) => $q->where('name', (string) $name)->whereHas('values', fn ($v) => $v->whereIn('value', $any)));
            }
        }
    }

    /**
     * Products in the same orders as these, most orders first. Kept for an hour like the
     * best-seller ranking: it reads order lines, and the answer is the same for every shopper.
     *
     * @param  list<int>  $about
     * @return list<int>
     */
    public static function alsoBoughtIds(array $about): array
    {
        if ($about === []) {
            return [];
        }
        sort($about);

        return Cache::remember('product_feed_also_bought_' . md5(implode(',', $about)), self::BEST_SELLERS_TTL, fn () => OrderProduct::query()
            ->whereIn('order_id', OrderProduct::query()->whereIn('product_id', $about)->select('order_id'))
            ->whereNotNull('product_id')
            ->whereNotIn('product_id', $about)
            ->groupBy('product_id')
            ->orderByRaw('COUNT(DISTINCT order_id) DESC')
            ->orderByDesc('product_id')
            ->limit(self::IDS_MAX)
            ->pluck('product_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }

    /** Products ranked for best sellers; the rest follow by views. */
    public const BEST_SELLERS_RANKED = 500;

    /** How long the best-seller ranking is kept before it is summed again. */
    public const BEST_SELLERS_TTL = 3600;

    public const BEST_SELLERS_CACHE_KEY = 'product_feed_best_seller_ids';

    /**
     * Product ids by revenue from order lines, highest first, for the whole
     * store. Summing every order line is the one costly part of the list
     * and the answer is the same for every shopper, so it is cached for an
     * hour (a sale moves a product up at most that much later) and kept for
     * the request.
     *
     * @return list<int>
     */
    public static function bestSellerIds(): array
    {
        return RequestCache::remember(self::BEST_SELLERS_CACHE_KEY, fn () => Cache::remember(self::BEST_SELLERS_CACHE_KEY, self::BEST_SELLERS_TTL, function () {
            $prefix = DB::getTablePrefix();

            return OrderProduct::query()
                ->whereNotNull('product_id')
                ->groupBy('product_id')
                ->havingRaw("SUM({$prefix}order_products.price * {$prefix}order_products.quantity) > 0")
                ->orderByRaw("SUM({$prefix}order_products.price * {$prefix}order_products.quantity) DESC")
                ->orderByDesc('product_id')
                ->limit(self::BEST_SELLERS_RANKED)
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }));
    }

    /**
     * How many pieces of each product were ordered, over the same order lines as the
     * best-seller ranking; 0 for one never ordered. Kept for an hour, like the ranking.
     *
     * @param  array<int|string>  $productIds
     * @return array<int, int>
     */
    public static function unitsSold(array $productIds): array
    {
        $ids = self::ids($productIds);
        $key = fn (int $id): string => 'product_feed_units_sold_' . $id;
        $kept = $ids === [] ? [] : Cache::many(array_map($key, $ids));
        $missing = array_values(array_filter($ids, fn (int $id) => ($kept[$key($id)] ?? null) === null));

        if ($missing !== []) {
            $sold = OrderProduct::query()->whereIn('product_id', $missing)->groupBy('product_id')
                ->selectRaw('product_id, SUM(quantity) as units')->pluck('units', 'product_id');
            foreach ($missing as $id) {
                $kept[$key($id)] = max(0, (int) ($sold[$id] ?? 0));
            }
            Cache::putMany(array_intersect_key($kept, array_flip(array_map($key, $missing))), self::BEST_SELLERS_TTL);
        }

        $out = [];
        foreach ($ids as $id) {
            $out[$id] = (int) $kept[$key($id)];
        }

        return $out;
    }

    /**
     * Order a product query by best sellers: the ranked products first, in
     * the order of bestSellerIds(), then the rest by views, then the newest
     * id, so the order is the same on every page of a listing.
     *
     * The ranking comes from a cached list, so a page never sums the
     * store's order lines; the query's own filters (visibility, category,
     * brand) still apply.
     */
    public static function orderByBestSellers(Builder $query): Builder
    {
        $ranked = self::bestSellerIds();
        if ($ranked !== []) {
            $column = $query->getQuery()->getGrammar()->wrap($query->getModel()->getQualifiedKeyName());
            $bindings = [];
            foreach ($ranked as $position => $id) {
                array_push($bindings, $id, $position);
            }
            $bindings[] = count($ranked);
            $query->orderByRaw("CASE {$column} " . str_repeat('WHEN ? THEN ? ', count($ranked)) . 'ELSE ? END', $bindings);
        }

        // Everything that has sold nothing has sold the same amount, so a
        // store with no orders yet would return whatever the database felt
        // like. Views break the tie, which is the closest thing to a seller
        // a new shop has.
        return $query->orderByDesc($query->qualifyColumn('views'))->orderByDesc($query->qualifyColumn('id'));
    }

    /** Order a product query by views, most first, then the newest id. */
    public static function orderByMostViewed(Builder $query): Builder
    {
        return $query->orderByDesc($query->qualifyColumn('views'))->orderByDesc($query->qualifyColumn('id'));
    }

    private static function order(Builder $query, string $filter): void
    {
        switch ($filter) {
            case 'best_sellers':
                self::orderByBestSellers($query);
                break;
            case 'most_viewed':
                self::orderByMostViewed($query);
                break;
            case 'random':
                $query->inRandomOrder();
                break;
            case 'on_sale':
                // On sale narrows; the list itself reads newest first.
                $query->latest('date_available')->orderByDesc('id');
                break;
            default:
                $query->whereNotNull('date_available')->latest('date_available')->orderByDesc('id');
        }
    }
}
