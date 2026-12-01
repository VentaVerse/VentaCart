<?php

namespace App\Support\Pricing\Console;

use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\PriceMath;
use App\Support\Pricing\PriceModels;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Reads the pricing tables for states the writers never produce, and changes nothing. */
class CheckPricingCommand extends Command
{
    protected $signature = 'pricing:check';

    protected $description = 'Report pricing data that breaks the rules the writers keep';

    public function handle(): int
    {
        $problems = [
            ...$this->defaults(),
            ...$this->duplicateKeys(),
            ...$this->overlappingSpecials(),
            ...$this->foreignVariations(),
            ...$this->missingGroups(),
            ...$this->openEndedSpecials(),
            ...$this->zeroPrices(),
        ];

        foreach ($problems as $problem) {
            $this->line($problem);
        }

        if ($problems === []) {
            $this->info('Pricing check passed.');

            return self::SUCCESS;
        }

        return self::FAILURE;
    }

    /** @return list<string> */
    protected function defaults(): array
    {
        $count = PriceModels::model('customer_group')::withoutGlobalScopes()->where('is_default', true)->count();

        return match (true) {
            $count === 0 => ['No customer group is the default.'],
            $count > 1 => ["{$count} customer groups are marked default."],
            default => [],
        };
    }

    /** @return list<string> */
    protected function duplicateKeys(): array
    {
        $keys = PriceModels::model('product_discount')::withoutGlobalScopes()
            ->select('product_id', 'variation_id', 'customer_group_id', 'min_quantity', DB::raw('COUNT(*) as rows_in_key'))
            ->groupBy('product_id', 'variation_id', 'customer_group_id', 'min_quantity')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        $perProduct = [];
        foreach ($keys as $key) {
            $perProduct[$key->product_id] = ($perProduct[$key->product_id] ?? 0) + (int) $key->rows_in_key;
        }

        $lines = [];
        foreach ($perProduct as $productId => $n) {
            $lines[] = "{$this->label($productId)} has {$n} discounts with the same Variation, group and minimum quantity.";
        }

        return $lines;
    }

    /**
     * Specials that share a product, a Variation and a group with another special and run in
     * an overlapping window. NULL matches NULL on both columns, and an open side of a window
     * overlaps everything on that side. The windows compare as the stored strings, as the
     * running scope does.
     *
     * @return list<string>
     */
    protected function overlappingSpecials(): array
    {
        $model = PriceModels::model('product_special');
        $table = (new $model)->getTable();
        $sameOrBothNull = fn (string $column) => fn ($query) => $query
            ->whereColumn("a.{$column}", "b.{$column}")
            ->orWhere(fn ($null) => $null->whereNull("a.{$column}")->whereNull("b.{$column}"));
        $startsBy = fn (string $first, string $second) => fn ($query) => $query
            ->whereNull("{$first}.starts_at")
            ->orWhereNull("{$second}.ends_at")
            ->orWhereColumn("{$first}.starts_at", '<=', "{$second}.ends_at");

        $pairs = (new $model)->getConnection()->table("{$table} as a")
            ->join("{$table} as b", fn ($join) => $join
                ->on('a.product_id', '=', 'b.product_id')
                ->on('a.id', '<', 'b.id'))
            ->where($sameOrBothNull('variation_id'))
            ->where($sameOrBothNull('customer_group_id'))
            ->where($startsBy('a', 'b'))
            ->where($startsBy('b', 'a'))
            ->get(['a.product_id', 'a.id as first_id', 'b.id as second_id']);

        $perProduct = [];
        foreach ($pairs as $pair) {
            $perProduct[(int) $pair->product_id][(int) $pair->first_id] = true;
            $perProduct[(int) $pair->product_id][(int) $pair->second_id] = true;
        }
        ksort($perProduct);

        $lines = [];
        foreach ($perProduct as $productId => $ids) {
            $lines[] = "{$this->label($productId)} has ".count($ids).' specials with the same Variation and group in overlapping windows.';
        }

        return $lines;
    }

    /**
     * Rules naming a customer group that does not exist, which only a write past the
     * restricting key leaves behind: such a row prices for nobody.
     *
     * @return list<string>
     */
    protected function missingGroups(): array
    {
        $groups = (new (PriceModels::model('customer_group')))->getTable();
        $ids = [];

        foreach (['product_special', 'product_discount'] as $key) {
            $model = PriceModels::model($key);
            $table = (new $model)->getTable();
            $found = $model::withoutGlobalScopes()
                ->whereNotNull("{$table}.customer_group_id")
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from($groups)
                    ->whereColumn("{$groups}.id", "{$table}.customer_group_id"))
                ->pluck("{$table}.product_id");
            foreach ($found as $id) {
                $ids[(int) $id] = true;
            }
        }

        ksort($ids);

        return array_map(
            fn (int $id): string => "{$this->label($id)} has a special or discount for a customer group that does not exist.",
            array_keys($ids),
        );
    }

    /** @return list<string> */
    protected function foreignVariations(): array
    {
        $variations = (new (PriceModels::model('variation')))->getTable();
        $ids = [];

        foreach (['product_special', 'product_discount'] as $key) {
            $model = PriceModels::model($key);
            $table = (new $model)->getTable();
            $found = $model::withoutGlobalScopes()
                ->join($variations, "{$variations}.id", '=', "{$table}.variation_id")
                ->whereColumn("{$variations}.product_id", '!=', "{$table}.product_id")
                ->pluck("{$table}.product_id");
            foreach ($found as $id) {
                $ids[(int) $id] = true;
            }
        }

        ksort($ids);

        return array_map(
            fn (int $id): string => "{$this->label($id)} has a special or discount for a Variation of another product.",
            array_keys($ids),
        );
    }

    /** @return list<string> */
    protected function openEndedSpecials(): array
    {
        if (! PriceModels::specialEndRequired()) {
            return [];
        }

        $ids = PriceModels::model('product_special')::withoutGlobalScopes()
            ->whereNull('ends_at')->distinct()->orderBy('product_id')->pluck('product_id');

        return $ids->map(fn ($id): string => "{$this->label((int) $id)} has a special with no end date.")->all();
    }

    /**
     * Rows priced 0 while a price of 0 means no price yet, read through the app's catalog.
     *
     * @return list<string>
     */
    protected function zeroPrices(): array
    {
        if (PriceModels::allowZeroPrice()) {
            return [];
        }

        $catalog = app(PricedCatalog::class);
        $isZero = fn (string $price): bool => PriceMath::cents(PriceMath::units($price)) === 0;
        $products = 0;
        $variations = 0;

        PriceModels::model('product')::withoutGlobalScopes()->chunkById(200, function ($chunk) use ($catalog, $isZero, &$products, &$variations): void {
            foreach ($chunk as $product) {
                $offered = $catalog->variations($product);
                if ($offered->isEmpty() && $isZero($catalog->productPrice($product))) {
                    $products++;
                }
                foreach ($offered as $variation) {
                    if ($isZero($catalog->regularPrice($product, $variation))) {
                        $variations++;
                    }
                }
            }
        });

        if ($products + $variations === 0) {
            return [];
        }

        return ["{$products} products and {$variations} Variations are priced 0 and sell only once priced."];
    }

    protected function label(int $productId): string
    {
        $sku = PriceModels::model('product')::withoutGlobalScopes()->whereKey($productId)->value('sku');

        return $sku ?? "Product {$productId}";
    }
}
