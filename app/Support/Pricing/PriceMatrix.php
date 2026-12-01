<?php

namespace App\Support\Pricing;

use App\Support\Pricing\Contracts\PricedCatalog;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * The numbers check around a converge migration: what every buyer paid before the move must
 * be what they pay after it. A migration captures the old prices with its own frozen copy of
 * the old formula, moves its rows, then compares against the resolver.
 *
 * It reads every product past any global scope an app adds, so a hidden product is checked.
 */
class PriceMatrix
{
    public function __construct(
        protected PriceResolver $prices,
        protected PricedCatalog $catalog,
    ) {}

    /**
     * Prices every product row and buyable Variation for each group, no group, and each quantity.
     *
     * @param  Closure(Model, ?Model, ?int, int): string  $before  the old rule, at 2 places
     * @param  list<int>  $groupIds
     * @param  Closure(Model): list<int>  $quantities  the tier quantities to check besides 1
     * @return list<array{product_id: int, variation_id: ?int, label: string, group_id: ?int, quantity: int, before: string}>
     */
    public function capture(Closure $before, array $groupIds, Closure $quantities): array
    {
        $captured = [];

        $this->products()->chunkById(200, function ($products) use (&$captured, $before, $groupIds, $quantities): void {
            foreach ($products as $product) {
                $steps = array_values(array_unique([1, ...$quantities($product)]));

                foreach ($this->rows($product) as $variation) {
                    foreach ([...$groupIds, null] as $groupId) {
                        foreach ($steps as $quantity) {
                            $captured[] = [
                                'product_id' => (int) $product->getKey(),
                                'variation_id' => $variation === null ? null : (int) $variation->getKey(),
                                'label' => $this->label($product, $variation),
                                'group_id' => $groupId,
                                'quantity' => $quantity,
                                'before' => $before($product, $variation, $groupId, $quantity),
                            ];
                        }
                    }
                }
            }
        });

        return $captured;
    }

    /**
     * Prices the same cells with the resolver and compares.
     *
     * @param  list<array{product_id: int, variation_id: ?int, label: string, group_id: ?int, quantity: int, before: string}>  $captured
     * @return array{checked: int, higher: list<string>}
     *
     * @throws PriceMatrixLowered when any price fell
     */
    public function compare(array $captured, ?CarbonInterface $at = null): array
    {
        $names = PriceModels::model('customer_group')::withoutGlobalScopes()->pluck('name', 'id')->all();
        $lowered = [];
        $higher = [];
        $product = null;
        $variations = [];

        foreach ($captured as $cell) {
            // The cells of one product are together, so each product is reloaded once, with
            // fresh relations, and never from an instance the migration changed.
            if ($product === null || (int) $product->getKey() !== $cell['product_id']) {
                $product = $this->products()->findOrFail($cell['product_id']);
                $variations = $this->catalog->variations($product)->keyBy(fn (Model $row) => (int) $row->getKey())->all();
            }

            if ($cell['variation_id'] !== null && ! isset($variations[$cell['variation_id']])) {
                throw new RuntimeException("{$cell['label']} was checked before the move but its Variation is no longer offered.");
            }

            $variation = $cell['variation_id'] === null ? null : $variations[$cell['variation_id']];
            $after = $this->prices->resolve($product, $variation, $cell['group_id'], $cell['quantity'], $at)->price;
            $afterCents = PriceMath::cents(PriceMath::units($after));
            $beforeCents = PriceMath::cents(PriceMath::units($cell['before']));

            if ($afterCents === $beforeCents) {
                continue;
            }

            $group = $cell['group_id'] === null ? 'none' : ($names[$cell['group_id']] ?? (string) $cell['group_id']);
            $line = "{$cell['label']}, group {$group}, quantity {$cell['quantity']}: {$cell['before']} before, {$after} after";

            if ($afterCents < $beforeCents) {
                $lowered[] = $line;
            } else {
                $higher[] = $line;
            }
        }

        if ($lowered !== []) {
            throw new PriceMatrixLowered($lowered);
        }

        return ['checked' => count($captured), 'higher' => $higher];
    }

    /** @return Builder<Model> */
    protected function products(): Builder
    {
        return PriceModels::model('product')::withoutGlobalScopes();
    }

    /**
     * The product's own row (null), then each buyable Variation.
     *
     * @return list<?Model>
     */
    protected function rows(Model $product): array
    {
        return [null, ...$this->catalog->variations($product)->values()->all()];
    }

    protected function label(Model $product, ?Model $variation): string
    {
        $base = ($product->sku ?? '') !== '' ? (string) $product->sku : 'Product '.$product->getKey();

        return $variation === null ? $base : "{$base} ({$this->catalog->variationLabel($variation)})";
    }
}
