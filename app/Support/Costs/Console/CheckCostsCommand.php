<?php

namespace App\Support\Costs\Console;

use App\Support\Costs\ProductCost;
use App\Support\Pricing\PriceModels;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Lists every product and Variation whose stored unit cost is not what its inputs and price
 * give, and every product with Variations that still holds a cost of its own. Code that writes
 * around the models (a bulk import, a query-builder write) leaves such rows; --fix recomputes
 * them.
 */
class CheckCostsCommand extends Command
{
    protected $signature = 'costs:check {--fix : Recompute the rows that differ}';

    protected $description = 'Check that every stored unit cost matches its cost inputs and price';

    public function handle(ProductCost $costs): int
    {
        $class = PriceModels::model('product');
        $found = 0;
        $fixed = 0;

        $class::query()->withoutGlobalScopes()->orderBy((new $class)->getKeyName())
            ->chunkById(200, function ($products) use ($costs, &$found, &$fixed): void {
                foreach ($products as $product) {
                    $differences = $costs->differences($product);
                    foreach ($differences as ['model' => $model, 'changes' => $changes]) {
                        $found++;
                        $this->line(sprintf('%s: %s', $this->label($model, $product), $this->describe($model, $changes)));
                    }
                    if ($differences !== [] && $this->option('fix')) {
                        $fixed += $costs->refresh($product);
                    }
                }
            });

        if ($found === 0) {
            $this->info('Every unit cost matches its inputs.');

            return self::SUCCESS;
        }

        if ($this->option('fix')) {
            $this->info("{$fixed} rows recomputed.");

            return self::SUCCESS;
        }

        $this->warn("{$found} rows differ. Run with --fix to recompute them.");

        return self::FAILURE;
    }

    private function label(Model $model, Model $product): string
    {
        $sku = trim((string) $model->getAttribute('sku'));
        $name = $sku !== '' ? $sku : ($model === $product ? 'Product ' : 'Variation ').$model->getKey();

        return $model === $product ? $name : $name.' (Variation of '.(trim((string) $product->getAttribute('sku')) ?: 'product '.$product->getKey()).')';
    }

    /** @param  array<string, ?string>  $changes */
    private function describe(Model $model, array $changes): string
    {
        $parts = [];
        foreach ($changes as $column => $value) {
            $stored = $model->getAttribute($column);
            $parts[] = sprintf('%s is %s, should be %s', $column, $stored === null ? 'empty' : (string) $stored, $value ?? 'empty');
        }

        return implode('; ', $parts);
    }
}
