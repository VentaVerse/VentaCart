<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\Setting;

/**
 * Whether a cart line can be bought right now, answered in one place for
 * the cart page, the mini cart, the checkout page and order placement.
 * Themes read the answer and never work it out themselves.
 *
 * A line keeps its place in the cart whatever happens to its product, so
 * the shopper sees what changed and decides what to do with it:
 *
 * - ok: can be ordered.
 * - short: stock is tracked and blocking is on, and fewer are left than
 *   the line asks for. Lowering the quantity makes it ok again.
 * - out: stock is tracked and blocking is on, and none are left.
 * - variation: the product is for sale but the line's variation is not
 *   (deleted, switched off, or the product now needs one). Another
 *   variation can be chosen.
 * - gone: the product is deleted, switched off, or hidden from this
 *   shopper (its page would not be found). Nothing can be done but remove
 *   the line.
 */
final class CartLineState
{
    public const OK = 'ok';

    public const SHORT = 'short';

    public const OUT = 'out';

    public const VARIATION = 'variation';

    public const GONE = 'gone';

    /**
     * Stock at or below this is shown as "Only N left"; above it the
     * storefront only says the item is in stock.
     */
    public const LOW_STOCK = 5;

    /** Does the store refuse orders for more than it has in stock? */
    public static function blocksOutOfStock(): bool
    {
        return (Setting::where('group', 'checkout')
            ->where('key', 'block_out_of_stock')
            ->value('value') ?? '1') === '1';
    }

    /**
     * The line's state. $blocksOutOfStock is read from the settings when
     * not given; pass it when asking about many lines.
     */
    public static function of(CartItem $item, ?bool $blocksOutOfStock = null): string
    {
        $product = $item->product;
        if (! $product || ! $product->is_active) {
            return self::GONE;
        }

        $variant = $item->productVariant;
        $variantMissing = $item->product_variant_id === null
            ? ($item->variant_label !== null && $item->variant_label !== '') || $product->has_variants
            : ! $variant || ! $variant->is_active || (int) $variant->product_id !== (int) $product->id;

        if ($variantMissing) {
            return self::VARIATION;
        }

        $left = self::stockFor($item, $blocksOutOfStock);
        if ($left === null) {
            return self::OK;
        }

        if ($left <= 0) {
            return self::OUT;
        }

        return $left < (int) $item->quantity ? self::SHORT : self::OK;
    }

    /**
     * How many can be had of the line's product or variation, or null when
     * the store does not count (stock not tracked, or orders beyond stock
     * allowed). Meaningful only for a line whose product and variation
     * exist.
     */
    public static function stockFor(CartItem $item, ?bool $blocksOutOfStock = null): ?int
    {
        $product = $item->product;
        if (! $product || ! $product->track_stock) {
            return null;
        }

        if (! ($blocksOutOfStock ?? self::blocksOutOfStock())) {
            return null;
        }

        $variant = $item->productVariant;

        return (int) ($variant ? $variant->quantity : $product->quantity);
    }

    /** The short note a line in this state carries, or null for none. */
    public static function note(string $state, ?int $left = null): ?string
    {
        return match ($state) {
            self::SHORT => 'Only ' . max(0, (int) $left) . ' left',
            self::OUT => 'Out of stock',
            self::VARIATION => 'Variation unavailable',
            self::GONE => 'Product unavailable',
            default => null,
        };
    }

    /** Only a line that can be bought can be chosen for an order. */
    public static function selectable(string $state): bool
    {
        return $state === self::OK;
    }

    /** A gone product has no page to link to. */
    public static function hasPage(string $state): bool
    {
        return $state !== self::GONE;
    }

    /** The shopper may pick another variation of a product that has some for sale. */
    public static function canChangeVariation(CartItem $item, string $state): bool
    {
        if ($state === self::GONE || ! $item->product?->has_variants) {
            return false;
        }

        return $item->product->relationLoaded('variants')
            ? $item->product->variants->contains(fn ($variant) => $variant->is_active)
            : $item->product->variants()->where('is_active', true)->exists();
    }
}
