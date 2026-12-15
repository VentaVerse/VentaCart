<?php

namespace Database\Seeders;

use App\Models\Currency;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class ThemeSeeder extends Seeder
{
    public function run(): void
    {
        $activeTheme = \App\Services\ThemeService::bundled();

        // Settings
        $settings = [
            'identity' => [
                // A fresh store has no name until the admin sets one.
                'site_name' => null,
                // Filled in below, only for a store that has never had one.
                'logo' => null,
                'favicon' => null,
                'active_theme' => $activeTheme,
            ],
            'badges' => [
                'new_count' => '10',
                'hot_count' => '5',
            ],
            'filters' => [
                'price_enabled' => '1',
                'availability_enabled' => '1',
                'brand_enabled' => '1',
                'rating_enabled' => '0',
                'on_sale_enabled' => '1',
                'tags_enabled' => '1',
            ],
            'product_page' => [
                'show_ratings' => '1',
                'show_stock' => '1',
                'show_brand' => '1',
                'show_badges' => '1',
                'below_modules' => json_encode(['related', 'you_might_like', 'same_brand', 'related_articles']),
            ],
            'category_page' => [
                'products_per_page' => '12',
                'default_sort' => 'date_added',
            ],
            'blog' => [
                'posts_per_page' => '12',
                'default_view' => 'grid',
                'excerpt_length' => '150',
                'show_view_count' => '1',
                'show_related_articles' => '1',
            ],
        ];

        // firstOrCreate, NOT updateOrCreate. These are DEFAULTS, and a store
        // that has answered for itself owns that answer forever: seeders run
        // again on every upgrade, so overwriting here would reset the site
        // name, blank the logo and favicon, and throw away its answers every
        // time somebody deployed. A key the store genuinely lacks is still
        // filled, which is the whole job. Same contract the blocks below have
        // always had, and the one ScheduledTaskSeeder documents.
        // A brand new store opens wearing VentaCart's own logo and favicon.
        // The upload screen deletes the file it replaces, so the store gets a
        // copy on the public disk and the shipped original stays untouched.
        // Only a key the store has never had gets one: a store that removed
        // its logo keeps its null, the same answer-is-owned rule as below.
        foreach (['logo', 'favicon'] as $mark) {
            if (! Setting::where('group', 'identity')->where('key', $mark)->exists()) {
                $settings['identity'][$mark] = $this->shipMark($mark);
            }
        }

        foreach ($settings as $group => $items) {
            foreach ($items as $key => $value) {
                Setting::firstOrCreate(
                    ['group' => $group, 'key' => $key],
                    ['value' => $value]
                );
            }
        }

        // The store menu: a store with categories and none in its menu has no
        // way to browse it, so its top-level categories (up to six) are
        // switched on. A store that has switched any on keeps its choice.
        if (! \App\Models\Category::where('show_in_menu', true)->exists()) {
            $ids = \App\Models\Category::whereNull('parent_id')
                ->where('is_active', true)
                ->orderBy('sort_order')->orderBy('name')
                ->take(6)
                ->pluck('id');

            if ($ids->isNotEmpty()) {
                \App\Models\Category::whereIn('id', $ids)->update(['show_in_menu' => true]);
                \App\Support\NavTree::forget();
            }
        }

        // The bundled theme's starting home page list, added once per store.
        \App\Support\HomePage::addDefaults(\App\Services\ThemeService::bundled());

        // Default Currency — generic platform default. Sites that operate in
        // a different currency override STORE_CURRENCY in .env before seeding,
        // or add their own currency in admin and disable USD afterwards.
        if (Currency::count() === 0) {
            $currencyDefaults = [
                'USD' => ['name' => 'US Dollar',        'symbol' => '$'],
                'EUR' => ['name' => 'Euro',             'symbol' => '€'],
                'GBP' => ['name' => 'British Pound',    'symbol' => '£'],
                'PHP' => ['name' => 'Philippine Peso',  'symbol' => '₱'],
                'JPY' => ['name' => 'Japanese Yen',     'symbol' => '¥'],
                'AUD' => ['name' => 'Australian Dollar','symbol' => 'A$'],
                'CAD' => ['name' => 'Canadian Dollar',  'symbol' => 'C$'],
            ];
            $code = strtoupper(env('STORE_CURRENCY', 'USD'));
            $info = $currencyDefaults[$code] ?? ['name' => $code, 'symbol' => $code];

            Currency::create([
                'code' => $code,
                'name' => $info['name'],
                'symbol' => $info['symbol'],
                'rate' => 1.000000,
                'is_default' => true,
                'is_enabled' => true,
            ]);
        }
    }

    /** Copy a shipped VentaCart mark onto the public disk; its path, or null when it is missing. */
    private function shipMark(string $mark): ?string
    {
        $source = resource_path("branding/ventacart-{$mark}.png");
        if (! is_file($source)) {
            return null;
        }

        $path = "identity/ventacart-{$mark}.png";
        \Illuminate\Support\Facades\Storage::disk('public')->put($path, file_get_contents($source));

        return $path;
    }
}
