<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\ResolvedPrice;

/**
 * The one place a storefront view gets a product's price from.
 *
 * Cards, widgets and product pages must show what the cart will charge. A
 * view that picks a price on its own drifts from the cart: it misses the
 * default customer group's discounts for guests, or weighs a special
 * against a discount another way, and the shopper sees one price on the
 * card and another at checkout. This asks the shared PriceResolver, as the
 * cart does, for both the amount and the rule behind it.
 */
final class Pricing
{
    /**
     * @param  int|null  $variantId  a variant of this product; its own price and rules apply
     * @param  int  $quantity  the quantity the price is for (quantity tiers start above 1)
     */
    public static function display(Product $product, ?int $variantId = null, int $quantity = 1): DisplayPrice
    {
        $product->loadMissing(['specials', 'discounts']);

        $resolved = app(PriceResolver::class)->resolve(
            $product,
            self::buyableVariant($product, $variantId),
            CartService::customerGroupId(),
            max(1, $quantity),
        );
        // A countdown runs to the special's end; a discount never ends.
        $special = $resolved->source === ResolvedPrice::SPECIAL ? $resolved->special : null;

        return new DisplayPrice(
            price: (float) $resolved->price,
            regularPrice: (float) $resolved->regularPrice,
            source: $resolved->source,
            special: $special,
            endsAt: $special?->ends_at,
        );
    }

    /**
     * Every minimum quantity above 1 that a discount for the group names on the product (its
     * Variations' own rows included), ascending, whether or not it lowers a price. A page
     * that shows several Variations prices each at these quantities.
     *
     * @return list<int>
     */
    public static function tierQuantities(Product $product, ?int $customerGroupId): array
    {
        return app(PriceResolver::class)->tierQuantities($product, null, $customerGroupId);
    }

    /**
     * The "buy more, pay less" steps of the product's own row (or one variant) for the group:
     * each quantity above 1 whose unit price is below the price before it, ascending.
     *
     * @return list<array{qty: int, price: float}>
     */
    public static function tiers(Product $product, ?int $customerGroupId, ?int $variantId = null): array
    {
        $steps = app(PriceResolver::class)->tiers($product, self::buyableVariant($product, $variantId), $customerGroupId);

        return array_map(fn (array $step): array => ['qty' => $step['quantity'], 'price' => (float) $step['price']], $steps);
    }

    /**
     * The variant a shopper can buy, or null for the product's own row. A variant that is
     * switched off cannot be bought, so it has no price of its own to show.
     */
    private static function buyableVariant(Product $product, ?int $variantId): ?ProductVariant
    {
        if ($variantId === null) {
            return null;
        }

        $variant = $product->relationLoaded('variants')
            ? $product->variants->firstWhere('id', $variantId)
            : $product->variants()->whereKey($variantId)->first();

        return $variant !== null && $variant->is_active ? $variant : null;
    }
}
