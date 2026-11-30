<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Brand;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Per app: each app writes its own version of this fixture, over its own catalog tables. The
 * shared tests only call these methods, so they never name a table or a column.
 *
 * Every method takes and gives keys as ints. A kind is one of 'product' (a product's main
 * picture), 'gallery' (one of a product's gallery pictures), 'variant' (a variant's picture),
 * 'category' and 'brand'. The app registers all five with MediaReferences, under the labels
 * 'products' (product, gallery and variant, owned by the product), 'categories' and 'brands'.
 *
 *   product(?string $image = null): int                a product, with its main picture
 *   gallery(int $product, string $path): int           a gallery picture of that product
 *   variant(int $product, ?string $image = null): int  a variant of that product
 *   category(?string $image = null): int               a category
 *   brand(?string $image = null): int                  a brand
 *   image(string $kind, int $key): ?string             the picture path a row holds now
 *   brandNamed(string $name): mixed                    what MediaLibrary::productFolder() takes for a brand of that name
 */
final class Rows
{
    private static int $sequence = 0;

    private const TABLES = [
        'product' => ['products', 'image'],
        'gallery' => ['product_images', 'path'],
        'variant' => ['product_variants', 'image'],
        'category' => ['categories', 'image'],
        'brand' => ['brands', 'image'],
    ];

    public static function product(?string $image = null): int
    {
        $n = ++self::$sequence;

        return DB::table('products')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Product '.$n, 'slug' => 'demo-product-'.$n,
            'price' => 1, 'quantity' => 1, 'image' => $image, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function gallery(int $product, string $path): int
    {
        return DB::table('product_images')->insertGetId(['product_id' => $product, 'path' => $path, 'sort_order' => 0]);
    }

    public static function variant(int $product, ?string $image = null): int
    {
        $n = ++self::$sequence;

        return DB::table('product_variants')->insertGetId([
            'product_id' => $product, 'sku' => 'DEMO-'.sprintf('%03d', $n), 'price' => 1, 'quantity' => 1,
            'image' => $image, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function category(?string $image = null): int
    {
        $n = ++self::$sequence;

        return DB::table('categories')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Category '.$n, 'slug' => 'demo-category-'.$n,
            'image' => $image, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function brand(?string $image = null): int
    {
        $n = ++self::$sequence;

        return DB::table('brands')->insertGetId([
            'store_id' => self::store(), 'name' => 'Demo Brand '.$n, 'slug' => 'demo-brand-'.$n,
            'image' => $image, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function image(string $kind, int $key): ?string
    {
        [$table, $column] = self::TABLES[$kind];

        return DB::table($table)->where('id', $key)->value($column);
    }

    public static function brandNamed(string $name): mixed
    {
        return new Brand(['name' => $name, 'slug' => Str::slug($name)]);
    }

    private static function store(): int
    {
        return (int) Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store'])->getKey();
    }
}
