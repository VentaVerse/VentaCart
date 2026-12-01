<?php

namespace App\Support\CostAdapters;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Costs\Contracts\CostedCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The store's catalog as the costs module reads it. A Variation is a product variant. Whether a
 * product has Variations is read from its variant rows rather than its has_variants flag: the
 * rows are what a buyer chooses from, and the flag can lag behind them.
 */
final class StoreCosts implements CostedCatalog
{
    public function hasVariations(Model $product): bool
    {
        /** @var Product $product */
        if (! $product->exists) {
            return false;
        }

        return $product->variants()->exists();
    }

    /** @return Collection<int, ProductVariant> */
    public function everyVariation(Model $product): Collection
    {
        /** @var Product $product */
        return $product->variants()->orderBy('id')->get()
            ->each(fn (ProductVariant $variant) => $variant->setRelation('product', $product));
    }

    public function productOf(Model $variation): ?Model
    {
        /** @var ProductVariant $variation */
        if ($variation->relationLoaded('product')) {
            return $variation->getRelation('product');
        }

        return Product::withoutGlobalScopes()->find($variation->product_id);
    }
}
