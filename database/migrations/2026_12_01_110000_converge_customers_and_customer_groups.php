<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Brings customer groups to the shared customer schema.
 *
 * Customer groups:
 * - name is at most 64 characters and unique within a store;
 * - every store has exactly one default group: a store in use with no
 *   groups gets one named Default (a fresh install gets it from the
 *   seeder), and a store with several defaults keeps the lowest id;
 * - a product's visibility row now blocks deleting its group instead of
 *   vanishing with it, because a vanished row makes the product visible to
 *   every customer;
 * - orders.customer_group_id records the group an order was placed under.
 *   Older orders stay empty: the group they were placed under is not known
 *   for certain, only its name.
 *
 * MySQL cannot roll back a schema change, so every check that could refuse
 * the move runs before the first one. Each step checks what is already done,
 * so a run that stopped part way can run again. The counts taken before and
 * after must agree, and the console and the log show both.
 */
return new class extends Migration
{
    /**
     * SQLite rebuilds a table to change a column, and drops the old one on
     * the way. Inside a transaction it cannot switch foreign keys off, so the
     * drop would empty or cascade into every table that points at it.
     */
    public $withinTransaction = false;

    /** Group names are cut at this length. */
    private const GROUP_NAME = 64;

    /** @var list<string> What the move reported, kept so a test can read it. */
    public array $notes = [];

    public function up(): void
    {
        $this->refuseUnsafeData();

        $before = $this->counts();
        $this->report('before', $before);

        $created = $this->groupRows();
        $this->groupSchema();
        $this->visibilityKey();
        $this->orderGroupColumn();

        $after = $this->counts();
        $this->report('after', $after);
        $this->compare($before, $after, $created);
    }

    /**
     * Undoes the schema. A default group made by up() stays, as it may be in
     * use by then. Refuses while the new columns hold data that would be lost.
     */
    public function down(): void
    {
        if (Schema::hasColumn('orders', 'customer_group_id')) {
            $this->refuseIf(
                DB::table('orders')->whereNotNull('customer_group_id'),
                'orders',
                'have a customer_group_id, which rolling back would drop',
            );
        }

        if (Schema::hasColumn('orders', 'customer_group_id')) {
            if ($this->foreignKey('orders', 'customer_group_id') !== null) {
                Schema::table('orders', function (Blueprint $table) {
                    $table->dropForeign(['customer_group_id']);
                });
            }
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('customer_group_id');
            });
        }

        $key = $this->foreignKey('customer_group_product', 'customer_group_id');
        if ($key !== null && $key['on_delete'] !== 'cascade') {
            Schema::table('customer_group_product', function (Blueprint $table) {
                $table->dropForeign(['customer_group_id']);
            });
            Schema::table('customer_group_product', function (Blueprint $table) {
                $table->foreign('customer_group_id')->references('id')->on('customer_groups')->cascadeOnDelete();
            });
        }

        if (Schema::hasIndex('customer_groups', ['store_id', 'name'], 'unique')) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->dropUnique(['store_id', 'name']);
            });
        }
        if ($this->columnLength('customer_groups', 'name') === self::GROUP_NAME) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->string('name')->change();
            });
        }
    }

    /**
     * Every reason to stop, checked before anything changes. Each one names
     * the table, how many rows are affected and the first of them.
     */
    private function refuseUnsafeData(): void
    {
        $this->refuseIf(
            DB::table('customer_groups')->whereRaw($this->length('name') . ' > ?', [self::GROUP_NAME]),
            'customer_groups',
            'have a name over ' . self::GROUP_NAME . ' characters; shorten them first',
        );

        $this->refuseDuplicateGroupNames();
        $this->refuseStoresWithoutDefault();

        $this->refuseIf(
            DB::table('customer_group_product')->whereNotIn('customer_group_id', DB::table('customer_groups')->select('id')),
            'customer_group_product',
            'name a customer group that does not exist',
            'customer_group_id',
        );
        $this->refuseIf(
            DB::table('customer_group_product')->whereNotIn('product_id', DB::table('products')->select('id')),
            'customer_group_product',
            'name a product that does not exist',
            'product_id',
        );
        $this->refuseIf(
            DB::table('customers')->whereNotNull('customer_group_id')
                ->whereNotIn('customer_group_id', DB::table('customer_groups')->select('id')),
            'customers',
            'name a customer group that does not exist',
        );
    }

    /**
     * Names may not repeat within a store once the unique index is in. The
     * database compares them without case and trailing spaces (and, on MySQL,
     * without accents), so both the column's own comparison and a lowercase
     * one are checked.
     */
    private function refuseDuplicateGroupNames(): void
    {
        $seen = [];
        $duplicates = [];
        foreach (DB::table('customer_groups')->orderBy('id')->get(['id', 'store_id', 'name']) as $group) {
            $key = $group->store_id . '|' . mb_strtolower(rtrim((string) $group->name));
            if (isset($seen[$key])) {
                $duplicates[] = sprintf('"%s" (ids %d and %d)', $group->name, $seen[$key], $group->id);
            } else {
                $seen[$key] = (int) $group->id;
            }
        }

        $sameByCollation = DB::table('customer_groups')
            ->select('store_id', 'name', DB::raw('MIN(id) as first_id'), DB::raw('COUNT(*) as total'))
            ->groupBy('store_id', 'name')
            ->havingRaw('COUNT(*) > 1')
            ->get();
        foreach ($sameByCollation as $row) {
            $line = sprintf('"%s" (%d groups from id %d)', $row->name, $row->total, $row->first_id);
            if (! in_array($line, $duplicates, true)) {
                $duplicates[] = $line;
            }
        }

        if ($duplicates !== []) {
            throw new RuntimeException(sprintf(
                'customer_groups: %d names repeat within a store: %s. Rename them first.',
                count($duplicates),
                implode(', ', $duplicates),
            ));
        }
    }

    /**
     * A store that has groups but none marked default has to choose one; the
     * migration will not guess which group guests should price as.
     */
    private function refuseStoresWithoutDefault(): void
    {
        $stores = DB::table('customer_groups')
            ->select('store_id')
            ->groupBy('store_id')
            ->havingRaw('SUM(CASE WHEN is_default THEN 1 ELSE 0 END) = 0')
            ->pluck('store_id');

        if ($stores->isEmpty()) {
            return;
        }

        $lines = [];
        foreach ($stores as $storeId) {
            $names = DB::table('customer_groups')->where('store_id', $storeId)->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn ($group) => sprintf('%s (id %d)', $group->name, $group->id))
                ->implode(', ');
            $lines[] = sprintf('store %d: %s', $storeId, $names);
        }

        throw new RuntimeException(sprintf(
            'customer_groups: %d stores have groups but no default group. Mark one group the default first. %s',
            $stores->count(),
            implode('; ', $lines),
        ));
    }

    /**
     * Creates the missing default groups and clears extra defaults. Returns
     * how many groups were created.
     */
    private function groupRows(): int
    {
        $created = 0;

        DB::transaction(function () use (&$created) {
            // Only a store in use: on a fresh install the stores table already
            // holds the first store, and the seeder that runs next gives it its
            // Default group.
            $storesWithout = DB::table('stores')
                ->whereNotIn('id', DB::table('customer_groups')->select('store_id'))
                ->where(fn ($q) => $q
                    ->whereIn('id', DB::table('customers')->select('store_id'))
                    ->orWhereIn('id', DB::table('orders')->select('store_id'))
                    ->orWhereIn('id', DB::table('products')->select('store_id')))
                ->orderBy('id')
                ->pluck('id');

            foreach ($storesWithout as $storeId) {
                DB::table('customer_groups')->insert([
                    'store_id' => $storeId,
                    'name' => 'Default',
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $created++;
                $this->say(sprintf('store %d had no customer groups; created the Default group', $storeId));
            }

            $extra = DB::table('customer_groups')->where('is_default', true)->orderBy('id')->get(['id', 'store_id', 'name'])
                ->groupBy('store_id')
                ->flatMap(fn ($defaults) => $defaults->slice(1));
            foreach ($extra as $group) {
                DB::table('customer_groups')->where('id', $group->id)->update(['is_default' => false]);
                $this->say(sprintf('store %d had more than one default group; %s (id %d) is no longer the default', $group->store_id, $group->name, $group->id));
            }
        });

        if ($created > 0) {
            Cache::forget('default_customer_group_id');
        }

        return $created;
    }

    private function groupSchema(): void
    {
        // SQLite keeps no declared length, so only a database that does is changed.
        $length = $this->columnLength('customer_groups', 'name');
        if ($length !== null && $length > self::GROUP_NAME) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->string('name', self::GROUP_NAME)->change();
            });
        }

        if (! Schema::hasIndex('customer_groups', ['store_id', 'name'], 'unique')) {
            Schema::table('customer_groups', function (Blueprint $table) {
                $table->unique(['store_id', 'name']);
            });
        }
    }

    /** The visibility row's group key restricts a delete instead of cascading. */
    private function visibilityKey(): void
    {
        $key = $this->foreignKey('customer_group_product', 'customer_group_id');
        if ($key !== null && $key['on_delete'] === 'restrict') {
            return;
        }

        if ($key !== null) {
            Schema::table('customer_group_product', function (Blueprint $table) {
                $table->dropForeign(['customer_group_id']);
            });
        }
        Schema::table('customer_group_product', function (Blueprint $table) {
            $table->foreign('customer_group_id')->references('id')->on('customer_groups')->restrictOnDelete();
        });
    }

    /** The column and its key go in separately, so a run that stopped between them finishes the key. */
    private function orderGroupColumn(): void
    {
        if (! Schema::hasColumn('orders', 'customer_group_id')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->unsignedBigInteger('customer_group_id')->nullable()->after('customer_id');
            });
        }

        if ($this->foreignKey('orders', 'customer_group_id') === null) {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreign('customer_group_id')->references('id')->on('customer_groups')->nullOnDelete();
            });
        }
    }

    /**
     * What must survive the move, keyed by a readable label.
     *
     * @return array<string, int|string|array<string, int>>
     */
    private function counts(): array
    {
        $counts = [
            'customers' => DB::table('customers')->count(),
            'customer ids' => $this->idDigest('customers'),
            'customer_groups' => DB::table('customer_groups')->count(),
            'customers per group' => DB::table('customers')
                ->select('customer_group_id', DB::raw('COUNT(*) as total'))
                ->groupBy('customer_group_id')
                ->orderBy('customer_group_id')
                ->get()
                ->mapWithKeys(fn ($row) => [($row->customer_group_id ?? 'none') => (int) $row->total])
                ->all(),
            'visibility rows' => DB::table('customer_group_product')->count(),
            'orders' => DB::table('orders')->count(),
            'orders whose customer resolves' => DB::table('orders')->whereNotNull('customer_id')
                ->whereIn('customer_id', DB::table('customers')->select('id'))->count(),
        ];

        foreach ($this->groupUsage() as $table => $column) {
            $counts[$table . ' rows'] = DB::table($table)->count();
        }

        return $counts;
    }

    /**
     * Tables outside this migration that name a customer group, when the
     * store has them (some belong to extensions).
     *
     * @return array<string, string>
     */
    private function groupUsage(): array
    {
        $tables = [
            'product_discounts' => 'customer_group_id',
            'coupons' => 'customer_group_id',
            'flat_shipping_rates' => 'customer_group_id',
            'weight_based_method_customer_group' => 'customer_group_id',
            'abandoned_cart_rules' => 'customer_group_id',
            'free_shipping_rules' => 'customer_group_ids',
            'payment_method_restrictions' => 'customer_group_ids',
        ];

        return array_filter($tables, fn (string $column, string $table) => Schema::hasTable($table), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Every count must match, except the groups this run created. Each store
     * with groups must end with one default.
     */
    private function compare(array $before, array $after, int $created): void
    {
        $problems = [];
        foreach ($before as $label => $value) {
            $expected = $label === 'customer_groups' ? $value + $created : $value;
            if (($after[$label] ?? null) !== $expected) {
                $problems[] = sprintf('%s: %s before, %s after', $label, $this->show($expected), $this->show($after[$label] ?? null));
            }
        }

        $groupsPerStore = DB::table('customer_groups')
            ->select('store_id', DB::raw('SUM(CASE WHEN is_default THEN 1 ELSE 0 END) as defaults'))
            ->groupBy('store_id')
            ->get();
        foreach ($groupsPerStore as $row) {
            if ((int) $row->defaults !== 1) {
                $problems[] = sprintf('store %d has %d default groups', $row->store_id, $row->defaults);
            }
        }

        if ($problems !== []) {
            throw new RuntimeException('The customer move does not add up: ' . implode('; ', $problems));
        }

        $this->say('counts match');
    }

    private function report(string $when, array $counts): void
    {
        foreach ($counts as $label => $value) {
            $this->say(sprintf('%s: %s %s', $when, $label, $this->show($value)));
        }
    }

    private function show(mixed $value): string
    {
        if (is_array($value)) {
            return $value === [] ? '{}' : implode(', ', array_map(fn ($key, $count) => "{$key}={$count}", array_keys($value), $value));
        }

        return (string) $value;
    }

    /** A digest of a table's id list, so two lists compare without holding both. */
    private function idDigest(string $table): string
    {
        $hash = hash_init('sha1');
        DB::table($table)->select('id')->orderBy('id')->chunk(5000, function ($rows) use ($hash) {
            hash_update($hash, $rows->pluck('id')->implode(',') . ',');
        });

        return substr(hash_final($hash), 0, 12);
    }

    /**
     * Stops the migration when the query finds rows, naming the table, the
     * count and the first id.
     */
    private function refuseIf($query, string $table, string $problem, string $idColumn = 'id'): void
    {
        $count = (clone $query)->count();
        if ($count === 0) {
            return;
        }

        $first = (clone $query)->orderBy($idColumn)->value($idColumn);

        throw new RuntimeException(sprintf('%s: %d rows %s (first %s %s).', $table, $count, $problem, $idColumn, $first));
    }

    /** Character length of a column, in this database's own words. */
    private function length(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "LENGTH({$column})" : "CHAR_LENGTH({$column})";
    }

    /** The declared length of a string column, or null where the database does not keep one. */
    private function columnLength(string $table, string $column): ?int
    {
        foreach (Schema::getColumns($table) as $info) {
            if ($info['name'] === $column && preg_match('/\((\d+)\)/', (string) $info['type'], $match)) {
                return (int) $match[1];
            }
        }

        return null;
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
     * A line for the merchant, on the console and in the log so it outlives
     * the terminal. Silent in tests, which read $notes instead.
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

        Log::info('Converging customers: ' . $line);
        if (app()->runningInConsole()) {
            fwrite(STDOUT, '  ' . $line . PHP_EOL);
        }
    }
};
