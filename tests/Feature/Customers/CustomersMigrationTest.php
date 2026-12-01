<?php

namespace Tests\Feature\Customers;

use App\Models\Store;
use Database\Seeders\StoreSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The move of customers and customer groups onto the shared schema. Each
 * test restores the old schema with the migration's own down(), writes rows
 * in the old shape and runs up() over them.
 */
class CustomersMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_01_110000_converge_customers_and_customer_groups';

    private Store $store;

    protected function setUp(): void
    {
        // Each test starts from a freshly migrated database (see tearDown).
        RefreshDatabaseState::$migrated = false;

        parent::setUp();

        $this->store = Store::query()->orderBy('id')->first()
            ?? Store::create(['code' => 'test', 'name' => 'Demo Store']);

        $this->migration()->down();
        DB::table('customer_groups')->delete();
    }

    /**
     * No wrapping transaction: SQLite cannot switch foreign keys off inside
     * one, so rebuilding a table there would cascade into the tables that
     * point at it. The tables are dropped after each test instead, and the
     * next test migrates a clean database.
     */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    protected function tearDown(): void
    {
        Schema::dropAllTables();
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    private function migration(): object
    {
        return require database_path('migrations/' . self::MIGRATION . '.php');
    }

    /** Runs up() and returns what it reported. */
    private function migrate(): array
    {
        $migration = $this->migration();
        $migration->up();

        return $migration->notes;
    }

    private function group(string $name, bool $default = false, ?int $storeId = null): int
    {
        return DB::table('customer_groups')->insertGetId([
            'store_id' => $storeId ?? $this->store->id,
            'name' => $name,
            'is_default' => $default,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function product(string $sku = 'DEMO-001'): int
    {
        return DB::table('products')->insertGetId([
            'store_id' => $this->store->id, 'name' => 'Demo Kettle ' . $sku, 'slug' => strtolower($sku),
            'sku' => $sku, 'price' => 1000, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function customer(array $attributes = []): int
    {
        return DB::table('customers')->insertGetId($attributes + [
            'store_id' => $this->store->id,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan' . uniqid() . '@example.test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function address(int $customerId, array $attributes = []): int
    {
        return DB::table('customer_addresses')->insertGetId($attributes + [
            'customer_id' => $customerId,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'address_1' => '1 Demo Street',
            'city' => 'Makati',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function country(): object
    {
        return DB::table('countries')->where('iso2', 'PH')->first()
            ?? DB::table('countries')->find(DB::table('countries')->insertGetId([
                'iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true, 'sort_order' => 1,
            ]));
    }

    private function order(?int $customerId): int
    {
        return DB::table('orders')->insertGetId([
            'store_id' => $this->store->id,
            'customer_id' => $customerId,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'total' => 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Rows that break a foreign key, written as a damaged store would hold them. */
    private function withoutForeignKeyChecks(callable $write): void
    {
        Schema::disableForeignKeyConstraints();
        try {
            $write();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function visibilityOnDelete(): ?string
    {
        foreach (Schema::getForeignKeys('customer_group_product') as $key) {
            if ($key['columns'] === ['customer_group_id']) {
                return strtolower($key['on_delete']);
            }
        }

        return null;
    }

    /** Proof that nothing in the schema moved: the columns and keys up() would add are still missing. */
    private function assertSchemaUntouched(): void
    {
        $this->assertTrue(Schema::hasColumn('customers', 'phone'));
        $this->assertTrue(Schema::hasColumn('customers', 'is_active'));
        $this->assertTrue(Schema::hasColumn('customer_addresses', 'phone'));
        $this->assertFalse(Schema::hasColumn('customer_addresses', 'country_code'));
        $this->assertFalse(Schema::hasColumn('orders', 'customer_group_id'));
        $this->assertFalse(Schema::hasIndex('customer_groups', ['store_id', 'name'], 'unique'));
        $this->assertSame('cascade', $this->visibilityOnDelete());
    }

    private function refusal(callable $run): RuntimeException
    {
        try {
            $run();
        } catch (RuntimeException $e) {
            return $e;
        }

        $this->fail('The migration ran over data it should have refused.');
    }

    // Customer groups

    public function test_a_store_in_use_without_groups_gets_one_default_group(): void
    {
        $this->customer();

        $notes = $this->migrate();

        $groups = DB::table('customer_groups')->where('store_id', $this->store->id)->get();
        $this->assertCount(1, $groups);
        $this->assertSame('Default', $groups[0]->name);
        $this->assertTrue((bool) $groups[0]->is_default);
        $this->assertContains("store {$this->store->id} had no customer groups; created the Default group", $notes);
    }

    public function test_a_fresh_store_is_left_to_the_seeder(): void
    {
        $notes = $this->migrate();

        $this->assertSame(0, DB::table('customer_groups')->count());
        $this->assertContains('counts match', $notes);
    }

    public function test_a_store_with_groups_keeps_them_and_gets_no_extra_group(): void
    {
        $retail = $this->group('Retail', true);
        $this->group('Wholesale');

        $this->migrate();

        $this->assertSame(['Retail', 'Wholesale'], DB::table('customer_groups')->orderBy('id')->pluck('name')->all());
        $this->assertSame($retail, (int) DB::table('customer_groups')->where('is_default', true)->value('id'));
    }

    public function test_several_defaults_keep_the_lowest_id_and_report_the_rest(): void
    {
        $first = $this->group('Retail', true);
        $second = $this->group('Wholesale', true);

        $notes = $this->migrate();

        $this->assertSame([$first], DB::table('customer_groups')->where('is_default', true)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertContains("store {$this->store->id} had more than one default group; Wholesale (id {$second}) is no longer the default", $notes);
    }

    public function test_group_names_are_unique_within_a_store_only(): void
    {
        $this->group('Retail', true);
        $other = Store::create(['code' => 'second', 'name' => 'Second Demo Store']);
        $this->group('Retail', true, $other->id);

        $this->migrate();

        $this->expectException(QueryException::class);
        $this->group('Retail');
    }

    public function test_a_group_name_over_64_characters_stops_before_any_change(): void
    {
        $this->group('Default', true);
        $long = $this->group(str_repeat('a', 65));

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customer_groups: 1 rows have a name over 64 characters', $e->getMessage());
        $this->assertStringContainsString("first id {$long}", $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_group_names_that_differ_only_in_case_stop_the_migration(): void
    {
        $this->group('Wholesale', true);
        $this->group('wholesale ');

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('names repeat within a store', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_a_store_with_groups_but_no_default_stops_and_lists_them(): void
    {
        $retail = $this->group('Retail');
        $wholesale = $this->group('Wholesale');

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('have groups but no default group', $e->getMessage());
        $this->assertStringContainsString("Retail (id {$retail}), Wholesale (id {$wholesale})", $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_a_visibility_row_for_a_missing_group_stops_the_migration(): void
    {
        $this->group('Default', true);
        $product = $this->product();
        $this->withoutForeignKeyChecks(fn () => DB::table('customer_group_product')->insert(['customer_group_id' => 999, 'product_id' => $product]));

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customer_group_product: 1 rows name a customer group that does not exist (first customer_group_id 999)', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_a_customer_in_a_missing_group_stops_the_migration(): void
    {
        $this->group('Default', true);
        $this->withoutForeignKeyChecks(fn () => $this->customer(['customer_group_id' => 999]));

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customers: 1 rows name a customer group that does not exist', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_a_group_that_products_are_limited_to_cannot_be_deleted(): void
    {
        $default = $this->group('Default', true);
        $resellers = $this->group('Resellers');
        $product = $this->product();
        DB::table('customer_group_product')->insert(['customer_group_id' => $resellers, 'product_id' => $product]);

        $this->migrate();

        $this->assertSame('restrict', $this->visibilityOnDelete());
        try {
            DB::table('customer_groups')->where('id', $resellers)->delete();
            $this->fail('A group with visibility rows was deleted.');
        } catch (QueryException) {
            // Refused by the key.
        }
        $this->assertSame(1, DB::table('customer_group_product')->count());

        // Deleting the product still takes its rows with it.
        DB::table('products')->where('id', $product)->delete();
        $this->assertSame(0, DB::table('customer_group_product')->count());
        $this->assertNotNull($default);
    }

    public function test_orders_gain_an_empty_customer_group_id(): void
    {
        $group = $this->group('Default', true);
        $customer = $this->customer(['customer_group_id' => $group]);
        $order = $this->order($customer);

        $this->migrate();

        $this->assertTrue(Schema::hasColumn('orders', 'customer_group_id'));
        $this->assertNull(DB::table('orders')->where('id', $order)->value('customer_group_id'));

        // The key empties the column when the group goes.
        $wholesale = $this->group('Wholesale');
        DB::table('orders')->where('id', $order)->update(['customer_group_id' => $wholesale]);
        DB::table('customer_groups')->where('id', $wholesale)->delete();
        $this->assertNull(DB::table('orders')->where('id', $order)->value('customer_group_id'));
    }

    public function test_the_report_lists_counts_before_and_after(): void
    {
        $group = $this->group('Default', true);
        $this->customer(['customer_group_id' => $group]);
        $this->customer();

        $notes = $this->migrate();

        $this->assertContains('before: customers 2', $notes);
        $this->assertContains('after: customers 2', $notes);
        $this->assertContains("before: customers per group none=1, {$group}=1", $notes);
        $this->assertContains('counts match', $notes);
    }

    public function test_running_twice_changes_nothing(): void
    {
        $this->group('Retail', true);
        $this->address($this->customer(), ['country_id' => $this->country()->id]);

        $this->migrate();
        $schema = $this->schemaSnapshot();
        $addresses = DB::table('customer_addresses')->orderBy('id')->get()->toArray();
        $rows = DB::table('customer_groups')->orderBy('id')->get()->toArray();

        $notes = $this->migrate();

        $this->assertSame($schema, $this->schemaSnapshot());
        $this->assertEquals($rows, DB::table('customer_groups')->orderBy('id')->get()->toArray());
        $this->assertEquals($addresses, DB::table('customer_addresses')->orderBy('id')->get()->toArray());
        $this->assertEmpty(array_filter($notes, fn ($note) => ! str_starts_with($note, 'before: ') && ! str_starts_with($note, 'after: ') && $note !== 'counts match'));
        $this->assertContains('counts match', $notes);
    }

    public function test_down_refuses_while_orders_carry_a_group(): void
    {
        $group = $this->group('Default', true);
        $this->migrate();
        $order = $this->order(null);
        DB::table('orders')->where('id', $order)->update(['customer_group_id' => $group]);

        $e = $this->refusal(fn () => $this->migration()->down());

        $this->assertStringContainsString('orders: 1 rows have a customer_group_id', $e->getMessage());
        $this->assertTrue(Schema::hasColumn('orders', 'customer_group_id'));
    }

    public function test_down_restores_the_old_schema(): void
    {
        $this->customer();
        $this->migrate();

        $this->migration()->down();

        $this->assertSchemaUntouched();
        $this->assertSame(1, DB::table('customer_groups')->count(), 'The Default group stays after a rollback.');
    }

    public function test_the_seeder_gives_a_store_without_groups_its_default_group(): void
    {
        $this->migrate();
        DB::table('customer_groups')->delete();

        $this->seed(StoreSeeder::class);
        $stores = DB::table('stores')->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->assertSame($stores, DB::table('customer_groups')->where('name', 'Default')->where('is_default', true)
            ->pluck('store_id')->map(fn ($id) => (int) $id)->sort()->values()->all());

        DB::table('customer_groups')->where('store_id', $this->store->id)->update(['name' => 'Retail']);
        $this->seed(StoreSeeder::class);

        $this->assertSame(count($stores), DB::table('customer_groups')->count(), 'Seeding again added a group.');
        $this->assertSame('Retail', DB::table('customer_groups')->where('store_id', $this->store->id)->value('name'));
    }

    // Customers

    public function test_customer_columns_are_renamed_and_keep_their_values(): void
    {
        $this->group('Default', true);
        $on = $this->customer(['phone' => '09171234567', 'is_active' => true]);
        $off = $this->customer(['phone' => null, 'is_active' => false]);

        $this->migrate();

        $this->assertFalse(Schema::hasColumn('customers', 'phone'));
        $this->assertFalse(Schema::hasColumn('customers', 'is_active'));
        $this->assertSame('09171234567', DB::table('customers')->where('id', $on)->value('telephone'));
        $this->assertTrue((bool) DB::table('customers')->where('id', $on)->value('enabled'));
        $this->assertFalse((bool) DB::table('customers')->where('id', $off)->value('enabled'));
        $this->assertTrue(Schema::hasIndex('customers', ['email']));
        $this->assertTrue(Schema::hasIndex('customers', ['updated_at', 'id']));
        $this->assertTrue(Schema::hasIndex('customers', ['store_id', 'email'], 'unique'));

        // Email may now be empty in the database.
        $this->customer(['email' => null]);
        $this->assertSame(1, DB::table('customers')->whereNull('email')->count());
    }

    public function test_a_customer_name_over_128_characters_stops_before_any_change(): void
    {
        $this->group('Default', true);
        $id = $this->customer(['last_name' => str_repeat('a', 129)]);

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString("customers: 1 rows have a last_name over 128 characters; shorten them first (first id {$id})", $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_a_customer_telephone_over_32_characters_stops_before_any_change(): void
    {
        $this->group('Default', true);
        $this->customer(['phone' => str_repeat('9', 33)]);

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customers: 1 rows have a phone over 32 characters', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    // Addresses

    public function test_address_phone_becomes_telephone_and_the_country_is_copied(): void
    {
        $this->group('Default', true);
        $country = $this->country();
        $id = $this->address($this->customer(), ['phone' => '9171234567', 'country_id' => $country->id, 'is_default' => true]);

        $notes = $this->migrate();

        $row = DB::table('customer_addresses')->find($id);
        $this->assertSame('9171234567', $row->telephone);
        $this->assertSame('Philippines', $row->country);
        $this->assertSame('PH', $row->country_code);
        $this->assertNull($row->company);
        $this->assertNull($row->address_2);
        $this->assertContains('copied the country onto 1 addresses', $notes);

        // Names, street and city may now be empty.
        $this->address($this->customer(), ['first_name' => null, 'last_name' => null, 'address_1' => null, 'city' => null, 'is_default' => true]);
        $this->assertSame(2, DB::table('customer_addresses')->count());
    }

    public function test_every_customer_ends_with_exactly_one_default_address(): void
    {
        $this->group('Default', true);
        $twoDefaults = $this->customer();
        $keep = $this->address($twoDefaults, ['is_default' => true]);
        $second = $this->address($twoDefaults, ['is_default' => true]);
        $noDefault = $this->customer();
        $first = $this->address($noDefault, ['is_default' => false]);
        $this->address($noDefault, ['is_default' => false]);

        $notes = $this->migrate();

        $this->assertSame([$keep], DB::table('customer_addresses')->where('customer_id', $twoDefaults)->where('is_default', true)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$first], DB::table('customer_addresses')->where('customer_id', $noDefault)->where('is_default', true)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertContains("1 addresses were a second default for their customer and are no longer the default: ids {$second}", $notes);
        $this->assertContains("1 customers had no default address; their first address is now the default: ids {$first}", $notes);
    }

    public function test_blank_addresses_are_reported_and_kept(): void
    {
        $this->group('Default', true);
        $customer = $this->customer();
        $blank = $this->address($customer, ['first_name' => '', 'last_name' => '', 'address_1' => '', 'city' => '', 'is_default' => true]);

        $notes = $this->migrate();

        $this->assertContains("1 addresses are blank, kept as they are: ids {$blank}", $notes);
        $this->assertNotNull(DB::table('customer_addresses')->find($blank));
    }

    public function test_a_postcode_over_16_characters_stops_before_any_change(): void
    {
        $this->group('Default', true);
        $this->address($this->customer(), ['postcode' => str_repeat('1', 17)]);

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customer_addresses: 1 rows have a postcode over 16 characters', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_an_address_without_its_customer_stops_before_any_change(): void
    {
        $this->group('Default', true);
        $this->withoutForeignKeyChecks(fn () => $this->address(999));

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringContainsString('customer_addresses: 1 rows belong to a customer that does not exist', $e->getMessage());
        $this->assertSchemaUntouched();
    }

    public function test_the_report_counts_addresses_and_linked_rows(): void
    {
        $this->group('Default', true);
        $customer = $this->customer(['phone' => '09171234567']);
        $this->address($customer, ['phone' => '9171234567', 'is_default' => true]);

        $notes = $this->migrate();

        foreach (['customers with a telephone 1', 'customer_addresses 1', 'addresses with a telephone 1', 'enabled customers 1', 'wishlist_items 0', 'carts with a customer 0'] as $count) {
            $this->assertContains('before: ' . $count, $notes);
            $this->assertContains('after: ' . $count, $notes);
        }
    }

    public function test_down_refuses_while_an_address_has_a_company(): void
    {
        $this->group('Default', true);
        $this->migrate();
        $this->address($this->customer(), ['company' => 'Demo Store', 'is_default' => true]);

        $e = $this->refusal(fn () => $this->migration()->down());

        $this->assertStringContainsString('customer_addresses: 1 rows have a company, which rolling back would drop', $e->getMessage());
        $this->assertTrue(Schema::hasColumn('customers', 'telephone'));
    }

    public function test_down_refuses_while_a_customer_has_no_email(): void
    {
        $this->group('Default', true);
        $this->migrate();
        $this->customer(['email' => null]);

        $e = $this->refusal(fn () => $this->migration()->down());

        $this->assertStringContainsString('customers: 1 rows have no email, which the old schema requires', $e->getMessage());
        $this->assertTrue(Schema::hasColumn('customers', 'telephone'));
    }

    public function test_down_renames_back_and_keeps_the_values(): void
    {
        $this->group('Default', true);
        $customer = $this->customer(['phone' => '09171234567', 'is_active' => false]);
        $address = $this->address($customer, ['phone' => '9171234567', 'is_default' => true]);
        $this->migrate();

        $this->migration()->down();

        $this->assertSchemaUntouched();
        $this->assertSame('09171234567', DB::table('customers')->where('id', $customer)->value('phone'));
        $this->assertFalse((bool) DB::table('customers')->where('id', $customer)->value('is_active'));
        $this->assertSame('9171234567', DB::table('customer_addresses')->where('id', $address)->value('phone'));
    }

    /** @return array<string, mixed> */
    private function schemaSnapshot(): array
    {
        $snapshot = [];
        foreach (['customers', 'customer_addresses', 'customer_groups', 'customer_group_product', 'orders'] as $table) {
            $snapshot[$table] = [
                'columns' => array_map(fn ($c) => [$c['name'], $c['type'], $c['nullable']], Schema::getColumns($table)),
                'indexes' => array_map(fn ($i) => [$i['name'], $i['columns'], $i['unique']], Schema::getIndexes($table)),
                'keys' => array_map(fn ($k) => [$k['columns'], $k['foreign_table'], strtolower($k['on_delete'])], Schema::getForeignKeys($table)),
            ];
        }

        return $snapshot;
    }
}
