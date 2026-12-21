<?php

namespace Extensions\ErpSync\Http;

use App\Models\Product;
use App\Models\ProductDiscount;
use App\Models\ProductSpecial;
use App\Support\Pricing\PriceMath;

/**
 * A product's special prices and discounts as the ERP API shows them.
 *
 * One shape for the pricing endpoints and the product read, so a list read
 * from either can be sent straight back in a PUT. Version 1 knows specials
 * for every customer group and every Variation, and discounts for every
 * Variation, so only those are listed. Each row carries the price
 * it works out to on the product's own price, so a sync can check a percent
 * without repeating the arithmetic. Times carry the store's offset.
 */
final class PriceRows
{
    /** @return list<array<string, mixed>> */
    public static function specials(Product $product): array
    {
        return $product->specials
            ->filter(fn (ProductSpecial $s) => $s->customer_group_id === null && $s->variation_id === null)
            ->map(fn (ProductSpecial $s) => [
            'id' => $s->id,
            'type' => $s->price_type,
            'value' => (float) $s->value,
            'starts_at' => $s->starts_at?->toIso8601String(),
            'ends_at' => $s->ends_at?->toIso8601String(),
            'price' => self::price($product, $s),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    public static function discounts(Product $product): array
    {
        return $product->discounts
            ->filter(fn (ProductDiscount $d) => $d->variation_id === null)
            ->map(fn (ProductDiscount $d) => [
            'id' => $d->id,
            'customer_group_id' => $d->customer_group_id === null ? null : (int) $d->customer_group_id,
            'min_quantity' => (int) $d->min_quantity,
            'type' => $d->price_type,
            'value' => (float) $d->value,
            'price' => self::price($product, $d),
            'updated_at' => $d->updated_at?->toIso8601String(),
        ])->values()->all();
    }

    /** What a row works out to on the product's own price, as a number with 2 places. */
    private static function price(Product $product, ProductSpecial|ProductDiscount $row): float
    {
        $price = PriceMath::formatUnits(PriceMath::units((string) $product->price));

        return (float) PriceMath::format(PriceMath::rulePrice((string) $row->price_type, (string) $row->value, $price, $price, true));
    }
}
