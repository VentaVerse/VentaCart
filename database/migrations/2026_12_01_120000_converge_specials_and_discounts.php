<?php

use App\Support\Pricing\PriceMath;
use App\Support\Pricing\PriceMatrix;
use App\Support\Pricing\PriceMatrixLowered;
use App\Support\Pricing\PricingRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Brings specials and quantity discounts to the shared pricing schema. Ids stay as they are.
 *
 * Specials: date_start and date_end become starts_at and ends_at, and the end may be empty (a
 * setting decides whether the admin asks for one). A special gains customer_group_id and
 * variation_id; every existing special keeps both empty, which means every group and every
 * Variation, so it applies exactly as before.
 *
 * Discounts: quantity becomes min_quantity, and a discount gains variation_id, empty for every
 * existing row. Deleting a customer group that a discount names is now refused instead of
 * taking the discount with it, because a vanished discount silently raises that group's price.
 *
 * Both tables gain created_by and created_by_name, and value keeps 4 decimal places.
 * order_products gains regular_price, price_source and price_rule_id, which record the rule a
 * line was priced by from now on; older lines stay empty.
 *
 * MySQL cannot roll back a schema change, so every check that could refuse the move runs before
 * the first one, and each step checks what is already done, so a run that stopped part way can
 * run again. Before and after, every row is compared field by field, and every product and
 * buyable Variation is priced for each customer group (and none) at quantity 1 and at each
 * discount's minimum quantity: by a frozen copy of the old rule before, by the shared resolver
 * after. The old rule rounded floats, so a percent that lands on exactly half a centavo could
 * round down; the shared rule rounds it half up, the way most stores do. Such a price may rise
 * by that one centavo, and each one is listed in the report. Any other difference stops the
 * move.
 */
return new class extends Migration
{
    /**
     * SQLite rebuilds a table to change a column, and drops the old one on the way. Inside a
     * transaction it cannot switch foreign keys off, so the drop would cascade into every
     * table that points at it.
     */
    public $withinTransaction = false;

    /** @var list<string> What the move reported, kept so a test can read it. */
    public array $notes = [];

    public function up(): void
    {
        $this->refuseUnsafeData();
        $this->reportRules();

        $before = $this->digests();
        $this->report('before', $before);
        $at = now();
        [$matrix, $captured] = $this->captureMatrix($at);

        $this->specialsSchema();
        $this->discountsSchema();
        $this->orderLineColumns();

        $after = $this->digests();
        $this->report('after', $after);
        $this->compare($before, $after);

        if ($matrix !== null) {
            $this->comparePrices($matrix, $captured, $at);
        }
    }

    /**
     * Undoes the schema. Refuses while any row uses something the old schema cannot hold: a
     * special for one group or Variation, a discount for one Variation, a value with more than
     * 2 decimal places, a special with no end, who wrote a row, or the rule an order line was
     * priced by.
     */
    public function down(): void
    {
        $this->refuseUnsafeRollback();

        $this->dropColumns('order_products', ['regular_price', 'price_source', 'price_rule_id']);
        $this->restoreDiscounts();
        $this->restoreSpecials();
    }

    // Checks

    /**
     * Every reason to stop, checked before anything changes. Each one names the table, how
     * many rows are affected and the first of them.
     */
    private function refuseUnsafeData(): void
    {
        foreach ([['product_specials', 'date_start', 'starts_at'], ['product_specials', 'date_end', 'ends_at'], ['product_discounts', 'quantity', 'min_quantity']] as [$table, $old, $new]) {
            if (Schema::hasColumn($table, $old) && Schema::hasColumn($table, $new)) {
                throw new RuntimeException("{$table}: has both {$old} and {$new}, so it is part way to a shape this move does not know. Drop the one that holds no data first.");
            }
        }

        foreach (['product_specials', 'product_discounts'] as $table) {
            $this->refuseIf(
                DB::table($table)->whereNotIn('product_id', DB::table('products')->select('id')),
                $table,
                'name a product that does not exist',
            );
            if (Schema::hasColumn($table, 'customer_group_id')) {
                $this->refuseIf(
                    DB::table($table)->whereNotNull('customer_group_id')
                        ->whereNotIn('customer_group_id', DB::table('customer_groups')->select('id')),
                    $table,
                    'name a customer group that does not exist',
                );
            }
            if (Schema::hasColumn($table, 'variation_id')) {
                $this->refuseIf(
                    DB::table($table)->whereNotNull('variation_id')
                        ->whereNotIn('variation_id', DB::table('product_variants')->select('id')),
                    $table,
                    'name a Variation that does not exist',
                );
            }
        }
    }

    /** What down() would lose or could not fit, checked before it changes anything. */
    private function refuseUnsafeRollback(): void
    {
        foreach (['product_specials', 'product_discounts'] as $table) {
            foreach (['variation_id' => 'are for one Variation', 'created_by' => 'record who wrote them', 'created_by_name' => 'record who wrote them'] as $column => $problem) {
                if (Schema::hasColumn($table, $column)) {
                    $this->refuseIf(DB::table($table)->whereNotNull($column), $table, "{$problem}, which rolling back would drop");
                }
            }
            $this->refuseIf(
                DB::table($table)->whereRaw('value <> ROUND(value, 2)'),
                $table,
                'have a value with more than 2 decimal places, which the old column cannot hold',
            );
        }

        if (Schema::hasColumn('product_specials', 'customer_group_id')) {
            $this->refuseIf(
                DB::table('product_specials')->whereNotNull('customer_group_id'),
                'product_specials',
                'are for one customer group, which rolling back would widen to every group',
            );
        }
        if (Schema::hasColumn('product_specials', 'ends_at')) {
            $this->refuseIf(
                DB::table('product_specials')->whereNull('ends_at'),
                'product_specials',
                'have no end, which the old schema requires',
            );
        }

        foreach (['regular_price', 'price_source', 'price_rule_id'] as $column) {
            if (Schema::hasColumn('order_products', $column)) {
                $this->refuseIf(
                    DB::table('order_products')->whereNotNull($column),
                    'order_products',
                    "have a {$column}, which rolling back would drop",
                );
            }
        }
    }

    /**
     * Lists what a merchant should look at, and changes nothing: specials of one product that
     * run in overlapping windows (the lowest still wins), and discounts that share a product,
     * group and minimum quantity. The next save of such a product asks for them to be fixed.
     */
    private function reportRules(): void
    {
        $start = $this->either('product_specials', 'starts_at', 'date_start');
        $end = $this->either('product_specials', 'ends_at', 'date_end');
        $group = Schema::hasColumn('product_specials', 'customer_group_id');
        $variation = Schema::hasColumn('product_specials', 'variation_id');
        $rules = new PricingRules;

        $products = DB::table('product_specials')->select('product_id')->groupBy('product_id')
            ->havingRaw('COUNT(*) > 1')->orderBy('product_id')->pluck('product_id');
        foreach ($products as $productId) {
            $rows = DB::table('product_specials')->where('product_id', $productId)->orderBy('id')->get()
                ->map(fn (object $row): array => [
                    'id' => (int) $row->id,
                    'variation_id' => $variation ? $row->variation_id : null,
                    'customer_group_id' => $group ? $row->customer_group_id : null,
                    'starts_at' => $row->{$start},
                    'ends_at' => $row->{$end},
                ])->all();
            $overlapping = array_map(
                fn (string $key): int => $rows[(int) explode('.', $key)[1]]['id'],
                array_keys($rules->specialOverlaps($rows)),
            );
            if ($overlapping !== []) {
                $this->say(sprintf('%s has specials in overlapping windows (ids %s); the lowest price still wins', $this->sku((int) $productId), implode(', ', $overlapping)));
            }
        }

        $quantity = $this->either('product_discounts', 'min_quantity', 'quantity');
        $keys = DB::table('product_discounts')
            ->select('product_id', 'customer_group_id', $quantity, DB::raw('COUNT(*) as total'), DB::raw('MIN(id) as first_id'))
            ->groupBy('product_id', 'customer_group_id', $quantity)
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('product_id')
            ->get();
        foreach ($keys as $key) {
            $this->say(sprintf(
                '%s has %d discounts for %s from quantity %d (first id %d); the lowest price still wins',
                $this->sku((int) $key->product_id), $key->total,
                $key->customer_group_id === null ? 'every group' : 'group '.$key->customer_group_id,
                $key->{$quantity}, $key->first_id,
            ));
        }
    }

    // Specials

    private function specialsSchema(): void
    {
        $this->rename('product_specials', 'date_start', 'starts_at');
        $this->rename('product_specials', 'date_end', 'ends_at');

        if (! $this->nullable('product_specials', 'ends_at') || $this->needsWidening('product_specials')) {
            Schema::table('product_specials', function (Blueprint $table) {
                $table->dateTime('ends_at')->nullable()->change();
                $table->decimal('value', 15, 4)->change();
            });
        }

        $this->addColumns('product_specials', [
            'variation_id' => fn (Blueprint $table) => $table->unsignedBigInteger('variation_id')->nullable()->after('product_id'),
            'customer_group_id' => fn (Blueprint $table) => $table->unsignedBigInteger('customer_group_id')->nullable()->after('variation_id'),
            'created_by' => fn (Blueprint $table) => $table->unsignedBigInteger('created_by')->nullable(),
            'created_by_name' => fn (Blueprint $table) => $table->string('created_by_name')->nullable(),
        ]);
        $this->foreignKeys('product_specials');

        // The new indexes go in first: MySQL needs one that starts with product_id for its
        // foreign key while the old one is dropped.
        $this->addIndex('product_specials', ['product_id', 'variation_id', 'starts_at', 'ends_at'], 'product_specials_lookup_index');
        $this->addIndex('product_specials', ['ends_at'], 'product_specials_ends_at_index');
        $this->addIndex('product_specials', ['product_id', 'variation_id', 'customer_group_id'], 'product_specials_group_index');
        $this->dropIndex('product_specials', 'ps_product_dates_index');
    }

    private function restoreSpecials(): void
    {
        $this->rename('product_specials', 'starts_at', 'date_start');
        $this->rename('product_specials', 'ends_at', 'date_end');

        $this->addIndex('product_specials', ['product_id', 'date_start', 'date_end'], 'ps_product_dates_index');
        foreach (['product_specials_lookup_index', 'product_specials_ends_at_index', 'product_specials_group_index'] as $index) {
            $this->dropIndex('product_specials', $index);
        }

        $this->dropForeignKeys('product_specials', ['variation_id', 'customer_group_id', 'created_by']);
        $this->dropColumns('product_specials', ['variation_id', 'customer_group_id', 'created_by', 'created_by_name']);

        if ($this->nullable('product_specials', 'date_end')) {
            Schema::table('product_specials', function (Blueprint $table) {
                $table->dateTime('date_end')->nullable(false)->change();
                $table->decimal('value', 15, 2)->change();
            });
        }
    }

    // Discounts

    private function discountsSchema(): void
    {
        $this->rename('product_discounts', 'quantity', 'min_quantity');

        if ($this->needsWidening('product_discounts')) {
            Schema::table('product_discounts', function (Blueprint $table) {
                $table->decimal('value', 15, 4)->change();
            });
        }

        $this->addColumns('product_discounts', [
            'variation_id' => fn (Blueprint $table) => $table->unsignedBigInteger('variation_id')->nullable()->after('product_id'),
            'created_by' => fn (Blueprint $table) => $table->unsignedBigInteger('created_by')->nullable(),
            'created_by_name' => fn (Blueprint $table) => $table->string('created_by_name')->nullable(),
        ]);
        $this->foreignKeys('product_discounts');

        $this->addIndex('product_discounts', ['product_id', 'variation_id', 'customer_group_id', 'min_quantity'], 'product_discounts_lookup_index');
        $this->dropIndex('product_discounts', 'pd_product_group_quantity_index');
    }

    private function restoreDiscounts(): void
    {
        $this->rename('product_discounts', 'min_quantity', 'quantity');

        $this->addIndex('product_discounts', ['product_id', 'customer_group_id', 'quantity'], 'pd_product_group_quantity_index');
        $this->dropIndex('product_discounts', 'product_discounts_lookup_index');

        $this->dropForeignKeys('product_discounts', ['variation_id', 'created_by']);
        $this->dropColumns('product_discounts', ['variation_id', 'created_by', 'created_by_name']);

        $key = $this->foreignKey('product_discounts', 'customer_group_id');
        if ($key !== null && $key['on_delete'] !== 'cascade') {
            Schema::table('product_discounts', function (Blueprint $table) {
                $table->dropForeign(['customer_group_id']);
            });
            Schema::table('product_discounts', function (Blueprint $table) {
                $table->foreign('customer_group_id')->references('id')->on('customer_groups')->cascadeOnDelete();
            });
        }

        if ($this->decimalPlaces('product_discounts', 'value') === 4) {
            Schema::table('product_discounts', function (Blueprint $table) {
                $table->decimal('value', 15, 2)->change();
            });
        }
    }

    /**
     * The keys of a rule table: a removed Variation takes its own rows with it, a customer group
     * that a row names cannot be deleted, and a removed user leaves the name behind.
     */
    private function foreignKeys(string $table): void
    {
        if ($this->foreignKey($table, 'variation_id') === null) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('variation_id')->references('id')->on('product_variants')->cascadeOnDelete();
            });
        }

        $group = $this->foreignKey($table, 'customer_group_id');
        if ($group !== null && $group['on_delete'] !== 'restrict') {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropForeign(['customer_group_id']);
            });
            $group = null;
        }
        if ($group === null) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('customer_group_id')->references('id')->on('customer_groups')->restrictOnDelete();
            });
        }

        if ($this->foreignKey($table, 'created_by') === null) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    // Order lines

    /** The rule a line was priced by. No foreign key: rule rows are replaced as whole lists. */
    private function orderLineColumns(): void
    {
        $this->addColumns('order_products', [
            'regular_price' => fn (Blueprint $table) => $table->decimal('regular_price', 12, 2)->nullable()->after('price'),
            'price_source' => fn (Blueprint $table) => $table->string('price_source', 16)->nullable()->after('regular_price'),
            'price_rule_id' => fn (Blueprint $table) => $table->unsignedBigInteger('price_rule_id')->nullable()->after('price_source'),
        ]);
    }

    // Rows and prices

    /**
     * Each rule row as one line (id, product, group, quantity, type, value at 2 places, start,
     * end), digested per table in id order, with the counts.
     *
     * @return array<string, int|string>
     */
    private function digests(): array
    {
        $start = $this->either('product_specials', 'starts_at', 'date_start');
        $end = $this->either('product_specials', 'ends_at', 'date_end');
        $quantity = $this->either('product_discounts', 'min_quantity', 'quantity');
        $specialGroup = Schema::hasColumn('product_specials', 'customer_group_id');

        $specials = $this->digest('product_specials', fn (object $row): array => [
            $row->id, $row->product_id, $specialGroup ? $row->customer_group_id : null, null,
            $row->price_type, $this->twoPlaces($row->value), $this->moment($row->{$start}), $this->moment($row->{$end}),
        ]);
        $discounts = $this->digest('product_discounts', fn (object $row): array => [
            $row->id, $row->product_id, $row->customer_group_id, $row->{$quantity},
            $row->price_type, $this->twoPlaces($row->value), null, null,
        ]);

        return [
            'product_specials' => DB::table('product_specials')->count(),
            'specials digest' => $specials,
            'product_discounts' => DB::table('product_discounts')->count(),
            'discounts digest' => $discounts,
            'order_products' => DB::table('order_products')->count(),
            'order_products total' => $this->twoPlaces(DB::table('order_products')->sum('total')),
        ];
    }

    /** @param  Closure(object): array<int, mixed>  $line */
    private function digest(string $table, Closure $line): string
    {
        $hash = hash_init('sha1');
        DB::table($table)->orderBy('id')->chunk(2000, function ($rows) use ($hash, $line) {
            foreach ($rows as $row) {
                hash_update($hash, json_encode(array_map(
                    fn ($value) => $value === null ? null : (string) $value,
                    $line($row),
                ))."\n");
            }
        });

        return substr(hash_final($hash), 0, 12);
    }

    /**
     * The prices before the move, by a frozen copy of the old rule. Each one is also priced by
     * the shared rule's exact money math over the same rows, before anything changes. The old
     * rule rounded floats, so a percent landing on exactly half a centavo could come out one
     * centavo below the exact price. That price is kept at the exact value, so the check after
     * the move expects it, and it is listed in the report. Any other difference stops the move
     * here, while the schema is still as it was. Skipped, with a note, when a rule row is
     * already for one group or Variation: the old rule never knew those, so it no longer
     * describes the store's prices.
     *
     * @return array{0: ?PriceMatrix, 1: list<array<string, mixed>>}
     */
    private function captureMatrix(DateTimeInterface $at): array
    {
        $narrowed = (Schema::hasColumn('product_specials', 'customer_group_id') && DB::table('product_specials')->whereNotNull('customer_group_id')->exists())
            || (Schema::hasColumn('product_specials', 'variation_id') && DB::table('product_specials')->whereNotNull('variation_id')->exists())
            || (Schema::hasColumn('product_discounts', 'variation_id') && DB::table('product_discounts')->whereNotNull('variation_id')->exists());
        if ($narrowed) {
            $this->say('some specials or discounts are already for one group or Variation; the price check is skipped');

            return [null, []];
        }

        $start = $this->either('product_specials', 'starts_at', 'date_start');
        $end = $this->either('product_specials', 'ends_at', 'date_end');
        $quantity = $this->either('product_discounts', 'min_quantity', 'quantity');
        $specials = DB::table('product_specials')->orderBy('id')->get()->groupBy('product_id');
        $discounts = DB::table('product_discounts')->orderBy('id')->get()->groupBy('product_id');
        $now = Carbon\Carbon::instance($at)->setTimezone((string) config('app.timezone', 'UTC'))->format('Y-m-d H:i:s');

        $changed = [];
        $rounded = [];
        $before = function (Model $product, ?Model $variation, ?int $groupId, int $qty) use ($specials, $discounts, $start, $end, $quantity, $now, &$changed, &$rounded): string {
            $regular = $variation === null ? $product->price : $variation->price;
            $running = $specials->get($product->getKey(), collect())->filter(fn (object $row) => ($row->{$start} === null || substr((string) $row->{$start}, 0, 19) <= $now)
                && ($row->{$end} === null || substr((string) $row->{$end}, 0, 19) >= $now));
            $rows = $discounts->get($product->getKey(), collect());

            $old = $this->oldPrice((float) $product->price, (float) $regular, $qty, $groupId, $running, $rows, $quantity);
            $exact = $this->exactPrice((string) $product->price, (string) $regular, $qty, $groupId, $running, $rows, $quantity);
            if ($old === $exact) {
                return $old;
            }

            $sku = filled($product->sku) ? (string) $product->sku : 'Product '.$product->getKey();
            $line = sprintf('%s%s, group %s, quantity %d: %s before, %s after', $sku,
                $variation === null ? '' : ' (Variation '.$variation->getKey().')',
                $groupId === null ? 'none' : $groupId, $qty, $old, $exact);

            if ($this->roundedUpByOneCentavo($old, $exact)) {
                $rounded[] = $line;

                return $exact;
            }

            $changed[] = $line;

            return $old;
        };
        $quantities = fn (Model $product): array => $discounts->get($product->getKey(), collect())
            ->map(fn (object $row): int => (int) $row->{$quantity})
            ->filter(fn (int $q): bool => $q > 1)->unique()->sort()->values()->all();

        $matrix = app(PriceMatrix::class);
        $groups = DB::table('customer_groups')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $captured = $matrix->capture($before, $groups, $quantities);

        if ($changed !== []) {
            throw new RuntimeException(sprintf(
                'Prices would change by the exact money math, so nothing was moved: %d prices differ: %s',
                count($changed),
                implode('; ', array_slice($changed, 0, 20)),
            ));
        }

        if ($rounded !== []) {
            $this->say(sprintf('%d prices rise by one centavo, a half centavo now rounded up:', count($rounded)));
            foreach ($rounded as $line) {
                $this->say('  '.$line);
            }
        }

        return [$matrix, $captured];
    }

    /**
     * Whether the exact price is the old one plus exactly one centavo: a half centavo the old
     * float rounding took down and the exact rule rounds up. Nothing else qualifies, so a price
     * that would fall, or rise by more, still stops the move.
     */
    public function roundedUpByOneCentavo(string $old, string $exact): bool
    {
        return PriceMath::cents(PriceMath::units($exact)) - PriceMath::cents(PriceMath::units($old)) === 1;
    }

    /**
     * The old rule, frozen: the lowest of the regular price, every running special, and the
     * lowest discount for the buyer's group (or every group) whose quantity is reached, in
     * floats rounded to 2 places. A fixed value keeps the Variation's difference from the
     * product's price; a percent comes off the Variation's own price. A special wins a tie.
     */
    private function oldPrice(float $productPrice, float $regularPrice, int $qty, ?int $groupId, $specials, $discounts, string $quantity): string
    {
        $apply = function (object $row) use ($productPrice, $regularPrice): float {
            $value = (float) $row->value;
            $price = $row->price_type === 'percent'
                ? $regularPrice * (1 - $value / 100)
                : $value + ($regularPrice - $productPrice);

            return max(0.0, round($price, 2));
        };

        $regular = round($regularPrice, 2);
        $specialPrice = null;
        foreach ($specials as $row) {
            $candidate = $apply($row);
            if ($specialPrice === null || $candidate < $specialPrice) {
                $specialPrice = $candidate;
            }
        }

        $discountPrice = null;
        foreach ($discounts as $row) {
            $applies = $row->customer_group_id === null || ($groupId !== null && (int) $row->customer_group_id === $groupId);
            if (! $applies || (int) $row->{$quantity} > $qty) {
                continue;
            }
            $candidate = $apply($row);
            if ($discountPrice === null || $candidate < $discountPrice) {
                $discountPrice = $candidate;
            }
        }

        $price = $regular;
        if ($specialPrice !== null && $specialPrice < $regular && ($discountPrice === null || $specialPrice <= $discountPrice)) {
            $price = $specialPrice;
        } elseif ($discountPrice !== null && $discountPrice < $regular) {
            $price = $discountPrice;
        }

        return number_format($price, 2, '.', '');
    }

    /**
     * The same rows priced by the shared rule: exact integer money, rounded once half away from
     * zero. Every row here is for every group and every Variation, so a fixed value keeps the
     * Variation's difference from the product's price, as it did.
     */
    private function exactPrice(string $productPrice, string $regularPrice, int $qty, ?int $groupId, $specials, $discounts, string $quantity): string
    {
        $regular = PriceMath::cents(PriceMath::units($this->decimal($regularPrice)));
        $price = fn (object $row): int => PriceMath::rulePrice(
            (string) $row->price_type, $this->decimal($row->value), $this->decimal($regularPrice), $this->decimal($productPrice), true,
        );

        $special = null;
        foreach ($specials as $row) {
            $cents = $price($row);
            if ($cents < $regular && ($special === null || $cents < $special)) {
                $special = $cents;
            }
        }

        $discount = null;
        foreach ($discounts as $row) {
            $applies = $row->customer_group_id === null || ($groupId !== null && (int) $row->customer_group_id === $groupId);
            if (! $applies || (int) $row->{$quantity} > $qty) {
                continue;
            }
            $cents = $price($row);
            if ($cents < $regular && ($discount === null || $cents < $discount)) {
                $discount = $cents;
            }
        }

        $paid = match (true) {
            $special !== null && ($discount === null || $special <= $discount) => $special,
            $discount !== null => $discount,
            default => $regular,
        };

        return PriceMath::format($paid);
    }

    /** A stored amount as a plain decimal string, whatever form the driver returns it in. */
    private function decimal(mixed $value): string
    {
        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
        }

        return $value === null || $value === '' ? '0' : (string) $value;
    }

    /**
     * Every price must be exactly what it was. A price that fell or rose by even one centavo
     * stops the move, naming the product, group, quantity and both prices.
     *
     * @param  list<array<string, mixed>>  $captured
     */
    private function comparePrices(PriceMatrix $matrix, array $captured, DateTimeInterface $at): void
    {
        try {
            $result = $matrix->compare($captured, Carbon\Carbon::instance($at));
        } catch (PriceMatrixLowered $e) {
            throw new RuntimeException('Prices would change: '.count($e->lowered).' would fall: '.implode('; ', array_slice($e->lowered, 0, 20)));
        }

        if ($result['higher'] !== []) {
            throw new RuntimeException('Prices would change: '.count($result['higher']).' would rise: '.implode('; ', array_slice($result['higher'], 0, 20)));
        }

        $this->say(sprintf('prices match: %d checked', $result['checked']));
    }

    /** Every count and digest must match. */
    private function compare(array $before, array $after): void
    {
        $problems = [];
        foreach ($before as $label => $value) {
            if (($after[$label] ?? null) !== $value) {
                $problems[] = sprintf('%s: %s before, %s after', $label, $value, $after[$label] ?? 'missing');
            }
        }

        if ($problems !== []) {
            throw new RuntimeException('The pricing move does not add up: '.implode('; ', $problems));
        }

        $this->say('rows match');
    }

    private function report(string $when, array $counts): void
    {
        foreach ($counts as $label => $value) {
            $this->say(sprintf('%s: %s %s', $when, $label, $value));
        }
    }

    // Helpers

    /** A stored amount at 2 places, whatever form the driver returns it in. */
    private function twoPlaces(mixed $value): string
    {
        if ($value === null) {
            return '0.00';
        }

        return PriceMath::format(PriceMath::cents(PriceMath::units($this->decimal($value))));
    }

    private function moment(mixed $value): ?string
    {
        return $value === null || $value === '' ? null : substr((string) $value, 0, 19);
    }

    private function sku(int $productId): string
    {
        $sku = DB::table('products')->where('id', $productId)->value('sku');

        return filled($sku) ? (string) $sku : 'Product '.$productId;
    }

    /**
     * Stops the migration when the query finds rows, naming the table, the count and the
     * first id.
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

    /** The first of two column names the table has: the new one after a rename, the old one before. */
    private function either(string $table, string $new, string $old): string
    {
        return Schema::hasColumn($table, $new) ? $new : $old;
    }

    private function rename(string $table, string $from, string $to): void
    {
        if (Schema::hasColumn($table, $from) && ! Schema::hasColumn($table, $to)) {
            Schema::table($table, function (Blueprint $blueprint) use ($from, $to) {
                $blueprint->renameColumn($from, $to);
            });
        }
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

    /** @param  list<string>  $columns */
    private function dropForeignKeys(string $table, array $columns): void
    {
        foreach ($columns as $column) {
            if ($this->foreignKey($table, $column) !== null) {
                Schema::table($table, function (Blueprint $blueprint) use ($column) {
                    $blueprint->dropForeign([$column]);
                });
            }
        }
    }

    /** @param  list<string>  $columns */
    private function addIndex(string $table, array $columns, string $name): void
    {
        if (! Schema::hasIndex($table, $name)) {
            Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                $blueprint->index($columns, $name);
            });
        }
    }

    private function dropIndex(string $table, string $name): void
    {
        if (Schema::hasIndex($table, $name)) {
            Schema::table($table, function (Blueprint $blueprint) use ($name) {
                $blueprint->dropIndex($name);
            });
        }
    }

    /**
     * Whether value still holds 2 places. SQLite keeps no declared scale and holds any value
     * anyway, so it never needs the change.
     */
    private function needsWidening(string $table): bool
    {
        $places = $this->decimalPlaces($table, 'value');

        return $places !== null && $places < 4;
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

    /** @return array{name: ?string, on_delete: string}|null */
    private function foreignKey(string $table, string $column): ?array
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column]) {
                return ['name' => $key['name'], 'on_delete' => strtolower((string) $key['on_delete'])];
            }
        }

        return null;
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

        Log::info('Converging specials and discounts: '.$line);
        if (app()->runningInConsole()) {
            fwrite(STDOUT, '  '.$line.PHP_EOL);
        }
    }
};
