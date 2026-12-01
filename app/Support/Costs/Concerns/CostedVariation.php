<?php

namespace App\Support\Costs\Concerns;

use App\Support\Costs\CostFields;
use App\Support\Costs\ProductCost;
use Illuminate\Database\Eloquent\Model;

/**
 * A Variation model's cost columns: their casts, and a saving hook that keeps the unit cost in
 * step with its own inputs and its own price. A change to the product's price or cost leaves it
 * alone. The model may list more columns the cost depends on by defining costDependsOn().
 */
trait CostedVariation
{
    public static function bootCostedVariation(): void
    {
        static::saving(function (Model $variation): void {
            $watched = [...CostFields::INPUTS, ...$variation->costDependsOn()];
            if (! $variation->exists || $variation->isDirty($watched)) {
                app(ProductCost::class)->applyToVariation($variation);
            }
        });
    }

    public function initializeCostedVariation(): void
    {
        $this->mergeCasts([
            'cost_amount' => 'decimal:4',
            'cost_percentage' => 'decimal:2',
            'cost_additional' => 'decimal:4',
            'unit_cost' => 'decimal:4',
        ]);
    }

    /**
     * The columns besides the inputs whose change moves the unit cost: the price, by default.
     *
     * @return list<string>
     */
    public function costDependsOn(): array
    {
        return ['price'];
    }
}
