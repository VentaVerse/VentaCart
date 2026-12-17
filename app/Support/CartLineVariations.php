<?php

namespace App\Support;

use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Services\CartService;
use App\Support\Images\ImageCache;

/**
 * What a theme needs to let the shopper pick another variation for a cart
 * line: the product's name and picture, its variation types and values,
 * and each variation for sale with its price for this shopper, its stock
 * level and its picture.
 *
 * Only switched-on variations are listed, and only the values they use.
 * Stock is a level ("in", "low", "out"); the number left is given only at
 * or below the level the product page shows as "Only N left". Costs and
 * anything else the storefront does not show are never included.
 */
final class CartLineVariations
{
    /**
     * @return array{line: array{id: int, variant_id: ?int, quantity: int}, name: string, image_url: ?string, types: list<array{id: int, name: string, values: list<array{id: int, name: string}>}>, variants: list<array<string, mixed>>, current: list<int>}
     */
    public static function for(CartItem $item): array
    {
        $product = $item->product;
        $product->loadMissing(['images', 'specials', 'discounts', 'variantTypes.values']);
        $variants = $product->variants()->where('is_active', true)->with('values')->orderBy('id')->get();
        $offered = $variants->flatMap(fn (ProductVariant $variant) => $variant->values->pluck('id'))->unique();

        $types = $product->variantTypes
            ->map(fn ($type) => [
                'id' => (int) $type->id,
                'name' => (string) $type->name,
                'values' => $type->values
                    ->whereIn('id', $offered->all())
                    ->sortBy('sort_order')
                    ->map(fn ($value) => ['id' => (int) $value->id, 'name' => (string) $value->value])
                    ->values()
                    ->all(),
            ])
            ->filter(fn ($type) => $type['values'] !== [])
            ->values()
            ->all();

        $tracked = (bool) $product->track_stock && CartLineState::blocksOutOfStock();
        $quantity = max(1, (int) $item->quantity);
        $groupId = CartService::customerGroupId();

        $current = $variants->firstWhere('id', $item->product_variant_id);

        return [
            'line' => [
                'id' => (int) $item->id,
                'variant_id' => $current ? (int) $current->id : null,
                'quantity' => (int) $item->quantity,
            ],
            'name' => (string) $product->name,
            'image_url' => self::imageUrl($item->image),
            'types' => $types,
            'variants' => $variants->map(function (ProductVariant $variant) use ($product, $tracked, $quantity, $groupId) {
                $left = (int) $variant->quantity;
                $stock = ! $tracked ? 'in' : ($left <= 0 ? 'out' : ($left <= CartLineState::LOW_STOCK ? 'low' : 'in'));

                return [
                    'id' => (int) $variant->id,
                    'values' => $variant->values->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
                    'label' => (string) $variant->name,
                    'price' => round(CartService::resolvePrice($product, $variant, $quantity, $groupId), 2),
                    'stock' => $stock,
                    'left' => $stock === 'low' ? $left : null,
                    'image_url' => self::imageUrl(CartService::pictureOf($product, $variant)),
                ];
            })->all(),
            'current' => $current ? $current->values->pluck('id')->map(fn ($id) => (int) $id)->values()->all() : [],
        ];
    }

    private static function imageUrl(?string $path): ?string
    {
        return $path ? ImageCache::url($path, 'cart') : null;
    }
}
