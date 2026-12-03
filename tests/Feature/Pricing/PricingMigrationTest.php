<?php

namespace Tests\Feature\Pricing;

use App\Models\Store;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The move of specials and quantity discounts onto the shared pricing schema. Each test
 * restores the old schema with the migration's own down(), writes rows in the old shape and
 * runs up() over them.
 */
class PricingMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_01_120000_converge_specials_and_discounts';

    private Store $store;

    protected function setUp(): void
    {
        // Each test starts from a freshly migrated database (see tearDown).
        RefreshDatabaseState::$migrated = false;

        parent::setUp();
        config(['app.timezone' => 'Asia/Manila']);

        $this->store = Store::query()->orderBy('id')->first()
            ?? Store::create(['code' => 'test', 'name' => 'Demo Store']);

        $this->migration()->down();
    }

    /**
     * No wrapping transaction: SQLite cannot switch foreign keys off inside one, so rebuilding
     * a table there would cascade into the tables that point at it. The tables are dropped
     * after each test instead, and the next test migrates a clean database.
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
        return require database_path('migrations/'.self::MIGRATION.'.php');
    }

    /** Runs up() and returns what it reported. */
    private function migrate(): array
    {
        $migration = $this->migration();
        $migration->up();

        return $migration->notes;
    }

    private function refusal(callable $run): RuntimeException
    {
        try {
            $run();
        } catch (RuntimeException $e) {
            return $e;
        }

        $this->fail('The migration did not refuse.');
    }

    private function product(string $price = '1000.00', string $sku = 'DEMO-001'): int
    {
        return DB::table('products')->insertGetId([
            'store_id' => $this->store->id, 'name' => 'Demo Kettle '.$sku, 'slug' => strtolower($sku),
            'sku' => $sku, 'price' => $price, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function variant(int $product, string $price, string $sku, bool $active = true): int
    {
        return DB::table('product_variants')->insertGetId([
            'product_id' => $product, 'sku' => $sku, 'price' => $price, 'price_modifier' => 0,
            'quantity' => 5, 'is_active' => $active, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function group(string $name, bool $default = false): int
    {
        return DB::table('customer_groups')->insertGetId([
            'store_id' => $this->store->id, 'name' => $name, 'is_default' => $default,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function oldSpecial(int $product, array $attributes = []): int
    {
        return DB::table('product_specials')->insertGetId($attributes + [
            'product_id' => $product, 'price_type' => 'fixed', 'value' => '800.00',
            'date_start' => null, 'date_end' => '2099-12-31 23:59:59',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function oldDiscount(int $product, ?int $group, array $attributes = []): int
    {
        return DB::table('product_discounts')->insertGetId($attributes + [
            'product_id' => $product, 'customer_group_id' => $group, 'quantity' => 1,
            'price_type' => 'fixed', 'value' => '900.00',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function onDelete(string $table, string $column): ?string
    {
        foreach (Schema::getForeignKeys($table) as $key) {
            if ($key['columns'] === [$column]) {
                return strtolower((string) $key['on_delete']);
            }
        }

        return null;
    }

    public function test_down_restores_the_old_shape(): void
    {
        $this->assertTrue(Schema::hasColumns('product_specials', ['date_start', 'date_end']));
        $this->assertFalse(Schema::hasColumn('product_specials', 'starts_at'));
        $this->assertFalse(Schema::hasColumn('product_specials', 'customer_group_id'));
        $this->assertTrue(Schema::hasColumn('product_discounts', 'quantity'));
        $this->assertFalse(Schema::hasColumn('product_discounts', 'variation_id'));
        $this->assertFalse(Schema::hasColumn('order_products', 'price_source'));
        $this->assertTrue(Schema::hasIndex('product_specials', 'ps_product_dates_index'));
        $this->assertTrue(Schema::hasIndex('product_discounts', 'pd_product_group_quantity_index'));
        $this->assertSame('cascade', $this->onDelete('product_discounts', 'customer_group_id'));
    }

    public function test_the_schema_reaches_the_shared_shape(): void
    {
        $notes = $this->migrate();

        $this->assertTrue(Schema::hasColumns('product_specials', ['variation_id', 'customer_group_id', 'starts_at', 'ends_at', 'created_by', 'created_by_name']));
        $this->assertFalse(Schema::hasColumn('product_specials', 'date_start'));
        $this->assertTrue(Schema::hasColumns('product_discounts', ['variation_id', 'min_quantity', 'created_by', 'created_by_name']));
        $this->assertFalse(Schema::hasColumn('product_discounts', 'quantity'));
        $this->assertTrue(Schema::hasColumns('order_products', ['regular_price', 'price_source', 'price_rule_id']));

        $this->assertTrue(Schema::hasIndex('product_specials', 'product_specials_lookup_index'));
        $this->assertTrue(Schema::hasIndex('product_specials', 'product_specials_group_index'));
        $this->assertTrue(Schema::hasIndex('product_specials', 'product_specials_ends_at_index'));
        $this->assertFalse(Schema::hasIndex('product_specials', 'ps_product_dates_index'));
        $this->assertTrue(Schema::hasIndex('product_discounts', 'product_discounts_lookup_index'));
        $this->assertFalse(Schema::hasIndex('product_discounts', 'pd_product_group_quantity_index'));

        $this->assertSame('restrict', $this->onDelete('product_specials', 'customer_group_id'));
        $this->assertSame('restrict', $this->onDelete('product_discounts', 'customer_group_id'));
        $this->assertSame('cascade', $this->onDelete('product_specials', 'variation_id'));
        $this->assertSame('cascade', $this->onDelete('product_discounts', 'variation_id'));
        $this->assertSame('set null', $this->onDelete('product_specials', 'created_by'));

        $product = $this->product();
        DB::table('product_specials')->insert(['product_id' => $product, 'price_type' => 'fixed', 'value' => '1.2345', 'ends_at' => null]);
        $this->assertSame('1.2345', number_format((float) DB::table('product_specials')->value('value'), 4, '.', ''));

        $this->assertContains('rows match', $notes);
    }

    public function test_rows_keep_their_ids_and_values_and_prices_match(): void
    {
        $retail = $this->group('Retail', true);
        $reseller = $this->group('Reseller');
        $product = $this->product('1000.00');
        $this->variant($product, '1200.00', 'DEMO-001-L');
        $this->variant($product, '800.00', 'DEMO-001-S', false);
        $special = $this->oldSpecial($product, ['price_type' => 'percent', 'value' => '10.00', 'date_start' => '2026-01-01 00:00:00', 'date_end' => '2099-12-31 21:30:00']);
        $ended = $this->oldSpecial($product, ['value' => '500.00', 'date_start' => '2020-01-01 00:00:00', 'date_end' => '2020-01-31 23:59:59']);
        $discount = $this->oldDiscount($product, $reseller, ['quantity' => 5, 'value' => '850.00']);
        $this->oldDiscount($product, null, ['quantity' => 1, 'price_type' => 'percent', 'value' => '5.00']);

        $notes = $this->migrate();

        $row = DB::table('product_specials')->find($special);
        $this->assertSame('2026-01-01 00:00:00', substr((string) $row->starts_at, 0, 19));
        $this->assertSame('2099-12-31 21:30:00', substr((string) $row->ends_at, 0, 19));
        $this->assertNull($row->customer_group_id);
        $this->assertNull($row->variation_id);
        $this->assertNotNull(DB::table('product_specials')->find($ended));
        $this->assertSame(5, (int) DB::table('product_discounts')->where('id', $discount)->value('min_quantity'));
        $this->assertSame($reseller, (int) DB::table('product_discounts')->where('id', $discount)->value('customer_group_id'));

        $this->assertContains('rows match', $notes);
        $checked = collect($notes)->first(fn (string $note) => str_starts_with($note, 'prices match'));
        // The product row and its one buyable Variation, for two groups and none, at 1 and 5.
        $this->assertSame('prices match: 12 checked', $checked);
        $this->assertNotNull($retail);
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $product = $this->product();
        $this->oldSpecial($product);
        $this->oldDiscount($product, null);
        $this->migrate();
        $before = [DB::table('product_specials')->get()->all(), DB::table('product_discounts')->get()->all()];

        $notes = $this->migrate();

        $this->assertEquals($before, [DB::table('product_specials')->get()->all(), DB::table('product_discounts')->get()->all()]);
        $this->assertContains('rows match', $notes);
    }

    public function test_a_half_centavo_rounded_up_by_the_exact_math_moves_and_is_listed(): void
    {
        // 1.70 less 15 percent is 1.445. Exact money rounds it half up to 1.45; the old float
        // rule gave 1.44 where the float lands just below the half, and 1.45 where it does not.
        $product = $this->product('1.70', 'DEMO-002');
        $this->oldDiscount($product, null, ['price_type' => 'percent', 'value' => '15.00']);
        $floatGave = number_format(round(1.70 * (1 - 15.00 / 100), 2), 2, '.', '');

        $notes = $this->migrate();

        $this->assertTrue(Schema::hasColumn('product_discounts', 'min_quantity'));
        $this->assertContains('rows match', $notes);
        $this->assertNotNull(collect($notes)->first(fn (string $note) => str_starts_with($note, 'prices match')));
        if ($floatGave === '1.44') {
            $this->assertContains('1 prices rise by one centavo, a half centavo now rounded up:', $notes);
            $this->assertContains('  DEMO-002, group none, quantity 1: 1.44 before, 1.45 after', $notes);
        } else {
            $this->assertEmpty(collect($notes)->filter(fn (string $note) => str_contains($note, 'rise by one centavo')));
        }
    }

    public function test_only_a_rise_of_exactly_one_centavo_counts_as_rounding(): void
    {
        $migration = $this->migration();

        $this->assertTrue($migration->roundedUpByOneCentavo('1.44', '1.45'));
        $this->assertTrue($migration->roundedUpByOneCentavo('99.99', '100.00'));
        $this->assertFalse($migration->roundedUpByOneCentavo('1.45', '1.44'), 'a price that would fall');
        $this->assertFalse($migration->roundedUpByOneCentavo('1.44', '1.46'), 'a rise of two centavos');
        $this->assertFalse($migration->roundedUpByOneCentavo('1.44', '1.44'));
    }

    public function test_a_rule_naming_a_missing_group_is_refused_before_any_change(): void
    {
        $product = $this->product();
        Schema::disableForeignKeyConstraints();
        $id = $this->oldDiscount($product, 999);
        Schema::enableForeignKeyConstraints();

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertSame("product_discounts: 1 rows name a customer group that does not exist (first id {$id}).", $e->getMessage());
        $this->assertTrue(Schema::hasColumn('product_discounts', 'quantity'));
    }

    public function test_a_table_with_both_old_and_new_columns_is_refused(): void
    {
        Schema::table('product_specials', fn ($table) => $table->dateTime('starts_at')->nullable());

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringStartsWith('product_specials: has both date_start and starts_at', $e->getMessage());
    }

    public function test_overlapping_specials_and_repeated_discount_keys_are_reported_not_refused(): void
    {
        $product = $this->product('1000.00', 'DEMO-003');
        $first = $this->oldSpecial($product, ['value' => '800.00', 'date_end' => '2099-06-30 23:59:59']);
        $second = $this->oldSpecial($product, ['value' => '850.00', 'date_start' => '2099-06-01 00:00:00']);
        $this->oldDiscount($product, null, ['value' => '900.00']);
        $repeat = $this->oldDiscount($product, null, ['value' => '950.00']);

        $notes = $this->migrate();

        $this->assertContains("DEMO-003 has specials in overlapping windows (ids {$second}); the lowest price still wins", $notes);
        $this->assertContains('DEMO-003 has 2 discounts for every group from quantity 1 (first id '.($repeat - 1).'); the lowest price still wins', $notes);
        $this->assertSame(2, DB::table('product_specials')->where('product_id', $product)->count());
        $this->assertNotNull($first);
    }

    public function test_deleting_a_group_a_discount_names_is_refused(): void
    {
        $reseller = $this->group('Reseller');
        $this->oldDiscount($this->product(), $reseller);
        $this->migrate();

        $this->expectException(QueryException::class);

        DB::table('customer_groups')->where('id', $reseller)->delete();
    }

    public function test_down_refuses_what_the_old_schema_cannot_hold(): void
    {
        $group = $this->group('Reseller');
        $product = $this->product();
        $this->migrate();

        $cases = [
            ['product_specials', ['customer_group_id' => $group], 'are for one customer group'],
            ['product_specials', ['ends_at' => null], 'have no end'],
            ['product_specials', ['created_by_name' => 'Juan Dela Cruz'], 'record who wrote them'],
            ['product_specials', ['value' => '10.1234'], 'more than 2 decimal places'],
        ];
        foreach ($cases as [$table, $values, $message]) {
            $id = DB::table($table)->insertGetId($values + ['product_id' => $product, 'price_type' => 'fixed', 'value' => '10.00', 'ends_at' => '2099-12-31 23:59:59']);

            $e = $this->refusal(fn () => $this->migration()->down());
            $this->assertStringContainsString($message, $e->getMessage());

            DB::table($table)->where('id', $id)->delete();
        }

        $order = DB::table('orders')->insertGetId(['store_id' => $this->store->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'total' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('order_products')->insert(['order_id' => $order, 'name' => 'Demo', 'price' => 10, 'quantity' => 1, 'total' => 10, 'price_source' => 'special']);

        $e = $this->refusal(fn () => $this->migration()->down());
        $this->assertStringContainsString('have a price_source', $e->getMessage());
        $this->assertTrue(Schema::hasColumn('product_specials', 'starts_at'));
    }

    public function test_down_after_a_clean_move_restores_the_rows(): void
    {
        $product = $this->product();
        $special = $this->oldSpecial($product, ['date_start' => '2026-02-01 00:00:00']);
        $discount = $this->oldDiscount($product, null, ['quantity' => 3]);
        $this->migrate();

        $this->migration()->down();

        $this->assertSame('2026-02-01 00:00:00', substr((string) DB::table('product_specials')->where('id', $special)->value('date_start'), 0, 19));
        $this->assertSame(3, (int) DB::table('product_discounts')->where('id', $discount)->value('quantity'));
        $this->assertFalse(Schema::hasColumn('order_products', 'regular_price'));
    }
}
