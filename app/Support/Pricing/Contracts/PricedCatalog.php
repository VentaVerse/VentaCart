<?php

namespace App\Support\Pricing\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the pricing module reads from an app's catalog. Each app binds its own, so the shared
 * code never names a price column, an enabled flag or a Variation table.
 */
interface PricedCatalog
{
    /**
     * The price a row sells at before any special or discount, at 4 places: the Variation's own
     * price, or the product's when no Variation is given.
     */
    public function regularPrice(Model $product, ?Model $variation): string;

    /** The product's own price at 4 places, which an all-Variations fixed rule is written against. */
    public function productPrice(Model $product): string;

    /**
     * The product's Variations a buyer can choose, in display order. Loads them once when the
     * caller has not.
     *
     * @return Collection<int, Model>
     */
    public function variations(Model $product): Collection;

    /** A Variation's name as a merchant knows it. */
    public function variationLabel(Model $variation): string;
}
