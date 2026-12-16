<?php

namespace Tests\Feature\Extensions;

use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Some extensions took over tables that core's own migrations create. Uninstalling one drops them,
 * and installing it again has to bring back the same tables.
 */
class ReinstalledExtensionTablesTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = [
        'payment-bank-transfer' => ['bank_accounts'],
        'shipping-weight-based' => ['weight_based_methods', 'weight_based_rates', 'weight_based_method_geo_zone', 'weight_based_method_customer_group'],
        'shipping-flat-rate' => ['flat_shipping_rates'],
        'shipping-free' => ['free_shipping_rules'],
        'coupons' => ['coupons', 'coupon_restrictions', 'coupon_usages'],
        'blog' => ['blog_posts', 'blog_categories', 'blog_post_tag'],
        'reviews' => ['reviews', 'review_images', 'review_coupons'],
        'seo' => ['seo_suggestions', 'seo_reports', 'redirects', 'not_found_logs'],
    ];

    public function test_a_reinstalled_extension_has_the_columns_and_indexes_it_had(): void
    {
        $manager = app(ExtensionManager::class);

        foreach (self::TABLES as $extension => $tables) {
            $manager->install($extension);
            $before = array_map($this->shape(...), array_combine($tables, $tables));

            $manager->uninstall($extension);
            foreach ($tables as $table) {
                $this->assertFalse(Schema::hasTable($table), $table);
            }

            $manager->install($extension);
            foreach ($tables as $table) {
                $after = $this->shape($table);
                $this->assertSame($before[$table]['columns'], $after['columns'], $table);
                $this->assertSame([], array_values(array_diff($before[$table]['indexes'], $after['indexes'])), "{$table} lost an index");
            }
        }
    }

    public function test_the_update_repairs_reviews_tables_that_came_back_without_their_indexes(): void
    {
        $manager = app(ExtensionManager::class);
        $manager->install('reviews');
        Schema::table('review_coupons', fn ($table) => $table->dropUnique(['coupon_code']));
        Schema::table('reviews', fn ($table) => $table->dropUnique('reviews_platform_unique'));
        DB::table('migrations')->where('migration', 'like', '%restore_reviews_indexes')->delete();

        // Two rows already share a code, so that index has to stay away; the other comes back.
        $product = \App\Models\Product::create(['store_id' => 1, 'name' => 'Demo Pedal', 'slug' => 'demo-pedal', 'sku' => 'DEMO-001', 'price' => 10]);
        $review = DB::table('reviews')->insertGetId(['product_id' => $product->id, 'token' => 'demo', 'name' => 'Juan Dela Cruz', 'email' => 'juan@example.com', 'rating' => 5, 'status' => 'pending']);
        foreach ([1, 2] as $ignored) {
            DB::table('review_coupons')->insert(['review_id' => $review, 'coupon_code' => 'DEMO', 'discount_type' => 'fixed', 'discount_value' => 5]);
        }

        $manager->install('reviews');

        $this->assertTrue(Schema::hasIndex('reviews', ['platform', 'platform_review_id'], 'unique'));
        $this->assertFalse(Schema::hasIndex('review_coupons', ['coupon_code'], 'unique'));
    }

    public function test_store_credit_is_indexed_by_order_and_customer_together(): void
    {
        app(ExtensionManager::class)->install('store-credit');

        $this->assertTrue(Schema::hasIndex('customer_transactions', ['order_id', 'customer_id']));
        app(ExtensionManager::class)->uninstall('store-credit');
        $this->assertFalse(Schema::hasTable('customer_transactions'));
    }

    /** @return array{columns: list<string>, indexes: list<string>} */
    private function shape(string $table): array
    {
        $columns = array_map(fn (array $c) => $c['name'] . ' ' . $c['type'] . ($c['nullable'] ? ' null' : ''), Schema::getColumns($table));
        $indexes = array_map(fn (array $i) => implode(',', $i['columns']) . ($i['unique'] ? ' unique' : ''), Schema::getIndexes($table));
        sort($columns);
        sort($indexes);

        return ['columns' => $columns, 'indexes' => $indexes];
    }
}
