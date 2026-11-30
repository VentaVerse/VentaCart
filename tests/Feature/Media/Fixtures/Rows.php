<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Catalog rows that hold library paths, written plainly so a test controls every value. */
final class Rows
{
    private static int $sequence = 0;

    public static function store(): int
    {
        return (int) Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store'])->getKey();
    }

    /** @param  array<string, mixed>  $attributes */
    public static function product(array $attributes = []): Product
    {
        $n = ++self::$sequence;
        $id = DB::table('products')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Product '.$n, 'slug' => 'demo-product-'.$n,
            'price' => 1, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now(), ...$attributes,
        ]);

        return Product::withoutGlobalScopes()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function variant(array $attributes = []): ProductVariant
    {
        $n = ++self::$sequence;
        $attributes['product_id'] ??= self::product()->id;
        $id = DB::table('product_variants')->insertGetId([
            'sku' => 'DEMO-'.sprintf('%03d', $n), 'price' => 1, 'quantity' => 1,
            'created_at' => now(), 'updated_at' => now(), ...$attributes,
        ]);

        return ProductVariant::withoutGlobalScopes()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function gallery(int $productId, string $path): int
    {
        return DB::table('product_images')->insertGetId(['product_id' => $productId, 'path' => $path, 'sort_order' => 0]);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function category(array $attributes = []): Category
    {
        $n = ++self::$sequence;
        $id = DB::table('categories')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Category '.$n, 'slug' => 'demo-category-'.$n,
            'created_at' => now(), 'updated_at' => now(), ...$attributes,
        ]);

        return Category::withoutGlobalScopes()->findOrFail($id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function brand(array $attributes = []): Brand
    {
        $n = ++self::$sequence;
        $name = $attributes['name'] ?? 'Demo Brand '.$n;
        $id = DB::table('brands')->insertGetId([
            'store_id' => self::store(), 'name' => $name, 'slug' => Str::slug($name).'-'.$n,
            'created_at' => now(), 'updated_at' => now(), ...$attributes,
        ]);

        return Brand::withoutGlobalScopes()->findOrFail($id);
    }
}
