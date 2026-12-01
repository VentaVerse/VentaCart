<?php

namespace App\Support\Costs\Contracts;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What the costs module reads from an app's catalog beyond prices, which it reads through the
 * pricing module's PricedCatalog. Each app binds its own, so the shared code never names a
 * Variation table, a flag column or a relation.
 */
interface CostedCatalog
{
    /**
     * Whether the product has Variations. A product with Variations holds no cost of its own:
     * each Variation carries its own.
     */
    public function hasVariations(Model $product): bool;

    /**
     * Every Variation of the product, switched on or not, in a stable order. A Variation that
     * cannot be bought today still has a cost.
     *
     * @return Collection<int, Model>
     */
    public function everyVariation(Model $product): Collection;

    /** The product a Variation belongs to, or null when it has none. */
    public function productOf(Model $variation): ?Model;
}
