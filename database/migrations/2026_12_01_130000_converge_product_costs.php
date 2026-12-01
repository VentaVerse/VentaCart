<?php

use App\Support\Costs\CostFormula;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Brings product and Variation costs to the shared cost schema. Ids stay as they are.
 *
 * products and product_variants: cost becomes cost_amount, decimal(15,4) and nullable, beside
 * three new nullable columns: cost_percentage (a share of the price), cost_additional and
 * unit_cost, which is worked out from the other three. Empty means no cost, so every stored 0
 * becomes empty: a store that never entered a cost must not report every sale as pure profit.
 *
 * A product with Variations holds no cost of its own; each Variation carries its own. Where such
 * a product held a cost, it is copied to each of its Variations that has none, then cleared on
 * the product. The report lists each product this touched.
 *
 * order_products gains unit_cost, which records what one unit cost the store from now on; older
 * lines stay empty.
 *
 * MySQL cannot roll back a schema change, so every check that could refuse the move runs before
 * the first one, and each step checks what is already done, so a run that stopped part way can
 * run again. Before and after, the costs are counted and summed per table, and every row this
 * move had no reason to touch is compared; any difference stops the move.
 */
return new class extends Migration
{
    /**
     * SQLite rebuilds a table to change a column, and drops the old one on the way. Inside a
     * transaction it cannot switch foreign keys off, so the drop would cascade into every table
     * that points at it.
     */
    public $withinTransaction = false;

    private const TABLES = ['products', 'product_variants'];

    /** The largest amount the old 12,2 column holds. */
    private const OLD_MAX = '9999999999.99';

    /** @var list<string> What the move reported, kept so a test can read it. */
    public array $notes = [];

    public function up(): void
    {
        $this->refuseUnsafeData();
        $this->reportFlags();

        $varied = $this->productsWithVariations();
        $plan = $this->copyPlan($varied);
        $touched = $this->touchedIds($plan);

        $before = $this->stats($varied, $touched);
        $this->report('before', $before);
        $orderLines = $this->orderLineTotals();

        foreach (self::TABLES as $table) {
            $this->costSchema($table);
        }
        $this->orderLineColumn();

        $this->clearZeroCosts();
        $copied = $this->moveProductCostsDown($varied);
        $this->fillUnitCosts();

        $after = $this->stats($varied, $touched);
        $this->report('after', $after);
        $this->compare($before, $after, $copied, $orderLines);
    }

    /**
     * Undoes the schema. Refuses while any row uses something the old schema cannot hold: a cost
     * share or additional cost, a cost with more than 2 decimal places or too large for it, or
     * the unit cost an order line recorded. Costs this move cleared on products with Variations
     * stay 0; the report of the move lists them.
     */
    public function down(): void
    {
        $this->refuseUnsafeRollback();

        $this->dropColumns('order_products', ['unit_cost']);
        foreach (self::TABLES as $table) {
            $this->restoreSchema($table);
        }
    }

    // Checks

    /**
     * Every reason to stop, checked before anything changes. Each one names the table, how many
     * rows are affected and the first of them.
     */
    private function refuseUnsafeData(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasColumn($table, 'cost') && Schema::hasColumn($table, 'cost_amount')) {
                throw new RuntimeException("{$table}: has both cost and cost_amount, so it is part way to a shape this move does not know. Drop the one that holds no data first.");
            }

            $column = $this->costColumn($table);
            $this->refuseIf(DB::table($table)->where($column, '<', 0), $table, 'have a cost below 0');
        }

        $this->refuseIf(
            DB::table('product_variants')->whereNotIn('product_id', DB::table('products')->select('id')),
            'product_variants',
            'belong to a product that does not exist',
        );
    }

    /** What down() would lose or could not fit, checked before it changes anything. */
    private function refuseUnsafeRollback(): void
    {
        foreach (self::TABLES as $table) {
            foreach (['cost_percentage' => 'have a cost share', 'cost_additional' => 'have an additional cost'] as $column => $problem) {
                if (Schema::hasColumn($table, $column)) {
                    $this->refuseIf(DB::table($table)->whereNotNull($column), $table, "{$problem}, which rolling back would drop");
                }
            }

            if (Schema::hasColumn($table, 'cost_amount')) {
                $this->refuseIf(
                    DB::table($table)->whereNotNull('cost_amount')->whereRaw('cost_amount <> ROUND(cost_amount, 2)'),
                    $table,
                    'have a cost with more than 2 decimal places, which the old column cannot hold',
                );
                $this->refuseIf(
                    DB::table($table)->where('cost_amount', '>', self::OLD_MAX),
                    $table,
                    'have a cost too large for the old column',
                );
            }
        }

        if (Schema::hasColumn('order_products', 'unit_cost')) {
            $this->refuseIf(
                DB::table('order_products')->whereNotNull('unit_cost'),
                'order_products',
                'have a unit cost, which rolling back would drop',
            );
        }
    }

    /**
     * Lists products whose has_variants flag disagrees with their Variation rows, and changes
     * nothing. The rows are what this move goes by; the next save of the product sets the flag.
     */
    private function reportFlags(): void
    {
        $withRows = DB::table('product_variants')->select('product_id');

        $flagged = DB::table('products')->where('has_variants', true)->whereNotIn('id', $withRows);
        $count = (clone $flagged)->count();
        if ($count > 0) {
            $this->say(sprintf('%d products are marked as having Variations but have none (first %s); they keep their own cost', $count, $this->sku((int) (clone $flagged)->orderBy('id')->value('id'))));
        }

        $unflagged = DB::table('products')->where('has_variants', false)->whereIn('id', $withRows);
        $count = (clone $unflagged)->count();
        if ($count > 0) {
            $this->say(sprintf('%d products have Variations but are not marked so (first %s); their cost moves to the Variations', $count, $this->sku((int) (clone $unflagged)->orderBy('id')->value('id'))));
        }
    }

    // Schema

    private function costSchema(string $table): void
    {
        if (Schema::hasColumn($table, 'cost') && ! Schema::hasColumn($table, 'cost_amount')) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->renameColumn('cost', 'cost_amount');
            });
        }

        if (! $this->nullable($table, 'cost_amount') || $this->decimalPlaces($table, 'cost_amount') === 2) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->decimal('cost_amount', 15, 4)->nullable()->change();
            });
        }

        $this->addColumns($table, [
            'cost_percentage' => fn (Blueprint $blueprint) => $blueprint->decimal('cost_percentage', 5, 2)->nullable()->after('cost_amount'),
            'cost_additional' => fn (Blueprint $blueprint) => $blueprint->decimal('cost_additional', 15, 4)->nullable()->after('cost_percentage'),
            'unit_cost' => fn (Blueprint $blueprint) => $blueprint->decimal('unit_cost', 15, 4)->nullable()->after('cost_additional'),
        ]);
    }

    private function restoreSchema(string $table): void
    {
        $this->dropColumns($table, ['cost_percentage', 'cost_additional', 'unit_cost']);

        if (Schema::hasColumn($table, 'cost_amount')) {
            DB::table($table)->whereNull('cost_amount')->update(['cost_amount' => 0]);
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->decimal('cost_amount', 12, 2)->default(0)->change();
            });
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->renameColumn('cost_amount', 'cost');
            });
        }
    }

    /** What one unit cost the store, recorded on each line from now on. */
    private function orderLineColumn(): void
    {
        $this->addColumns('order_products', [
            'unit_cost' => fn (Blueprint $table) => $table->decimal('unit_cost', 15, 4)->nullable()->after('total'),
        ]);
    }

    // Data

    /** Every stored 0 becomes no cost. */
    private function clearZeroCosts(): void
    {
        foreach (self::TABLES as $table) {
            $count = DB::table($table)->where('cost_amount', 0)->update(['cost_amount' => null]);
            if ($count > 0) {
                $this->say(sprintf('%s: %d costs of 0 now read as no cost', $table, $count));
            }
        }
    }

    /**
     * Ids of products that have Variation rows, whatever their flag says.
     *
     * @return list<int>
     */
    private function productsWithVariations(): array
    {
        return DB::table('product_variants')->distinct()->orderBy('product_id')->pluck('product_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Which Variations take their product's cost: those holding none, of a product with
     * Variations that holds one. Read before the schema changes, so 0 still means none.
     *
     * @param  list<int>  $varied
     * @return array<int, list<int>> product id => the ids of its Variations that take the cost
     */
    private function copyPlan(array $varied): array
    {
        $column = $this->costColumn('products');
        $variantColumn = $this->costColumn('product_variants');
        $plan = [];
        foreach (array_chunk($varied, 500) as $ids) {
            $holding = DB::table('products')->whereIn('id', $ids)->where($column, '>', 0)->pluck('id');
            foreach ($holding as $id) {
                $plan[(int) $id] = DB::table('product_variants')->where('product_id', $id)
                    ->where(fn ($q) => $q->whereNull($variantColumn)->orWhere($variantColumn, 0))
                    ->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
            }
        }

        return $plan;
    }

    /**
     * @param  array<int, list<int>>  $plan
     * @return array{products: array<int, true>, product_variants: array<int, true>}
     */
    private function touchedIds(array $plan): array
    {
        $variations = [];
        foreach ($plan as $ids) {
            foreach ($ids as $id) {
                $variations[$id] = true;
            }
        }

        return ['products' => array_fill_keys(array_keys($plan), true), 'product_variants' => $variations];
    }

    /**
     * A product with Variations holds no cost of its own: its cost goes to each of its
     * Variations that has none, and the product's cost columns are cleared. One transaction,
     * the products locked, so a save cannot land between the copy and the clear.
     *
     * @param  list<int>  $varied
     * @return array{count: int, units: int}
     */
    private function moveProductCostsDown(array $varied): array
    {
        $copied = ['count' => 0, 'units' => 0];

        foreach (array_chunk($varied, 500) as $ids) {
            DB::transaction(function () use ($ids, &$copied) {
                $products = DB::table('products')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()
                    ->get(['id', 'sku', 'cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost']);

                foreach ($products as $product) {
                    $held = $product->cost_amount !== null || $product->cost_percentage !== null
                        || $product->cost_additional !== null || $product->unit_cost !== null;
                    if (! $held) {
                        continue;
                    }

                    $taking = collect();
                    $keeping = collect();
                    if ($product->cost_amount !== null) {
                        $variations = DB::table('product_variants')->where('product_id', $product->id)->orderBy('id')->get(['id', 'sku', 'cost_amount']);
                        [$taking, $keeping] = $variations->partition(fn (object $v) => $v->cost_amount === null);
                        if ($taking->isNotEmpty()) {
                            DB::table('product_variants')->whereIn('id', $taking->pluck('id'))->update(['cost_amount' => $product->cost_amount]);
                            $copied['count'] += $taking->count();
                            $copied['units'] += $taking->count() * PriceMath::units($this->decimal($product->cost_amount));
                        }
                    }

                    DB::table('products')->where('id', $product->id)->update([
                        'cost_amount' => null, 'cost_percentage' => null, 'cost_additional' => null, 'unit_cost' => null,
                    ]);

                    $this->say(sprintf(
                        '%s: cost %s copied to %d %s%s; %d kept %s own%s',
                        filled($product->sku) ? $product->sku : 'Product '.$product->id,
                        $product->cost_amount === null ? 'none' : PriceMath::format(PriceMath::cents(PriceMath::units($this->decimal($product->cost_amount)))),
                        $taking->count(), $taking->count() === 1 ? 'Variation' : 'Variations',
                        $taking->isEmpty() ? '' : ' ('.$this->skus($taking).')',
                        $keeping->count(), $keeping->count() === 1 ? 'its' : 'their',
                        $keeping->isEmpty() ? '' : ' ('.$this->skus($keeping).')',
                    ));
                }
            });
        }

        return $copied;
    }

    /**
     * Fills the unit cost of every row that has an input and no unit cost. With an amount alone
     * the unit cost is the amount, copied decimal to decimal; any other row goes through the cost
     * formula.
     */
    private function fillUnitCosts(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->whereNull('unit_cost')->whereNotNull('cost_amount')
                ->whereNull('cost_percentage')->whereNull('cost_additional')
                ->update(['unit_cost' => DB::raw('cost_amount')]);

            DB::table($table)->whereNull('unit_cost')
                ->where(fn ($q) => $q->whereNotNull('cost_percentage')->orWhereNotNull('cost_additional'))
                ->chunkById(500, function ($rows) use ($table) {
                    foreach ($rows as $row) {
                        DB::table($table)->where('id', $row->id)->update(['unit_cost' => CostFormula::unitCost(
                            $this->decimal($row->price),
                            $row->cost_amount === null ? null : $this->decimal($row->cost_amount),
                            $row->cost_percentage === null ? null : $this->decimal($row->cost_percentage),
                            $row->cost_additional === null ? null : $this->decimal($row->cost_additional),
                        )]);
                    }
                });
        }
    }

    // Counts

    /**
     * Per table: rows with a cost and their sum in units, products with Variations still holding
     * a cost, rows whose unit cost is not their amount, and a digest of every row this move had
     * no reason to touch (id and cost at 4 places, no cost reading as 0).
     *
     * @param  list<int>  $varied
     * @param  array{products: array<int, true>, product_variants: array<int, true>}  $touched
     * @return array<string, int|string>
     */
    private function stats(array $varied, array $touched): array
    {
        $variedSet = array_fill_keys($varied, true);
        $stats = [];
        foreach (self::TABLES as $table) {
            $column = $this->costColumn($table);
            $hasUnit = Schema::hasColumn($table, 'unit_cost');
            $count = 0;
            $units = 0;
            $variedHolding = 0;
            $unitMismatch = 0;
            $hash = hash_init('sha1');

            $columns = array_values(array_filter(['id', $column, 'cost_percentage', 'cost_additional', 'unit_cost'], fn ($c) => $c === 'id' || $c === $column || Schema::hasColumn($table, $c)));
            DB::table($table)->orderBy('id')->select($columns)->chunk(2000, function ($rows) use ($table, $column, $hasUnit, $variedSet, $touched, &$count, &$units, &$variedHolding, &$unitMismatch, $hash) {
                foreach ($rows as $row) {
                    $value = $row->{$column} === null ? 0 : PriceMath::units($this->decimal($row->{$column}));
                    $varied = $table === 'products' && isset($variedSet[(int) $row->id]);
                    if ($value > 0 && ! $varied) {
                        $count++;
                        $units += $value;
                    }
                    if ($varied && $value !== 0) {
                        $variedHolding++;
                    }
                    if ($hasUnit && ($row->cost_percentage ?? null) === null && ($row->cost_additional ?? null) === null) {
                        $unit = $row->unit_cost === null ? null : PriceMath::units($this->decimal($row->unit_cost));
                        if ($unit !== ($value === 0 ? null : $value)) {
                            $unitMismatch++;
                        }
                    }
                    if (! isset($touched[$table][(int) $row->id])) {
                        hash_update($hash, $row->id.':'.PriceMath::formatUnits($value)."\n");
                    }
                }
            });

            $stats["{$table} with a cost"] = $count;
            $stats["{$table} cost sum"] = PriceMath::formatUnits($units);
            $stats["{$table} digest"] = substr(hash_final($hash), 0, 12);
            if ($table === 'products') {
                $stats['products with Variations holding a cost'] = $variedHolding;
            }
            if ($hasUnit) {
                $stats["{$table} unit cost not the amount"] = $unitMismatch;
            }
        }

        return $stats;
    }

    /** @return array{count: int, total: string} */
    private function orderLineTotals(): array
    {
        $cents = 0;
        $count = 0;
        DB::table('order_products')->orderBy('id')->select(['id', 'total'])->chunk(2000, function ($rows) use (&$cents, &$count) {
            foreach ($rows as $row) {
                $count++;
                $cents += PriceMath::cents(PriceMath::units($this->decimal($row->total ?? 0)));
            }
        });

        return ['count' => $count, 'total' => PriceMath::format($cents)];
    }

    /**
     * Every count, sum and digest must add up: products without Variations keep exactly their
     * costs, Variations gain exactly what was copied, products with Variations hold none, every
     * unit cost of an amount alone is that amount, and order lines are untouched.
     *
     * @param  array{count: int, units: int}  $copied
     * @param  array{count: int, total: string}  $orderLines
     */
    private function compare(array $before, array $after, array $copied, array $orderLines): void
    {
        $expected = $before;
        $expected['product_variants with a cost'] = $before['product_variants with a cost'] + $copied['count'];
        $expected['product_variants cost sum'] = PriceMath::formatUnits(PriceMath::units($before['product_variants cost sum']) + $copied['units']);
        $expected['products with Variations holding a cost'] = 0;
        $expected['products unit cost not the amount'] = 0;
        $expected['product_variants unit cost not the amount'] = 0;

        $problems = [];
        foreach ($expected as $label => $value) {
            if (($after[$label] ?? null) !== $value) {
                $problems[] = sprintf('%s: %s expected, %s after', $label, $value, $after[$label] ?? 'missing');
            }
        }

        $lines = $this->orderLineTotals();
        if ($lines !== $orderLines) {
            $problems[] = sprintf('order_products: %d lines totalling %s before, %d totalling %s after', $orderLines['count'], $orderLines['total'], $lines['count'], $lines['total']);
        }

        if ($problems !== []) {
            throw new RuntimeException('The cost move does not add up: '.implode('; ', $problems));
        }

        $this->say(sprintf('costs match: %d Variations took their product\'s cost; order lines unchanged (%d)', $copied['count'], $lines['count']));
    }

    private function report(string $when, array $stats): void
    {
        foreach ($stats as $label => $value) {
            $this->say(sprintf('%s: %s %s', $when, $label, $value));
        }
    }

    // Helpers

    private function costColumn(string $table): string
    {
        return Schema::hasColumn($table, 'cost_amount') ? 'cost_amount' : 'cost';
    }

    /** A stored amount as a plain decimal string, whatever form the driver returns it in. */
    private function decimal(mixed $value): string
    {
        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        }

        if (is_int($value)) {
            return (string) $value;
        }

        $text = $value === null || $value === '' ? '0' : (string) $value;

        // SQLite can hand a decimal back as text with more places than it holds; 4 is the most.
        if (preg_match('/^(-?\d+)\.(\d{5,})$/', $text, $m) === 1) {
            return rtrim(rtrim(number_format((float) $text, 4, '.', ''), '0'), '.');
        }

        return $text;
    }

    private function sku(int $productId): string
    {
        $sku = DB::table('products')->where('id', $productId)->value('sku');

        return filled($sku) ? (string) $sku : 'Product '.$productId;
    }

    private function skus($variations): string
    {
        return $variations->map(fn (object $v) => filled($v->sku) ? (string) $v->sku : 'Variation '.$v->id)->implode(', ');
    }

    /**
     * Stops the migration when the query finds rows, naming the table, the count and the first
     * id.
     */
    private function refuseIf($query, string $table, string $problem): void
    {
        $count = (clone $query)->count();
        if ($count === 0) {
            return;
        }

        $first = (clone $query)->orderBy('id')->value('id');

        throw new RuntimeException(sprintf('%s: %d rows %s (first id %s).', $table, $count, $problem, $first));
    }

    /** @param  array<string, Closure(Blueprint): mixed>  $columns */
    private function addColumns(string $table, array $columns): void
    {
        $missing = array_filter($columns, fn (string $column) => ! Schema::hasColumn($table, $column), ARRAY_FILTER_USE_KEY);
        if ($missing === []) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($missing) {
            foreach ($missing as $add) {
                $add($blueprint);
            }
        });
    }

    /** @param  list<string>  $columns */
    private function dropColumns(string $table, array $columns): void
    {
        $present = array_values(array_filter($columns, fn (string $column) => Schema::hasColumn($table, $column)));
        if ($present === []) {
            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($present) {
            $blueprint->dropColumn($present);
        });
    }

    /** The declared scale of a decimal column, or null where the database does not keep one. */
    private function decimalPlaces(string $table, string $column): ?int
    {
        foreach (Schema::getColumns($table) as $info) {
            if ($info['name'] === $column && preg_match('/\(\s*\d+\s*,\s*(\d+)\s*\)/', (string) $info['type'], $match)) {
                return (int) $match[1];
            }
        }

        return null;
    }

    private function nullable(string $table, string $column): bool
    {
        foreach (Schema::getColumns($table) as $info) {
            if ($info['name'] === $column) {
                return (bool) $info['nullable'];
            }
        }

        return false;
    }

    /**
     * A line for the merchant, on the console and in the log so it outlives the terminal.
     * Silent in tests, which read $notes instead.
     */
    private function say(string $line): void
    {
        if ($this->notes === [] && ! app()->runningUnitTests() && app()->runningInConsole()) {
            fwrite(STDOUT, PHP_EOL);
        }

        $this->notes[] = $line;

        if (app()->runningUnitTests()) {
            return;
        }

        Log::info('Converging product costs: '.$line);
        if (app()->runningInConsole()) {
            fwrite(STDOUT, '  '.$line.PHP_EOL);
        }
    }
};
