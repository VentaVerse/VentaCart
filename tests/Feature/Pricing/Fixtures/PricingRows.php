<?php

namespace Tests\Feature\Pricing\Fixtures;

use Illuminate\Support\Facades\DB;

/**
 * Per app: each app writes its own version of this fixture, over its own tables. The shared
 * tests only call these methods, so they never name an app's table or column.
 *
 * Every method takes and gives keys as ints.
 *
 *   product(string $price = '1000.00', string $sku = 'DEMO-001'): int
 *       a product with that price and no Variations
 *   variation(int $product, string $price, bool $enabled = true, string $sku = 'DEMO-001-RED'): int
 *       a Variation of that product at that price; a disabled one cannot be bought
 *   group(string $name, bool $default = false): int
 *       a customer group; a default one takes the default from the current one
 *
 * A Variation is labelled by its SKU when it has no name of its own.
 */
final class PricingRows
{
    private static int $sequence = 0;

    public static function product(string $price = '1000.00', string $sku = 'DEMO-001'): int
    {
        $n = ++self::$sequence;

        return DB::table('products')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Product '.$n, 'slug' => 'demo-product-'.$n,
            'sku' => $sku, 'price' => $price, 'quantity' => 10, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function variation(int $product, string $price, bool $enabled = true, string $sku = 'DEMO-001-RED'): int
    {
        $productPrice = (string) DB::table('products')->where('id', $product)->value('price');
        DB::table('products')->where('id', $product)->update(['has_variants' => true]);

        return DB::table('product_variants')->insertGetId([
            'product_id' => $product, 'sku' => $sku, 'price' => $price,
            'price_modifier' => round((float) $price - (float) $productPrice, 2),
            'quantity' => 10, 'is_active' => $enabled,
            'created_at' => now(), 'updated_at' => now(),
        ]);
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

    private static function store(): int
    {
        $id = DB::table('stores')->orderBy('id')->value('id');

        return (int) ($id ?? DB::table('stores')->insertGetId([
            'code' => 'demo', 'name' => 'Demo Store', 'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}
