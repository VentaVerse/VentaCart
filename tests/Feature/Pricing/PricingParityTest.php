<?php

namespace Tests\Feature\Pricing;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The shared pricing files are copied byte for byte between apps, so they may name nothing that
 * belongs to one app: no app class, no admin route, no permission lookup, no store column and no
 * app table or column. They authorize only with products.create and products.edit, and reach
 * every model through PriceModels and every catalog price through PricedCatalog.
 */
class PricingParityTest extends TestCase
{
    private const ABILITIES = ['products.create', 'products.edit'];

    /** Names of app code or app data no shared file may contain, matched without case. */
    private const FORBIDDEN = [
        'App\\Models', 'App\\Http', 'App\\Services', 'App\\Providers',
        'hasPermission', 'hasRole', 'isSuperAdmin', 'role_id',
        'is_active', 'product_variants', "'products'", "'users'", 'store_id',
        "'admin.", '"admin.', 'x-admin.', 'admin.page',
    ];

    /** @return list<string> the shared source files, relative to the app root */
    public static function sharedFiles(): array
    {
        return collect(File::allFiles(app_path('Support/Pricing')))
            ->map(fn ($file) => 'app/Support/Pricing/'.str_replace('\\', '/', $file->getRelativePathname()))
            ->merge(collect(File::allFiles(resource_path('views/admin/pricing')))
                ->map(fn ($file) => 'resources/views/admin/pricing/'.$file->getRelativePathname()))
            ->push('resources/js/admin/price-rows.js')
            ->sort()->values()->all();
    }

    public function test_the_shared_set_is_present(): void
    {
        $files = self::sharedFiles();

        foreach ([
            'app/Support/Pricing/PriceModels.php', 'app/Support/Pricing/PricingServiceProvider.php',
            'app/Support/Pricing/Contracts/PricedCatalog.php', 'app/Support/Pricing/DateWindow.php',
            'app/Support/Pricing/PriceMath.php', 'app/Support/Pricing/PriceCandidate.php',
            'app/Support/Pricing/ResolvedPrice.php', 'app/Support/Pricing/PriceResolver.php',
            'app/Support/Pricing/PriceListScope.php', 'app/Support/Pricing/PricingRules.php',
            'app/Support/Pricing/PricingWriter.php', 'app/Support/Pricing/PriceRulesChange.php',
            'app/Support/Pricing/PriceMatrix.php', 'app/Support/Pricing/PriceMatrixLowered.php',
            'app/Support/Pricing/Events/PriceRulesChanged.php', 'app/Support/Pricing/Models/ProductSpecial.php',
            'app/Support/Pricing/Models/ProductDiscount.php', 'app/Support/Pricing/Http/PricingForm.php',
            'app/Support/Pricing/Console/CheckPricingCommand.php',
            'resources/views/admin/pricing/tab.blade.php', 'resources/views/admin/pricing/special-row.blade.php',
            'resources/views/admin/pricing/discount-row.blade.php', 'resources/views/admin/pricing/pays.blade.php',
            'resources/js/admin/price-rows.js',
        ] as $expected) {
            $this->assertContains($expected, $files);
        }
    }

    public function test_no_shared_file_names_app_code_or_app_data(): void
    {
        foreach (self::sharedFiles() as $path) {
            $source = File::get(base_path($path));

            foreach (self::FORBIDDEN as $name) {
                $this->assertFalse(stripos($source, $name) !== false, "{$path} names {$name}.");
            }

            preg_match_all('/^use (App\\\\[^;]+);/m', $source, $imports);
            foreach ($imports[1] as $import) {
                $this->assertStringStartsWith('App\\Support\\Pricing\\', $import, "{$path} imports {$import}.");
            }

            preg_match_all('/App\\\\[A-Za-z\\\\]+/', $source, $classes);
            foreach ($classes[0] as $class) {
                $this->assertTrue(str_starts_with($class, 'App\\Support\\Pricing'), "{$path} names {$class}.");
            }

            $this->assertDoesNotMatchRegularExpression('/(?<![>:\w$])route\(/', $source, "{$path} calls route().");
            $this->assertDoesNotMatchRegularExpression('/(?<![\w$>])money\(/', $source, "{$path} calls an app's money helper.");
        }
    }

    public function test_the_shared_files_ask_only_the_product_abilities(): void
    {
        foreach (self::sharedFiles() as $path) {
            preg_match_all("/['\"]([a-z][a-z_-]*\\.(?:view|edit|create|delete|manage|update))['\"]/", File::get(base_path($path)), $found);
            foreach ($found[1] as $ability) {
                $this->assertContains($ability, self::ABILITIES, "{$path} asks {$ability}.");
            }
        }
    }

    public function test_the_config_keeps_the_shared_shape(): void
    {
        $config = require config_path('pricing.php');

        $this->assertSame(['models', 'guard', 'special_end_required', 'allow_zero_price', 'max_rules_per_list', 'summary'], array_keys($config));
        $this->assertSame(['product', 'variation', 'customer_group', 'product_special', 'product_discount', 'user'], array_keys($config['models']));
        $this->assertSame(['tiers', 'cells'], array_keys($config['summary']));
    }
}
