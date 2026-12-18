<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Costs\ProductCost;
use App\Support\Pricing\PriceMath;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shop a fresh install opens on.
 *
 * A store with nothing in it cannot show what it does: no category page, no
 * brand strip, no variant picker, no product card. So an install lays down a
 * small electronics catalog with its own photography, and the merchant deletes
 * it from the admin when they are ready to put their own goods in.
 *
 * Prices are in a fresh install's default currency, US dollars, at the level
 * a shop would ask for each kind of item, so a fresh store's cards, cart and
 * checkout read as real.
 *
 * The names are invented. Nothing here borrows a real maker's name or mark,
 * and the photographs carry no logo or lettering, so the demo can be shipped
 * and sold without standing on anybody's trademark.
 *
 * It runs once, into an empty catalog. A store that already holds a single
 * product of the merchant's own is left alone for good.
 */
class DemoCatalogSeeder extends Seeder
{
    /**
     * Where the tracked photography is published to, under public storage.
     *
     * Into the media library's own roots, not a folder of our own. The library
     * is a filesystem browser over an allow list (products, brands, categories,
     * blog, banners), so anything written outside those roots is invisible in
     * the picker and unpickable by the merchant: the images would show on the
     * storefront but could not be replaced or deleted from the admin.
     *
     * A demo/ subfolder inside each root keeps them together and makes them
     * one thing to delete when the merchant is ready to clear the demo out.
     * Every subfolder of a reachable root is itself reachable, and the root
     * card counts files and folders separately, so a folder holding nothing
     * but this one says so rather than promising pictures it does not have.
     */
    private const PUBLISH = [
        'products' => 'media/products/demo',
        'categories' => 'media/categories/demo',
        'brands' => 'media/brands/demo',
        // The home page's hero photograph, which the layout seeder points a
        // row background at.
        'hero' => 'media/hero',
    ];

    /** The demo's delivery option: a flat rate in the default currency, US dollars. */
    public const DELIVERY_NAME = 'Standard Delivery';

    public const DELIVERY_COST = 5.00;

    public function run(): void
    {
        $empty = ! Product::withoutGlobalScopes()->exists() && ! Category::query()->exists();

        // Publish the photographs whenever this store is one the demo belongs
        // to: either it is about to be seeded, or it was seeded before and its
        // storage has since been emptied. Public storage is not in git, so a
        // fresh checkout of an existing store arrives with the records and none
        // of the pictures, and seeding is what puts them back.
        $hasDemo = Product::withoutGlobalScopes()
            ->where('image', 'like', self::PUBLISH['products'] . '/%')
            ->exists();

        if ($empty || $hasDemo) {
            $this->publishImages();
        }

        if (! $empty) {
            $this->command?->info('Catalog is not empty, demo goods skipped.');

            return;
        }

        DB::transaction(function () {
            $brands = $this->brands();
            $categories = $this->categories();
            $this->products($brands, $categories);
            $this->menu($categories);
            $this->deliveryOption();
        });

        $this->command?->info(sprintf(
            'Demo catalog: %d products, %d categories, %d brands.',
            Product::withoutGlobalScopes()->count(),
            Category::query()->count(),
            Brand::query()->count(),
        ));
    }

    /**
     * Copy the theme-independent demo photography into public storage. Never
     * stands on a file the merchant put there, so re-running is harmless.
     */
    private function publishImages(): void
    {
        foreach (self::PUBLISH as $group => $target) {
            $from = resource_path("demo/store/{$group}");
            $to = storage_path('app/public/' . $target);

            if (! is_dir($from)) {
                continue;
            }

            is_dir($to) || @mkdir($to, 0775, true);

            foreach (glob($from . '/*.jpg') ?: [] as $file) {
                $dest = $to . '/' . basename($file);

                // Never stand on a file the merchant put there.
                if (! file_exists($dest)) {
                    @copy($file, $dest);
                }
            }
        }
    }

    private function img(string $group, string $file): string
    {
        return self::PUBLISH[$group] . "/{$file}";
    }

    /** @return array<string, Brand> */
    private function brands(): array
    {
        $out = [];

        foreach ([
            ['Aurora', 'Phones with bright displays, capable cameras and batteries that last the day, in a flagship and an everyday size.'],
            ['Northwind', 'Portable computers for people who actually carry them: thin, light and quiet.'],
            ['Lumen', 'Monitors for studios, offices and desks at home, from a screen that fits a laptop sleeve to a wide curved panel.'],
            ['Kestrel', 'Tablets that are pleasant to draw on and simple to hand to somebody else.'],
            ['Vireo', 'The small things that make the big things work: hubs, cables, earbuds, keyboards.'],
        ] as $i => [$name, $description]) {
            $out[$name] = Brand::create([
                'store_id' => 1,
                'name' => $name,
                'slug' => \Illuminate\Support\Str::slug($name),
                'description' => $description,
                'image' => $this->img('brands', strtolower($name) . '.jpg'),
                'sort_order' => $i,
                'is_active' => true,
            ]);
        }

        return $out;
    }

    /**
     * Four top level departments, with Computers holding two children so a
     * fresh install shows a nested menu rather than a flat list.
     *
     * @return array<string, Category>
     */
    private function categories(): array
    {
        $out = [];
        $sort = 0;

        $make = function (string $name, ?string $image, ?Category $parent, string $description) use (&$out, &$sort): Category {
            return $out[$name] = Category::create([
                'store_id' => 1,
                'parent_id' => $parent?->id,
                'name' => $name,
                'slug' => \Illuminate\Support\Str::slug($name),
                'description' => $description,
                'image' => $image ? $this->img('categories', $image) : null,
                'sort_order' => $sort++,
                'is_active' => true,
            ]);
        };

        $make('Phones', 'phones.jpg', null, 'Flagship and everyday phones, sold unlocked.');
        $computers = $make('Computers', 'computers.jpg', null, 'Laptops and the displays to put beside them.');
        $make('Laptops', 'laptops.jpg', $computers, 'Thin, quiet machines for work that moves around.');
        $make('Monitors', 'monitors.jpg', $computers, 'Desk monitors from a sharp 27 inch to a very wide 34, and a portable screen for travel.');
        $make('Tablets', 'tablets.jpg', null, 'For drawing, reading and handing to somebody across a table.');
        $make('Accessories', 'accessories.jpg', null, 'Hubs, earbuds, keyboards and the cables that connect them.');

        return $out;
    }

    /**
     * The departments switched on for the store menu.
     *
     * A store with categories and an empty menu is a store with no way to
     * browse it. Only the top level goes in: a category in the menu opens
     * onto its own children, so Computers arrives with Laptops and Monitors
     * under it.
     *
     * @param  array<string, Category>  $categories
     */
    private function menu(array $categories): void
    {
        $ids = collect(['Phones', 'Computers', 'Tablets', 'Accessories'])
            ->filter(fn (string $name) => isset($categories[$name]))
            ->map(fn (string $name) => $categories[$name]->id);

        Category::whereIn('id', $ids)->update(['show_in_menu' => true]);

        \App\Support\NavTree::forget();
    }

    /**
     * One flat delivery rate, so the demo store can take a test order from its first
     * day: with no rate at all, checkout has no delivery option to offer and stops.
     * It goes to every address and customer group, and the merchant edits or deletes
     * it under the flat rate shipping settings.
     *
     * Only when flat rate shipping is installed (its table exists) and has no rate
     * yet, so a store's own rates are never added to.
     */
    private function deliveryOption(): void
    {
        if (! Schema::hasTable('flat_shipping_rates') || DB::table('flat_shipping_rates')->exists()) {
            return;
        }

        DB::table('flat_shipping_rates')->insert([
            'name' => self::DELIVERY_NAME,
            'cost' => self::DELIVERY_COST,
            'is_active' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, Brand>  $brands
     * @param  array<string, Category>  $categories
     */
    private function products(array $brands, array $categories): void
    {
        $rows = [
            [
                'name' => 'Aurora 15 Pro', 'brand' => 'Aurora', 'cats' => ['Phones'],
                'price' => 1199, 'cost' => 980, 'quantity' => 40, 'weight' => 0.221,
                'image' => 'phone-pro-graphite.jpg',
                'gallery' => ['phone-pro-blue.jpg', 'phone-pro-desert.jpg'],
                'views' => 1840,
                'description' => "A 6.7 inch display that stays readable outdoors, a main camera with a telephoto lens beside it, and a battery sized for a full day of use.\n\nA titanium frame keeps it light in the hand. Three colors, and storage from 256GB to 1TB.",
            ],
            [
                'name' => 'Aurora 15', 'brand' => 'Aurora', 'cats' => ['Phones'],
                'price' => 899, 'cost' => 719, 'sale' => 799, 'quantity' => 65, 'weight' => 0.171,
                'image' => 'phone-compact-pink.jpg', 'views' => 1320,
                'description' => "The same processor and the same main camera as the Pro, in a 6.1 inch body that still fits a pocket properly.\n\nThe Pro adds a telephoto lens and a larger battery.",
            ],
            [
                'name' => 'Northwind Air 13', 'brand' => 'Northwind', 'cats' => ['Laptops', 'Computers'],
                'price' => 949, 'cost' => 795, 'quantity' => 30, 'weight' => 1.24,
                'image' => 'laptop-air-13.jpg', 'views' => 1560,
                'description' => "Fanless, so it makes no noise at all, and thin enough that you stop noticing it in a bag. A battery made for a full day of work or classes.\n\nA comfortable keyboard with proper travel, and a lid that opens with one finger.",
            ],
            [
                'name' => 'Northwind Studio 14', 'brand' => 'Northwind', 'cats' => ['Laptops', 'Computers'],
                'price' => 1599, 'cost' => 1285, 'sale' => 1439, 'quantity' => 18, 'weight' => 1.55,
                'image' => 'laptop-pro-14.jpg', 'gallery' => ['laptop-closed-stack.jpg'], 'views' => 2100,
                'description' => "For work that renders, compiles or exports, with cooling sized to keep it fast through long jobs rather than a short burst.\n\nThree USB-C ports, a card reader and a headphone jack, so most of what you plug in needs no adapter.",
            ],
            [
                'name' => 'Lumen 27 inch 4K Display', 'brand' => 'Lumen', 'cats' => ['Monitors', 'Computers'],
                'price' => 449, 'cost' => 335, 'quantity' => 44, 'weight' => 6.1,
                'image' => 'monitor-27-4k.jpg', 'views' => 980,
                'description' => "A sharp 27 inch 4K panel with wide color coverage, for photo editing, design and everyday work.\n\nOne USB-C cable carries picture, data and power, so a laptop needs nothing else on the desk.",
            ],
            [
                'name' => 'Lumen 34 inch Ultrawide', 'brand' => 'Lumen', 'cats' => ['Monitors', 'Computers'],
                'price' => 699, 'cost' => 539, 'quantity' => 22, 'weight' => 8.4,
                'image' => 'monitor-34-ultrawide.jpg', 'views' => 1240,
                'description' => "The width of two monitors without the bezel down the middle. Gently curved, so the far edges are the same distance from you as the center.\n\nSplits into two independent inputs side by side when you need a second machine on screen.",
            ],
            [
                'name' => 'Lumen Go 15 inch Portable', 'brand' => 'Lumen', 'cats' => ['Monitors', 'Computers'],
                'price' => 229, 'cost' => 157, 'sale' => 189, 'quantity' => 50, 'weight' => 0.79,
                'image' => 'monitor-portable.jpg', 'views' => 640,
                'description' => "A second screen that lives in a laptop sleeve. One cable, no power brick, and a cover that folds into a stand.\n\nBright enough for a hotel desk, and it turns to portrait for reading long documents.",
            ],
            [
                'name' => 'Kestrel Tab 11 Pro', 'brand' => 'Kestrel', 'cats' => ['Tablets'],
                'price' => 799, 'cost' => 659, 'quantity' => 26, 'weight' => 0.466,
                'image' => 'tablet-pro-11.jpg', 'gallery' => ['tablet-keyboard-case.jpg'], 'views' => 1450,
                'description' => "A 120Hz screen that makes a stylus feel like it is leaving ink rather than reporting a position. Laminated, so the nib meets the line.\n\nTakes the keyboard case and becomes a small laptop when you need to answer email properly.",
            ],
            [
                'name' => 'Kestrel Tab Air', 'brand' => 'Kestrel', 'cats' => ['Tablets'],
                'price' => 499, 'cost' => 409, 'quantity' => 38, 'weight' => 0.462,
                'image' => 'tablet-stylus.jpg', 'views' => 870,
                'description' => "The tablet most households actually want: light, fast enough for everything except professional video, and happy to be handed to a child.\n\nSupports the same stylus as the Pro.",
            ],
            [
                'name' => 'Vireo Buds Pro', 'brand' => 'Vireo', 'cats' => ['Accessories'],
                'price' => 159, 'cost' => 85, 'sale' => 129, 'quantity' => 120, 'weight' => 0.061,
                'image' => 'earbuds-case.jpg', 'views' => 2260,
                'description' => "Noise canceling you can turn down rather than only off, and a transparency mode for hearing the room around you.\n\nThe charging case tops the buds up between listens, so they last through a day out.",
            ],
            [
                'name' => 'Vireo USB-C Hub', 'brand' => 'Vireo', 'cats' => ['Accessories'],
                'price' => 69, 'cost' => 32, 'quantity' => 200, 'weight' => 0.098,
                'image' => 'hub-usbc.jpg', 'views' => 1130,
                'description' => "HDMI, two USB-A, a card reader and pass-through charging, in a machined aluminum body.\n\nThe cable is short on purpose, so the hub sits next to the laptop rather than hanging off it.",
            ],
            [
                'name' => 'Vireo Keys and Mouse', 'brand' => 'Vireo', 'cats' => ['Accessories'],
                'price' => 99, 'cost' => 48, 'quantity' => 85, 'weight' => 0.62,
                'image' => 'keyboard-mouse-set.jpg', 'views' => 720,
                'description' => "A low profile keyboard and a slim mouse that pair to three machines at once and switch between them with one key.\n\nBoth are rechargeable, so there are no batteries to replace.",
            ],
        ];

        foreach ($rows as $i => $row) {
            $product = Product::withoutGlobalScopes()->create([
                'store_id' => 1,
                'name' => $row['name'],
                'slug' => \Illuminate\Support\Str::slug($row['name']),
                'sku' => 'DEMO-' . str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'brand_id' => $brands[$row['brand']]->id,
                'description' => $row['description'],
                'price' => $row['price'],
                // What the store paid for it. A store run without an ERP
                // keeps its costs here, so figures built on cost have
                // something believable to show from the first day.
                'cost_amount' => $row['cost'],
                'quantity' => $row['quantity'],
                'weight' => $row['weight'],
                'weight_unit' => 'kg',
                'image' => $this->img('products', $row['image']),
                'is_active' => true,
                'track_stock' => true,
                // Newest first in the order they are listed, so "just landed"
                // and "most viewed" are not the same twelve cards twice.
                'date_available' => now()->subDays($i),
                'views' => $row['views'],
                'sort_order' => $i,
            ]);
            // A seeder can run with model events switched off, which skips the hook that works
            // out the unit cost, so it is worked out here.
            app(ProductCost::class)->refresh($product);

            $product->categories()->sync(array_map(fn ($c) => $categories[$c]->id, $row['cats']));

            foreach (array_values($row['gallery'] ?? []) as $n => $file) {
                DB::table('product_images')->insert([
                    'product_id' => $product->id,
                    'path' => $this->img('products', $file),
                    'sort_order' => $n,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if (! empty($row['sale'])) {
                DB::table('product_specials')->insert([
                    'product_id' => $product->id,
                    'price_type' => 'fixed',
                    'value' => $row['sale'],
                    'starts_at' => null,
                    // A sale needs an end date; a year keeps the demo sale visible.
                    'ends_at' => now()->addYear()->format('Y-m-d H:i:s'),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($row['name'] === 'Aurora 15 Pro') {
                $this->variants($product);
            }
        }
    }

    /**
     * The one product that shows the variant picker doing real work: three
     * colors against three capacities, nine combinations, each with its own
     * stock and its own photograph for the color it is.
     */
    private function variants(Product $product): void
    {
        $colors = [
            'Graphite' => 'phone-pro-graphite.jpg',
            'Blue' => 'phone-pro-blue.jpg',
            'Desert' => 'phone-pro-desert.jpg',
        ];
        // Capacity is what costs money; the color is free.
        $storage = ['256GB' => 0, '512GB' => 100, '1TB' => 300];
        // What each capacity adds to the store's cost, below what it adds to the price.
        $storageCost = ['256GB' => 0, '512GB' => 80, '1TB' => 245];

        $colorType = DB::table('variant_types')->insertGetId([
            'product_id' => $product->id, 'name' => 'Color', 'sort_order' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $storageType = DB::table('variant_types')->insertGetId([
            'product_id' => $product->id, 'name' => 'Storage', 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $colorValue = [];
        foreach (array_keys($colors) as $n => $name) {
            $colorValue[$name] = DB::table('variant_type_values')->insertGetId([
                'variant_type_id' => $colorType, 'value' => $name, 'sort_order' => $n,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $storageValue = [];
        foreach (array_keys($storage) as $n => $name) {
            $storageValue[$name] = DB::table('variant_type_values')->insertGetId([
                'variant_type_id' => $storageType, 'value' => $name, 'sort_order' => $n,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $n = 0;

        foreach ($colors as $color => $file) {
            foreach ($storage as $size => $modifier) {
                $variantId = DB::table('product_variants')->insertGetId([
                    'product_id' => $product->id,
                    'sku' => sprintf('DEMO-001-%s-%s', strtoupper(substr($color, 0, 2)), rtrim($size, 'GBTB')),
                    // Both columns are stored: price is what the variant costs,
                    // price_modifier is its distance from the product's base.
                    // The admin form writes the pair the same way.
                    'price' => (float) $product->price + $modifier,
                    'price_modifier' => $modifier,
                    // Each Variation carries its own cost: the product's, plus what its
                    // capacity adds. The product holds none once it has Variations.
                    'cost_amount' => PriceMath::formatUnits(PriceMath::units((string) $product->cost_amount) + PriceMath::units($storageCost[$size])),
                    // Deliberately uneven, so the demo shows a variant picker
                    // with something actually out of stock in it.
                    'quantity' => $size === '1TB' && $color === 'Desert' ? 0 : 12 - $n,
                    'image' => $this->img('products', $file),
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('product_variant_values')->insert([
                    ['product_variant_id' => $variantId, 'variant_type_value_id' => $colorValue[$color]],
                    ['product_variant_id' => $variantId, 'variant_type_value_id' => $storageValue[$size]],
                ]);

                $n++;
            }
        }

        $product->update(['has_variants' => true]);

        // The Variations were written around the model, so their unit costs are worked out
        // here, and the product's own cost is cleared.
        app(ProductCost::class)->refresh($product);
    }
}
