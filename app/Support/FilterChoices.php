<?php

namespace App\Support;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The filters a product listing offers (price, brand, in stock, on sale), the
 * same on a category, a brand and the search page: applying the shopper's
 * choice, and working out which choices the listing has to offer.
 *
 * The choices are counted over the listing before the shopper's own filters,
 * so ticking one brand never hides the others. Every query starts from the
 * caller's product query, so the customer-group visibility scope and every
 * other rule on it still apply.
 */
final class FilterChoices
{
    public const IN_STOCK = 'in_stock';

    /** Narrow $query to what the request asks for. */
    public static function apply(Builder $query, Request $request): Builder
    {
        $min = $request->query('min_price');
        $max = $request->query('max_price');
        if (is_numeric($min)) {
            $query->where('price', '>=', (float) $min);
        }
        if (is_numeric($max)) {
            $query->where('price', '<=', (float) $max);
        }

        $brands = self::ids($request->query('brand'));
        if ($brands !== []) {
            $query->whereIn('brand_id', $brands);
        }

        if (self::inStock($request->query(self::IN_STOCK))) {
            self::applyInStock($query);
        }

        ProductListing::applyOnSale($query, $request->query(ProductListing::ON_SALE));

        return $query;
    }

    /** Products the shopper can buy now: stock left, or stock not counted. */
    public static function applyInStock(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->where('quantity', '>', 0)->orWhere('track_stock', false));
    }

    /** Whether the request asks for products in stock only: set to anything but empty or 0. */
    public static function inStock(mixed $requested): bool
    {
        return is_scalar($requested) && ! in_array((string) $requested, ['', '0'], true);
    }

    /**
     * The choices a listing offers, counted over $base: four small aggregate
     * queries, whatever the size of the listing.
     *
     * @return array{
     *     brands: list<array{id: int, name: string, slug: string, count: int}>,
     *     price: array{min: float, max: float}|null,
     *     in_stock: int,
     *     on_sale: int,
     * }
     */
    public static function for(Builder $base): array
    {
        $base = (clone $base)->setEagerLoads([])->reorder();

        $counts = (clone $base)->whereNotNull('brand_id')
            ->selectRaw('brand_id, COUNT(*) as aggregate')
            ->groupBy('brand_id')
            ->pluck('aggregate', 'brand_id');

        $brands = $counts->isEmpty() ? [] : Brand::query()
            ->where('is_active', true)
            ->whereIn('id', $counts->keys())
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (Brand $brand) => [
                'id' => (int) $brand->id,
                'name' => (string) $brand->name,
                'slug' => (string) $brand->slug,
                'count' => (int) $counts[$brand->id],
            ])->all();

        $range = (clone $base)->toBase()->selectRaw('MIN(price) as min_price, MAX(price) as max_price')->first();
        $price = $range && $range->min_price !== null
            ? ['min' => (float) $range->min_price, 'max' => (float) $range->max_price]
            : null;

        return [
            'brands' => $brands,
            'price' => $price,
            'in_stock' => self::applyInStock(clone $base)->count(),
            'on_sale' => ProductListing::applyOnSale(clone $base, '1')->count(),
        ];
    }

    /** @return list<int> */
    private static function ids(mixed $value): array
    {
        $values = is_array($value) ? $value : (is_scalar($value) ? explode(',', (string) $value) : []);

        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0, $values),
            fn (int $id) => $id > 0,
        )));
    }
}
