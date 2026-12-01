<?php

namespace Tests\Feature\Pricing\Fixtures;

use App\Support\Pricing\PriceModels;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\ResolvedPrice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Shared by every app: writes specials and discounts through the mapped models and prices rows
 * through the resolver, at a fixed moment on a fixed store clock. Products, Variations and
 * groups come from the app's own PricingRows.
 */
trait PricedRules
{
    /** The moment pricing tests price at, on the store clock set in setUpPricedRules(). */
    protected function pricedAt(): Carbon
    {
        return Carbon::parse('2026-11-23 12:00:00', 'Asia/Manila');
    }

    protected function setUpPricedRules(): void
    {
        config(['app.timezone' => 'Asia/Manila']);
    }

    protected function special(int $product, string $type, string $value, ?int $variation = null, ?string $start = null, ?string $end = '2026-12-31', ?int $group = null): Model
    {
        return PriceModels::model('product_special')::create([
            'product_id' => $product,
            'variation_id' => $variation,
            'customer_group_id' => $group,
            'price_type' => $type,
            'value' => $value,
            'starts_at' => $start,
            'ends_at' => $end,
        ]);
    }

    protected function discount(int $product, string $type, string $value, ?int $group = null, int $min = 1, ?int $variation = null): Model
    {
        return PriceModels::model('product_discount')::create([
            'product_id' => $product,
            'variation_id' => $variation,
            'customer_group_id' => $group,
            'min_quantity' => $min,
            'price_type' => $type,
            'value' => $value,
        ]);
    }

    /** The product, read fresh past any global scope. */
    protected function productModel(int $id): Model
    {
        return PriceModels::model('product')::withoutGlobalScopes()->findOrFail($id);
    }

    protected function variationModel(int $id): Model
    {
        return PriceModels::model('variation')::withoutGlobalScopes()->findOrFail($id);
    }

    protected function price(int $product, ?int $group = null, int $quantity = 1, ?int $variation = null, ?Carbon $at = null): ResolvedPrice
    {
        return app(PriceResolver::class)->resolve(
            $this->productModel($product),
            $variation === null ? null : $this->variationModel($variation),
            $group,
            $quantity,
            $at ?? $this->pricedAt(),
        );
    }
}
