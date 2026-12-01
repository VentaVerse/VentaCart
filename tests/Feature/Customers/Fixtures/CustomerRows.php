<?php

namespace Tests\Feature\Customers\Fixtures;

use Illuminate\Support\Facades\DB;

/**
 * Per app: each app writes its own version of this fixture, over its own tables. The shared
 * tests only call these methods, so they never name an app's table or column.
 *
 * Every method takes and gives keys as ints.
 *
 *   customer(array $core = []): int     a customer; $core holds shared columns (first_name,
 *                                       last_name, email, telephone, enabled, customer_group_id)
 *                                       over neutral defaults
 *   group(string $name, bool $default = false): int
 *                                       a customer group; a default one takes the default from
 *                                       the current one
 *   order(int $customer, ?int $group, string $total, string $placedAt): int
 *                                       an order of that customer, placed under that group
 *   discount(int $group): int           a product discount for that group, on a new product
 *   visibility(int $group): int         a product shown only to that group; gives the product
 *   customerCount(): int                how many customers there are
 *
 * The app registers usage sources under the kinds 'discounts', 'visibility', 'customers' and
 * 'orders' that count what discount(), visibility(), customer() and order() make.
 */
final class CustomerRows
{
    private static int $sequence = 0;

    public static function customer(array $core = []): int
    {
        $n = ++self::$sequence;

        return DB::table('customers')->insertGetId(array_merge([
            'store_id' => self::store(),
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => "customer{$n}@example.test",
            'enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $core));
    }

    public static function group(string $name, bool $default = false): int
    {
        if ($default) {
            DB::table('customer_groups')->where('store_id', self::store())->update(['is_default' => false]);
        }

        return DB::table('customer_groups')->insertGetId([
            'store_id' => self::store(),
            'name' => $name,
            'is_default' => $default,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function order(int $customer, ?int $group, string $total, string $placedAt): int
    {
        return DB::table('orders')->insertGetId([
            'store_id' => self::store(),
            'customer_id' => $customer,
            'customer_group_id' => $group,
            'first_name' => 'Juan',
            'last_name' => 'Dela Cruz',
            'email' => 'juan@example.test',
            'total' => $total,
            'created_at' => $placedAt,
            'updated_at' => $placedAt,
        ]);
    }

    public static function discount(int $group): int
    {
        return DB::table('product_discounts')->insertGetId([
            'product_id' => self::product(),
            'customer_group_id' => $group,
            'min_quantity' => 1,
            'price_type' => 'percent',
            'value' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function visibility(int $group): int
    {
        $product = self::product();
        DB::table('customer_group_product')->insert(['customer_group_id' => $group, 'product_id' => $product]);

        return $product;
    }

    public static function customerCount(): int
    {
        return DB::table('customers')->count();
    }

    private static function product(): int
    {
        $n = ++self::$sequence;

        return DB::table('products')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Product '.$n, 'slug' => 'demo-product-'.$n,
            'price' => 100, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private static function store(): int
    {
        return (int) DB::table('stores')->orderBy('id')->value('id');
    }
}
