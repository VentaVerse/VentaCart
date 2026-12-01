<?php

namespace App\Support\Costs;

use App\Support\Costs\Contracts\CostedCatalog;
use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The cost rules of a product and its Variations.
 *
 * A product without Variations has a unit cost from its own three inputs and its regular price.
 * A product with Variations holds no cost of its own; each Variation has a unit cost from its own
 * inputs and its own regular price, never the product's cost. No input at all is no cost (null),
 * which is different from a cost of 0: 0 is never stored.
 */
class ProductCost
{
    /** The refusal of a product cost sent for a product that already had Variations. */
    public const VARIATIONS_MESSAGE = 'This product has Variations; set the cost on each Variation.';

    public function __construct(
        protected CostedCatalog $catalog,
        protected PricedCatalog $prices,
    ) {}

    /**
     * The product cost inputs of a save, settled against its Variations. Without Variations the
     * payload is returned as it came. A product that ends the save with Variations has no cost
     * of its own, so its inputs are set to no cost here. An input holding no cost (blank or 0)
     * is taken quietly, as a form posting its hidden boxes would send. A real cost is refused on
     * its field when the product already had Variations, so a screen fault cannot drop it
     * unseen; on the save that adds the first Variation it is dropped and the cost cleared.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function settle(array $data, bool $hadVariations, bool $willHaveVariations): array
    {
        if (! $willHaveVariations) {
            return $data;
        }

        $errors = [];
        foreach (CostFields::INPUTS as $field) {
            $sent = $data[$field] ?? null;
            $data[$field] = null;
            if (! $hadVariations || ! CostFields::plain($sent) || CostFields::stored($sent) === null) {
                continue;
            }
            $errors[$field] = [static::VARIATIONS_MESSAGE];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** A product's own unit cost: none while it has Variations, else from its own inputs. */
    public function unitCost(Model $product): ?string
    {
        if ($this->catalog->hasVariations($product)) {
            return null;
        }

        return $this->fromInputs($product, fn () => $this->prices->regularPrice($product, null));
    }

    /**
     * A Variation's unit cost from its own inputs and its own regular price. The product is read
     * only when a share of the price needs the price.
     */
    public function variationUnitCost(Model $variation, ?Model $product = null): ?string
    {
        return $this->fromInputs($variation, function () use ($variation, $product): string {
            $product ??= $this->catalog->productOf($variation);
            if ($product === null) {
                throw new RuntimeException('Variation '.$variation->getKey().' has no product to price it against.');
            }

            return $this->prices->regularPrice($product, $variation);
        });
    }

    /**
     * Sets a product's cost columns before it is saved: each input of 0 becomes no cost, and the
     * unit cost follows the inputs, or every column is cleared while the product has Variations.
     */
    public function applyToProduct(Model $product): void
    {
        $this->normalize($product);
        if ($this->catalog->hasVariations($product)) {
            foreach (CostFields::COLUMNS as $column) {
                $this->put($product, $column, null);
            }

            return;
        }

        $this->put($product, 'unit_cost', $this->unitCost($product));
    }

    /** Sets a Variation's inputs and unit cost before it is saved. */
    public function applyToVariation(Model $variation): void
    {
        $this->normalize($variation);
        $this->put($variation, 'unit_cost', $this->variationUnitCost($variation));
    }

    /**
     * What the stored cost columns of a product and its Variations should hold but do not: each
     * entry is the row, and the columns with the value they should have.
     *
     * @return list<array{model: Model, changes: array<string, ?string>}>
     */
    public function differences(Model $product): array
    {
        $found = [];
        $varied = $this->catalog->hasVariations($product);
        $expected = $varied
            ? array_fill_keys(CostFields::COLUMNS, null)
            : ['unit_cost' => $this->unitCost($product)];
        $changes = $this->changed($product, $expected);
        if ($changes !== []) {
            $found[] = ['model' => $product, 'changes' => $changes];
        }

        foreach ($this->catalog->everyVariation($product) as $variation) {
            $changes = $this->changed($variation, ['unit_cost' => $this->variationUnitCost($variation, $product)]);
            if ($changes !== []) {
                $found[] = ['model' => $variation, 'changes' => $changes];
            }
        }

        return $found;
    }

    /**
     * Recomputes the unit cost of a product and every Variation and writes only the rows that
     * differ, without model events or timestamps: for code that wrote cost or price columns
     * around the models. Returns how many rows were written.
     */
    public function refresh(Model $product): int
    {
        $written = 0;
        foreach ($this->differences($product) as ['model' => $model, 'changes' => $changes]) {
            $model->newQueryWithoutScopes()->whereKey($model->getKey())->update($changes);
            foreach ($changes as $column => $value) {
                $model->setAttribute($column, $value);
            }
            $model->syncOriginalAttributes(array_keys($changes));
            $written++;
        }

        return $written;
    }

    /** Each input as stored: blank and 0 are no cost. */
    protected function normalize(Model $model): void
    {
        foreach (CostFields::INPUTS as $column) {
            $value = $model->getAttribute($column);
            $stored = CostFields::stored($value);
            if ($stored === null && $value !== null) {
                $model->setAttribute($column, null);
            }
        }
    }

    /**
     * Sets a column, leaving one the model never held untouched when there is nothing to put in
     * it: a new row then takes the column's own default of no cost.
     */
    protected function put(Model $model, string $column, ?string $value): void
    {
        if ($value === null && ! array_key_exists($column, $model->getAttributes())) {
            return;
        }

        $model->setAttribute($column, $value);
    }

    /** @param  callable(): string  $price */
    protected function fromInputs(Model $model, callable $price): ?string
    {
        $amount = CostFields::stored($model->getAttribute('cost_amount'));
        $percentage = CostFields::stored($model->getAttribute('cost_percentage'));
        $additional = CostFields::stored($model->getAttribute('cost_additional'));
        if ($amount === null && $percentage === null && $additional === null) {
            return null;
        }

        return CostFormula::unitCost($percentage === null ? '0' : $price(), $amount, $percentage, $additional);
    }

    /**
     * @param  array<string, ?string>  $expected
     * @return array<string, ?string>
     */
    protected function changed(Model $model, array $expected): array
    {
        $changes = [];
        foreach ($expected as $column => $value) {
            $stored = $model->getAttribute($column);
            $same = $stored === null || $stored === ''
                ? $value === null
                : $value !== null && PriceMath::units($this->plainDecimal($stored)) === PriceMath::units($value);
            if (! $same) {
                $changes[$column] = $value;
            }
        }

        return $changes;
    }

    private function plainDecimal(mixed $value): string
    {
        return is_float($value) ? number_format($value, 4, '.', '') : (string) $value;
    }
}
