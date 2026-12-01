<?php

namespace Tests\Feature\Costs\Fixtures;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Per app: each app writes its own version of this fixture, over its own tables. The shared
 * tests only call these methods, so they never name an app's table or column.
 *
 * Every method takes and gives keys as ints. $cost holds any of cost_amount, cost_percentage and
 * cost_additional; product() and variation() write through the app's models, as a save would.
 *
 *   product(string $price = '1000.00', array $cost = [], string $sku = 'DEMO-001'): int
 *       a product with that price and no Variations
 *   variation(int $product, string $price, array $cost = [], string $sku = 'DEMO-001-RED', bool $enabled = true): int
 *       a Variation of that product at that price; the product is marked as having Variations
 *       but its own row is left as it was
 *   model(string $kind, int $id): Model
 *       a fresh copy of a 'product' or 'variation' row
 *   setPrice(string $kind, int $id, string $price): void
 *       changes a price around the models, as a bulk import would, so no unit cost follows it
 */
final class CostRows
{
    private static int $sequence = 0;

    /** @param  array<string, string|null>  $cost */
    public static function product(string $price = '1000.00', array $cost = [], string $sku = 'DEMO-001'): int
    {
        $n = ++self::$sequence;

        return (int) Product::withoutGlobalScopes()->create([
            'store_id' => self::store(), 'name' => 'Demo Product '.$n, 'slug' => 'demo-product-'.$n,
            'sku' => $sku, 'price' => $price, 'quantity' => 10, 'is_active' => true,
            ...$cost,
        ])->getKey();
    }

    /** @param  array<string, string|null>  $cost */
    public static function variation(int $product, string $price, array $cost = [], string $sku = 'DEMO-001-RED', bool $enabled = true): int
    {
        $productPrice = (string) DB::table('products')->where('id', $product)->value('price');
        DB::table('products')->where('id', $product)->update(['has_variants' => true]);

        $variation = new ProductVariant([
            'product_id' => $product, 'sku' => $sku, 'price' => $price,
            'price_modifier' => round((float) $price - (float) $productPrice, 2),
            'quantity' => 10, 'is_active' => $enabled,
        ]);
        // The shared shape carries a share of the price on a Variation too; the store's form
        // never writes one, so it is set here rather than made fillable.
        foreach ($cost as $column => $value) {
            $variation->setAttribute($column, $value);
        }
        $variation->save();

        return (int) $variation->getKey();
    }

    public static function model(string $kind, int $id): Model
    {
        return match ($kind) {
            'product' => Product::withoutGlobalScopes()->findOrFail($id),
            'variation' => ProductVariant::findOrFail($id),
            default => throw new InvalidArgumentException("Unknown kind [{$kind}]."),
        };
    }

    public static function setPrice(string $kind, int $id, string $price): void
    {
        $table = match ($kind) {
            'product' => 'products',
            'variation' => 'product_variants',
            default => throw new InvalidArgumentException("Unknown kind [{$kind}]."),
        };

        DB::table($table)->where('id', $id)->update(['price' => $price]);
    }

    private static function store(): int
    {
        $id = DB::table('stores')->orderBy('id')->value('id');

        return (int) ($id ?? DB::table('stores')->insertGetId([
            'code' => 'demo', 'name' => 'Demo Store', 'created_at' => now(), 'updated_at' => now(),
        ]));
    }
}
