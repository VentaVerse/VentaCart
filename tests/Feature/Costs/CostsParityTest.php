<?php

namespace Tests\Feature\Costs;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The shared cost files are copied byte for byte between apps, so they may name nothing that
 * belongs to one app: no app class, no admin route, no store column and no app table or flag.
 * They reach prices through the pricing module's PricedCatalog, models through PriceModels, and
 * Variations through CostedCatalog.
 */
class CostsParityTest extends TestCase
{
    /** Names of app code or app data no shared file may contain, matched without case. */
    private const FORBIDDEN = [
        'App\\Models', 'App\\Http', 'App\\Services', 'App\\Providers',
        'has_variants', 'product_variants', 'is_active', 'store_id', "'products'",
        "'admin.", '"admin.', 'x-admin.', 'hasPermission', 'role_id',
    ];

    /** @return list<string> the shared source files, relative to the app root */
    public static function sharedFiles(): array
    {
        return collect(File::allFiles(app_path('Support/Costs')))
            ->map(fn ($file) => 'app/Support/Costs/'.str_replace('\\', '/', $file->getRelativePathname()))
            ->merge(collect(File::allFiles(resource_path('views/admin/costs')))
                ->map(fn ($file) => 'resources/views/admin/costs/'.$file->getRelativePathname()))
            ->push('resources/js/admin/cost-fields.js')
            ->sort()->values()->all();
    }

    public function test_the_shared_set_is_present(): void
    {
        $files = self::sharedFiles();

        foreach ([
            'app/Support/Costs/CostsServiceProvider.php', 'app/Support/Costs/Contracts/CostedCatalog.php',
            'app/Support/Costs/CostFormula.php', 'app/Support/Costs/CostFields.php',
            'app/Support/Costs/ProductCost.php', 'app/Support/Costs/CostFigures.php',
            'app/Support/Costs/OrderLineCost.php', 'app/Support/Costs/Concerns/CostedProduct.php',
            'app/Support/Costs/Concerns/CostedVariation.php', 'app/Support/Costs/Console/CheckCostsCommand.php',
            'resources/views/admin/costs/fields.blade.php', 'resources/js/admin/cost-fields.js',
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
                $this->assertTrue(
                    str_starts_with($import, 'App\\Support\\Costs\\') || str_starts_with($import, 'App\\Support\\Pricing\\'),
                    "{$path} imports {$import}.",
                );
            }

            preg_match_all('/App\\\\[A-Za-z\\\\]+/', $source, $classes);
            foreach ($classes[0] as $class) {
                $this->assertTrue(
                    str_starts_with($class, 'App\\Support\\Costs') || str_starts_with($class, 'App\\Support\\Pricing'),
                    "{$path} names {$class}.",
                );
            }

            $this->assertDoesNotMatchRegularExpression('/(?<![>:\w$])route\(/', $source, "{$path} calls route().");
            $this->assertDoesNotMatchRegularExpression('/(?<![\w$>])money\(/', $source, "{$path} calls an app's money helper.");
        }
    }

    public function test_the_shared_files_ask_no_abilities_of_their_own(): void
    {
        foreach (self::sharedFiles() as $path) {
            preg_match_all("/['\"]([a-z][a-z_-]*\\.(?:view|edit|create|delete|manage|update))['\"]/", File::get(base_path($path)), $found);
            $this->assertSame([], $found[1], "{$path} asks an ability.");
        }
    }
}
