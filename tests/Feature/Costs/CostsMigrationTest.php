<?php

namespace Tests\Feature\Costs;

use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * The move of product and Variation costs onto the shared cost schema. Each test restores the old
 * schema with the migration's own down(), writes rows in the old shape and runs up() over them.
 */
class CostsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_01_130000_converge_product_costs';

    private Store $store;

    protected function setUp(): void
    {
        // Each test starts from a freshly migrated database (see tearDown).
        RefreshDatabaseState::$migrated = false;

        parent::setUp();

        $this->store = Store::query()->orderBy('id')->first()
            ?? Store::create(['code' => 'test', 'name' => 'Demo Store']);

        $this->migration()->down();
    }

    /**
     * No wrapping transaction: SQLite cannot switch foreign keys off inside one, so rebuilding a
     * table there would cascade into the tables that point at it.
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

    private function product(string $cost, string $sku = 'DEMO-001', bool $flag = false, string $price = '1000.00'): int
    {
        return DB::table('products')->insertGetId([
            'store_id' => $this->store->id, 'name' => 'Demo Kettle '.$sku, 'slug' => strtolower($sku),
            'sku' => $sku, 'price' => $price, 'cost' => $cost, 'has_variants' => $flag, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function variant(int $product, string $cost, string $sku, string $price = '1000.00'): int
    {
        return DB::table('product_variants')->insertGetId([
            'product_id' => $product, 'sku' => $sku, 'price' => $price, 'price_modifier' => 0,
            'cost' => $cost, 'quantity' => 5, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function orderLine(string $total): int
    {
        $order = DB::table('orders')->insertGetId([
            'store_id' => $this->store->id, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
            'shipping_first_name' => 'Juan', 'shipping_last_name' => 'Dela Cruz', 'shipping_address_1' => '1 Demo Street',
            'shipping_city' => 'Demo City', 'shipping_state' => 'Demo', 'payment_method' => 'bank_transfer',
            'subtotal' => $total, 'shipping_cost' => 0, 'total' => $total,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('order_products')->insertGetId([
            'order_id' => $order, 'name' => 'Demo Kettle', 'price' => $total, 'quantity' => 1, 'total' => $total,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A stored amount at 4 places, whatever form the driver returns it in. */
    private function amount(string $table, int $id, string $column): ?string
    {
        $value = DB::table($table)->where('id', $id)->value($column);

        return $value === null ? null : number_format((float) $value, 4, '.', '');
    }

    private function column(string $table, string $name): array
    {
        foreach (Schema::getColumns($table) as $column) {
            if ($column['name'] === $name) {
                return $column;
            }
        }

        $this->fail("{$table}.{$name} is missing.");
    }

    public function test_down_restores_the_old_shape(): void
    {
        foreach (['products', 'product_variants'] as $table) {
            $this->assertTrue(Schema::hasColumn($table, 'cost'));
            $this->assertFalse(Schema::hasColumn($table, 'cost_amount'));
            $this->assertFalse(Schema::hasColumn($table, 'unit_cost'));
            $this->assertFalse($this->column($table, 'cost')['nullable']);
        }
        $this->assertFalse(Schema::hasColumn('order_products', 'unit_cost'));
    }

    public function test_the_schema_reaches_the_shared_shape_and_ids_stay(): void
    {
        $plain = $this->product('450.00', 'DEMO-002');

        $notes = $this->migrate();

        foreach (['products', 'product_variants'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'cost'));
            $this->assertTrue(Schema::hasColumns($table, ['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost']));
            foreach (['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'] as $name) {
                $this->assertTrue($this->column($table, $name)['nullable'], "{$table}.{$name}");
            }
        }
        $this->assertTrue($this->column('order_products', 'unit_cost')['nullable']);

        $this->assertSame('450.0000', $this->amount('products', $plain, 'cost_amount'));
        $this->assertSame('450.0000', $this->amount('products', $plain, 'unit_cost'));

        // Four places now fit.
        DB::table('products')->where('id', $plain)->update(['cost_amount' => '12.3456']);
        $this->assertSame('12.3456', $this->amount('products', $plain, 'cost_amount'));

        $this->assertContains('before: products with a cost 1', $notes);
        $this->assertContains('after: products with a cost 1', $notes);
    }

    public function test_a_cost_of_zero_becomes_no_cost(): void
    {
        $product = $this->product('0.00');
        $other = $this->product('0.00', 'DEMO-002');
        $red = $this->variant($this->product('0.00', 'DEMO-003', true), '0.00', 'DEMO-003-RED');

        $notes = $this->migrate();

        $this->assertNull($this->amount('products', $product, 'cost_amount'));
        $this->assertNull($this->amount('products', $other, 'unit_cost'));
        $this->assertNull($this->amount('product_variants', $red, 'cost_amount'));
        $this->assertContains('products: 3 costs of 0 now read as no cost', $notes);
        $this->assertContains('product_variants: 1 costs of 0 now read as no cost', $notes);
    }

    public function test_a_product_cost_moves_to_its_variations_that_have_none(): void
    {
        $product = $this->product('600.00', 'DEMO-001', true);
        $red = $this->variant($product, '0.00', 'DEMO-001-RED');
        $blue = $this->variant($product, '650.00', 'DEMO-001-BLUE', '1100.00');
        $plain = $this->product('300.00', 'DEMO-002');

        $notes = $this->migrate();

        foreach (['cost_amount', 'cost_percentage', 'cost_additional', 'unit_cost'] as $column) {
            $this->assertNull($this->amount('products', $product, $column), $column);
        }
        $this->assertSame('600.0000', $this->amount('product_variants', $red, 'cost_amount'));
        $this->assertSame('600.0000', $this->amount('product_variants', $red, 'unit_cost'));
        $this->assertSame('650.0000', $this->amount('product_variants', $blue, 'unit_cost'));
        $this->assertSame('300.0000', $this->amount('products', $plain, 'unit_cost'));

        $this->assertContains('DEMO-001: cost 600.00 copied to 1 Variation (DEMO-001-RED); 1 kept its own (DEMO-001-BLUE)', $notes);
        $this->assertContains('before: product_variants with a cost 1', $notes);
        $this->assertContains('after: product_variants with a cost 2', $notes);
        $this->assertContains('after: product_variants cost sum 1250.0000', $notes);
        $this->assertContains('after: products with Variations holding a cost 0', $notes);
    }

    public function test_the_variation_rows_decide_and_flag_mismatches_are_reported(): void
    {
        // Marked as having Variations, with none: it keeps its cost.
        $flagged = $this->product('500.00', 'DEMO-001', true);
        // Has a Variation, not marked so: its cost moves down.
        $unflagged = $this->product('400.00', 'DEMO-002', false);
        $red = $this->variant($unflagged, '0.00', 'DEMO-002-RED');

        $notes = $this->migrate();

        $this->assertSame('500.0000', $this->amount('products', $flagged, 'unit_cost'));
        $this->assertNull($this->amount('products', $unflagged, 'cost_amount'));
        $this->assertSame('400.0000', $this->amount('product_variants', $red, 'unit_cost'));
        $this->assertContains('1 products are marked as having Variations but have none (first DEMO-001); they keep their own cost', $notes);
        $this->assertContains('1 products have Variations but are not marked so (first DEMO-002); their cost moves to the Variations', $notes);
    }

    public function test_order_lines_are_untouched_and_start_without_a_unit_cost(): void
    {
        $line = $this->orderLine('1250.50');

        $notes = $this->migrate();

        $this->assertNull(DB::table('order_products')->where('id', $line)->value('unit_cost'));
        $this->assertSame('1250.50', number_format((float) DB::table('order_products')->where('id', $line)->value('total'), 2, '.', ''));
        $this->assertContains("costs match: 0 Variations took their product's cost; order lines unchanged (1)", $notes);
    }

    public function test_a_second_run_finds_nothing_to_do(): void
    {
        $product = $this->product('600.00', 'DEMO-001', true);
        $red = $this->variant($product, '0.00', 'DEMO-001-RED');
        $this->product('0.00', 'DEMO-002');
        $this->migrate();

        $notes = $this->migrate();

        $this->assertSame([], array_values(array_filter($notes, fn (string $line) => str_contains($line, 'copied') || str_contains($line, 'now read as no cost'))));
        $this->assertSame('600.0000', $this->amount('product_variants', $red, 'unit_cost'));
        $this->assertNull($this->amount('products', $product, 'cost_amount'));
    }

    public function test_a_fresh_install_only_changes_the_schema(): void
    {
        $notes = $this->migrate();

        $this->assertContains('after: products with a cost 0', $notes);
        $this->assertSame([], array_values(array_filter($notes, fn (string $line) => str_contains($line, 'copied'))));
    }

    public function test_a_negative_cost_stops_the_move_before_anything_changes(): void
    {
        $id = $this->product('-5.00');

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertSame("products: 1 rows have a cost below 0 (first id {$id}).", $e->getMessage());
        $this->assertTrue(Schema::hasColumn('products', 'cost'));
    }

    public function test_a_table_part_way_to_another_shape_stops_the_move(): void
    {
        Schema::table('product_variants', fn ($table) => $table->decimal('cost_amount', 15, 4)->nullable());

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertStringStartsWith('product_variants: has both cost and cost_amount', $e->getMessage());
    }

    public function test_a_variation_without_a_product_stops_the_move(): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');
        $id = $this->variant(999, '5.00', 'DEMO-404');
        DB::statement('PRAGMA foreign_keys = ON');

        $e = $this->refusal(fn () => $this->migrate());

        $this->assertSame("product_variants: 1 rows belong to a product that does not exist (first id {$id}).", $e->getMessage());
    }

    public function test_down_puts_no_cost_back_as_zero(): void
    {
        $product = $this->product('0.00');
        $other = $this->product('450.00', 'DEMO-002');
        $this->migrate();

        $this->migration()->down();

        $this->assertFalse($this->column('products', 'cost')['nullable']);
        $this->assertSame('0.0000', $this->amount('products', $product, 'cost'));
        $this->assertSame('450.0000', $this->amount('products', $other, 'cost'));
        $this->assertFalse(Schema::hasColumn('products', 'unit_cost'));
        $this->assertFalse(Schema::hasColumn('order_products', 'unit_cost'));
    }

    public function test_down_refuses_what_the_old_schema_cannot_hold(): void
    {
        $product = $this->product('450.00');
        $this->migrate();

        $cases = [
            ['cost_percentage', '5.00', 'products: 1 rows have a cost share, which rolling back would drop'],
            ['cost_additional', '20.0000', 'products: 1 rows have an additional cost, which rolling back would drop'],
            ['cost_amount', '12.345', 'products: 1 rows have a cost with more than 2 decimal places, which the old column cannot hold'],
            ['cost_amount', '10000000000.00', 'products: 1 rows have a cost too large for the old column'],
        ];
        foreach ($cases as [$column, $value, $message]) {
            DB::table('products')->where('id', $product)->update([$column => $value]);
            $e = $this->refusal(fn () => $this->migration()->down());
            $this->assertSame("{$message} (first id {$product}).", $e->getMessage());
            DB::table('products')->where('id', $product)->update(['cost_amount' => '450.00', 'cost_percentage' => null, 'cost_additional' => null]);
        }

        $line = $this->orderLine('100.00');
        DB::table('order_products')->where('id', $line)->update(['unit_cost' => '60.0000']);
        $e = $this->refusal(fn () => $this->migration()->down());
        $this->assertSame("order_products: 1 rows have a unit cost, which rolling back would drop (first id {$line}).", $e->getMessage());
        $this->assertTrue(Schema::hasColumn('products', 'cost_amount'));
    }
}
