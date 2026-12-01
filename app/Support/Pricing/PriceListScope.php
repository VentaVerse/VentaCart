<?php

namespace App\Support\Pricing;

use Illuminate\Database\Eloquent\Builder;

/**
 * Which of a product's rule rows one list replaces: every row, the rows for all Variations
 * (variation_id NULL), or one Variation's own rows. Rows outside the scope are never touched.
 */
class PriceListScope
{
    protected function __construct(
        protected string $name,
        protected ?int $variationId = null,
    ) {}

    /** Every row of the product, whatever its Variation. */
    public static function product(): static
    {
        return new static('product');
    }

    /** The rows that apply to all Variations, and to the product's own row. */
    public static function allVariations(): static
    {
        return new static('all_variations');
    }

    /** One Variation's own rows. */
    public static function variation(int $id): static
    {
        return new static('variation', $id);
    }

    /** product, all_variations or variation. */
    public function name(): string
    {
        return $this->name;
    }

    public function variationId(): ?int
    {
        return $this->variationId;
    }

    /** Narrows a query on one product's rule rows to the rows this list holds. */
    public function constrain(Builder $query): Builder
    {
        return match ($this->name) {
            'all_variations' => $query->whereNull('variation_id'),
            'variation' => $query->where('variation_id', $this->variationId),
            default => $query,
        };
    }
}
