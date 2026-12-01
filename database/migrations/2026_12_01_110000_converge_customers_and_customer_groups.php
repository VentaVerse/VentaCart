<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Brings customers, their addresses and customer groups to the shared
 * customer schema. Ids and links stay as they are.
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
 * Customers: phone becomes telephone (32), is_active becomes enabled, names
 * are at most 128 characters, and email may be empty in the database (the
 * store's own forms still ask for it), with an index of its own and one on
 * (updated_at, id) for lists in the order they changed.
 *
 * Addresses: phone becomes telephone (32); company, address_2, country and
 * country_code are added, the last two filled from the address's country;
 * names, street and city may be empty; postcode is at most 16 characters;
 * and every customer with addresses has exactly one default.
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

    /** The longest value each column keeps after the move. */
    private const GROUP_NAME = 64;

    private const CUSTOMER_NAME = 128;

    private const TELEPHONE = 32;

    private const POSTCODE = 16;

    private const COUNTRY = 128;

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
        $this->customerSchema();
        $this->addressSchema();
        $this->addressRows();
        $this->orderGroupColumn();

        $after = $this->counts();
        $this->report('after', $after);
        $this->compare($before, $after, $created);
    }

    /**
     * Undoes the schema. A default group made by up() stays, as it may be in
     * use by then, and so do the default addresses it settled. Refuses while
     * a value would be lost or would not fit the old columns.
     */
    public function down(): void
    {
        $this->refuseUnsafeRollback();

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

        $this->restoreAddresses();
        $this->restoreCustomers();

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

    // Checks

    /**
     * Every reason to stop, checked before anything changes. Each one names
     * the table, how many rows are affected and the first of them.
     */
    private function refuseUnsafeData(): void
    {
        $this->refuseTooLong('customer_groups', 'name', self::GROUP_NAME);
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

        $this->refuseTooLong('customers', 'first_name', self::CUSTOMER_NAME);
        $this->refuseTooLong('customers', 'last_name', self::CUSTOMER_NAME);
        $this->refuseTooLong('customers', $this->either('customers', 'telephone', 'phone'), self::TELEPHONE);

        $this->refuseIf(
            DB::table('customer_addresses')->whereNotIn('customer_id', DB::table('customers')->select('id')),
            'customer_addresses',
            'belong to a customer that does not exist',
        );
        $this->refuseTooLong('customer_addresses', 'postcode', self::POSTCODE);
        $this->refuseTooLong('customer_addresses', $this->either('customer_addresses', 'telephone', 'phone'), self::TELEPHONE);
        $this->refuseIf(
            DB::table('countries')->whereRaw($this->length('name') . ' > ?', [self::COUNTRY])
                ->whereIn('id', DB::table('customer_addresses')->select('country_id')),
            'countries',
            'used by an address have a name over ' . self::COUNTRY . ' characters, which the address copy would cut',
        );
    }

    /** What down() would lose or could not fit, checked before it changes anything. */
    private function refuseUnsafeRollback(): void
    {
        if (Schema::hasColumn('orders', 'customer_group_id')) {
            $this->refuseIf(
                DB::table('orders')->whereNotNull('customer_group_id'),
                'orders',
                'have a customer_group_id, which rolling back would drop',
            );
        }

        foreach (['company', 'address_2'] as $column) {
            if (Schema::hasColumn('customer_addresses', $column)) {
                $this->refuseIf(
                    DB::table('customer_addresses')->whereNotNull($column)->where($column, '!=', ''),
                    'customer_addresses',
                    "have a {$column}, which rolling back would drop",
                );
            }
        }

        foreach (['first_name', 'last_name', 'address_1', 'city'] as $column) {
            $this->refuseIf(
                DB::table('customer_addresses')->whereNull($column),
                'customer_addresses',
                "have no {$column}, which the old schema requires",
            );
        }

        if (Schema::hasColumn('customer_addresses', 'telephone')) {
            $this->refuseTooLong('customer_addresses', 'telephone', 30, 'which the old phone column cannot hold');
        }

        $this->refuseIf(
            DB::table('customers')->whereNull('email'),
            'customers',
            'have no email, which the old schema requires',
        );
    }

    private function refuseTooLong(string $table, string $column, int $max, string $hint = 'shorten them first'): void
    {
        $this->refuseIf(
            DB::table($table)->whereRaw($this->length($column) . ' > ?', [$max]),
            $table,
            "have a {$column} over {$max} characters; {$hint}",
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

    // Customer groups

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
        if ($this->longerThan('customer_groups', 'name', self::GROUP_NAME)) {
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

    // Customers

    private function customerSchema(): void
    {
        $this->rename('customers', 'phone', 'telephone');
        $this->rename('customers', 'is_active', 'enabled');

        if ($this->longerThan('customers', 'first_name', self::CUSTOMER_NAME)
            || $this->longerThan('customers', 'last_name', self::CUSTOMER_NAME)
            || $this->longerThan('customers', 'telephone', self::TELEPHONE)
            || ! $this->nullable('customers', 'email')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('first_name', self::CUSTOMER_NAME)->change();
                $table->string('last_name', self::CUSTOMER_NAME)->change();
                $table->string('email')->nullable()->change();
                $table->string('telephone', self::TELEPHONE)->nullable()->change();
            });
        }

        if (! Schema::hasIndex('customers', ['email'])) {
            Schema::table('customers', function (Blueprint $table) {
                $table->index('email');
            });
        }
        if (! Schema::hasIndex('customers', ['updated_at', 'id'])) {
            Schema::table('customers', function (Blueprint $table) {
                $table->index(['updated_at', 'id']);
            });
        }
    }

    private function restoreCustomers(): void
    {
        if (Schema::hasIndex('customers', ['updated_at', 'id'])) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropIndex(['updated_at', 'id']);
            });
        }
        if (Schema::hasIndex('customers', ['email'])) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropIndex(['email']);
            });
        }

        $this->rename('customers', 'telephone', 'phone');
        $this->rename('customers', 'enabled', 'is_active');

        if ($this->nullable('customers', 'email')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('first_name')->change();
                $table->string('last_name')->change();
                $table->string('email')->change();
                $table->string('phone')->nullable()->change();
            });
        }
    }

    // Addresses

    private function addressSchema(): void
    {
        $this->rename('customer_addresses', 'phone', 'telephone');

        $missing = array_values(array_filter(
            ['company', 'address_2', 'country', 'country_code'],
            fn (string $column) => ! Schema::hasColumn('customer_addresses', $column),
        ));
        if ($missing !== []) {
            Schema::table('customer_addresses', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    match ($column) {
                        'company' => $table->string('company')->nullable()->after('last_name'),
                        'address_2' => $table->text('address_2')->nullable()->after('address_1'),
                        'country' => $table->string('country', self::COUNTRY)->nullable()->after('postcode'),
                        'country_code' => $table->char('country_code', 2)->nullable()->after('country'),
                    };
                }
            });
        }

        // The old phone column held 30 characters; telephone holds 32.
        $telephone = $this->columnLength('customer_addresses', 'telephone');
        if (! $this->nullable('customer_addresses', 'first_name')
            || ! $this->nullable('customer_addresses', 'city')
            || $this->longerThan('customer_addresses', 'postcode', self::POSTCODE)
            || ($telephone !== null && $telephone !== self::TELEPHONE)) {
            Schema::table('customer_addresses', function (Blueprint $table) {
                $table->string('first_name')->nullable()->change();
                $table->string('last_name')->nullable()->change();
                $table->text('address_1')->nullable()->change();
                $table->string('city')->nullable()->change();
                $table->string('postcode', self::POSTCODE)->nullable()->change();
                $table->string('telephone', self::TELEPHONE)->nullable()->change();
            });
        }
    }

    private function restoreAddresses(): void
    {
        $added = array_values(array_filter(
            ['company', 'address_2', 'country', 'country_code'],
            fn (string $column) => Schema::hasColumn('customer_addresses', $column),
        ));
        if ($added !== []) {
            Schema::table('customer_addresses', function (Blueprint $table) use ($added) {
                $table->dropColumn($added);
            });
        }

        $this->rename('customer_addresses', 'telephone', 'phone');

        if ($this->nullable('customer_addresses', 'first_name')) {
            Schema::table('customer_addresses', function (Blueprint $table) {
                $table->string('first_name')->change();
                $table->string('last_name')->change();
                $table->text('address_1')->change();
                $table->string('city')->change();
                $table->string('postcode')->nullable()->change();
                $table->string('phone', 30)->nullable()->change();
            });
        }
    }

    /**
     * Copies each address's country name and code from its country, settles
     * one default address per customer, and lists the addresses with nothing
     * in them. Only empty copies are written, so a second run changes nothing.
     */
    private function addressRows(): void
    {
        $countries = DB::table('countries')
            ->whereIn('id', DB::table('customer_addresses')->whereNotNull('country_id')
                ->where(fn ($q) => $q->whereNull('country')->orWhereNull('country_code'))
                ->select('country_id'))
            ->get(['id', 'name', 'iso2']);

        $filled = 0;
        foreach ($countries as $country) {
            $filled += DB::table('customer_addresses')->where('country_id', $country->id)->whereNull('country')
                ->update(['country' => $country->name]);
            DB::table('customer_addresses')->where('country_id', $country->id)->whereNull('country_code')
                ->update(['country_code' => strtoupper((string) $country->iso2)]);
        }
        if ($filled > 0) {
            $this->say(sprintf('copied the country onto %d addresses', $filled));
        }

        $unknown = DB::table('customer_addresses')->whereNotNull('country_id')
            ->whereNotIn('country_id', DB::table('countries')->select('id'));
        if (($count = (clone $unknown)->count()) > 0) {
            $this->say(sprintf('%d addresses name a country that does not exist, left without one (first id %d)', $count, (clone $unknown)->min('id')));
        }

        $this->settleDefaultAddresses();

        $blank = DB::table('customer_addresses');
        foreach (['first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'district', 'barangay', 'state', 'postcode', 'telephone'] as $column) {
            $blank->where(fn ($q) => $q->whereNull($column)->orWhere($column, ''));
        }
        $blankIds = $blank->orderBy('id')->pluck('id');
        if ($blankIds->isNotEmpty()) {
            $this->say(sprintf('%d addresses are blank, kept as they are: ids %s', $blankIds->count(), $blankIds->take(20)->implode(', ')));
        }
    }

    /**
     * A customer with addresses keeps exactly one default: the lowest id of
     * the defaults, or the lowest id of all when none was marked.
     */
    private function settleDefaultAddresses(): void
    {
        DB::transaction(function () {
            $extra = DB::table('customer_addresses')->where('is_default', true)
                ->whereNotIn('id', DB::table('customer_addresses')->where('is_default', true)
                    ->groupBy('customer_id')->selectRaw('MIN(id)'))
                ->orderBy('id')
                ->pluck('id');
            foreach ($extra->chunk(500) as $chunk) {
                DB::table('customer_addresses')->whereIn('id', $chunk->all())->update(['is_default' => false]);
            }
            if ($extra->isNotEmpty()) {
                $this->say(sprintf('%d addresses were a second default for their customer and are no longer the default: ids %s', $extra->count(), $extra->take(20)->implode(', ')));
            }

            $promote = DB::table('customer_addresses')
                ->whereNotIn('customer_id', DB::table('customer_addresses')->where('is_default', true)->select('customer_id'))
                ->groupBy('customer_id')
                ->selectRaw('MIN(id) as id')
                ->pluck('id');
            foreach ($promote->chunk(500) as $chunk) {
                DB::table('customer_addresses')->whereIn('id', $chunk->all())->update(['is_default' => true]);
            }
            if ($promote->isNotEmpty()) {
                $this->say(sprintf('%d customers had no default address; their first address is now the default: ids %s', $promote->count(), $promote->take(20)->implode(', ')));
            }
        });
    }

    // Counts and report

    /**
     * What must survive the move, keyed by a readable label.
     *
     * @return array<string, int|string|array<string, int>>
     */
    private function counts(): array
    {
        $enabled = $this->either('customers', 'enabled', 'is_active');
        $telephone = $this->either('customers', 'telephone', 'phone');
        $addressTelephone = $this->either('customer_addresses', 'telephone', 'phone');

        $counts = [
            'customers' => DB::table('customers')->count(),
            'customer ids' => $this->idDigest('customers'),
            'enabled customers' => DB::table('customers')->where($enabled, true)->count(),
            'customers with a telephone' => DB::table('customers')->whereNotNull($telephone)->where($telephone, '!=', '')->count(),
            'customer_addresses' => DB::table('customer_addresses')->count(),
            'address ids' => $this->idDigest('customer_addresses'),
            'addresses with a telephone' => DB::table('customer_addresses')->whereNotNull($addressTelephone)->where($addressTelephone, '!=', '')->count(),
            'customers with addresses' => DB::table('customer_addresses')->distinct()->count('customer_id'),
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

        foreach (['wishlist_items', 'customer_activities', 'customer_transactions'] as $table) {
            if (Schema::hasTable($table)) {
                $counts[$table] = DB::table($table)->count();
            }
        }
        $counts['carts with a customer'] = DB::table('carts')->whereNotNull('customer_id')->count();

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
     * with groups must end with one default group, and each customer with
     * addresses with one default address.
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

        $unsettled = DB::table('customer_addresses')
            ->select('customer_id')
            ->groupBy('customer_id')
            ->havingRaw('SUM(CASE WHEN is_default THEN 1 ELSE 0 END) != 1')
            ->count();
        if ($unsettled > 0) {
            $problems[] = sprintf('%d customers do not have exactly one default address', $unsettled);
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

    // Helpers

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

    /** Character length of a column, in this database's own words. */
    private function length(string $column): string
    {
        return DB::getDriverName() === 'sqlite' ? "LENGTH({$column})" : "CHAR_LENGTH({$column})";
    }

    /**
     * Whether a string column is declared wider than the limit. SQLite keeps
     * no declared length and holds any length anyway, so it never needs the
     * change.
     */
    private function longerThan(string $table, string $column, int $max): bool
    {
        $length = $this->columnLength($table, $column);

        return $length !== null && $length > $max;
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
