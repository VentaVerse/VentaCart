<?php

namespace App\Support\Costs;

use App\Support\Costs\Contracts\CostedCatalog;
use Illuminate\Database\Eloquent\Model;

/**
 * The unit cost an order line records when it is written: a Variation's own, or, for a product
 * without Variations, the product's. The line keeps it, so a later cost change never moves the
 * cost of a sale already made. A missing cost stays missing.
 */
final class OrderLineCost
{
    public static function of(?Model $product, ?Model $variation): ?string
    {
        if ($variation !== null) {
            return CostFields::stored($variation->getAttribute('unit_cost'));
        }

        // A product with Variations never lends a cost to a line that names none.
        if ($product === null || app(CostedCatalog::class)->hasVariations($product)) {
            return null;
        }

        return CostFields::stored($product->getAttribute('unit_cost'));
    }
}
