<?php

namespace App\Support\PricingAdapters;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The store's catalog as the pricing module reads it. A Variation is a product variant; its
 * price already carries its difference from the product's price. The Variations a buyer can
 * choose are the switched-on ones, in the order they were made, as the product page lists them.
 */
final class StoreCatalog implements PricedCatalog
{
    public function regularPrice(Model $product, ?Model $variation): string
    {
        return self::fourPlaces($variation?->price ?? $product->price);
    }

    public function productPrice(Model $product): string
    {
        return self::fourPlaces($product->price);
    }

    /** @return Collection<int, ProductVariant> */
    public function variations(Model $product): Collection
    {
        /** @var Product $product */
        if (! $product->relationLoaded('variants')) {
            $product->setRelation('variants', $product->variants()->get());
        }

        return $product->variants
            ->filter(fn (ProductVariant $variant) => (bool) $variant->is_active)
            ->sortBy(fn (ProductVariant $variant) => (int) $variant->getKey())
            ->values();
    }

    public function variationLabel(Model $variation): string
    {
        /** @var ProductVariant $variation */
        $name = trim((string) $variation->name);

        return match (true) {
            $name !== '' => $name,
            trim((string) $variation->sku) !== '' => (string) $variation->sku,
            default => 'Variation '.$variation->getKey(),
        };
    }

    /**
     * A stored price at 4 places. The price columns hold 2 places, and a missing price is 0,
     * which reads as no price where zero prices are not allowed.
     */
    private static function fourPlaces(mixed $price): string
    {
        if ($price === null || $price === '') {
            return PriceMath::formatUnits(0);
        }

        // An unsaved float (a price set in code) is read at its 2 stored places.
        if (is_float($price)) {
            $price = number_format($price, 2, '.', '');
        }

        return PriceMath::formatUnits(PriceMath::units(is_int($price) ? $price : (string) $price));
    }
}
