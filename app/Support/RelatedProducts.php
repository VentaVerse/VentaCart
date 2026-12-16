<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * The related products a merchant picks by hand. Relating one product to another relates both:
 * each shows the other, and taking one off takes it off on both sides. Links that came in one
 * way only, from an import, keep that until one of the two is added or taken off.
 */
final class RelatedProducts
{
    /** The most a product holds. */
    public const MAX = 100;

    /** Make $ids the product's related products, in that order. @param array<int|string> $ids */
    public static function save(Product $product, array $ids): void
    {
        $id = (int) $product->getKey();
        $wanted = array_slice(array_values(array_diff(ProductFeed::parseIds($ids), [$id])), 0, self::MAX);
        $wanted = $wanted === [] ? [] : array_values(array_intersect($wanted, Product::withoutGlobalScopes()->whereIn('id', $wanted)->pluck('id')->map(fn ($v) => (int) $v)->all()));

        DB::transaction(function () use ($id, $wanted) {
            $table = fn () => DB::table('product_related');
            $had = $table()->where('product_id', $id)->pluck('related_id')->map(fn ($v) => (int) $v)->all();
            $table()->where('product_id', $id)->delete();
            if ($wanted !== []) {
                $table()->insert(array_map(fn (int $other, int $i) => ['product_id' => $id, 'related_id' => $other, 'sort_order' => $i], $wanted, array_keys($wanted)));
            }

            // The other side follows what was added or taken off here, and nothing else: a link
            // an import brought one way stays as it is when either product is saved.
            $off = array_values(array_diff($had, $wanted));
            if ($off !== []) {
                $table()->where('related_id', $id)->whereIn('product_id', $off)->delete();
            }
            $new = array_values(array_diff($wanted, $had));
            $known = $new === [] ? [] : $table()->where('related_id', $id)->whereIn('product_id', $new)->pluck('product_id')->map(fn ($v) => (int) $v)->all();
            $last = $new === [] ? [] : $table()->whereIn('product_id', $new)->groupBy('product_id')->selectRaw('product_id, MAX(sort_order) as last')->pluck('last', 'product_id')->all();
            $back = array_map(fn (int $other) => ['product_id' => $other, 'related_id' => $id, 'sort_order' => isset($last[$other]) ? (int) $last[$other] + 1 : 0], array_values(array_diff($new, $known)));
            if ($back !== []) {
                $table()->insert($back);
            }
        });
    }

    /**
     * The picks of one or several products, in their order, each once, none of the given ones.
     *
     * @param  list<int>  $about
     * @return list<int>
     */
    public static function ids(array $about): array
    {
        return $about === [] ? [] : DB::table('product_related')->whereIn('product_id', $about)->whereNotIn('related_id', $about)
            ->orderBy('sort_order')->orderBy('related_id')->limit(ProductFeed::IDS_MAX * 2)
            ->pluck('related_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }
}
