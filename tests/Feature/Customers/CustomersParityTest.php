<?php

namespace Tests\Feature\Customers;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The shared customers files are copied byte for byte between apps, so they may name nothing
 * that belongs to one app: no app class, no admin route, no permission lookup, role or
 * permission table, no store column and no app table. They authorize only with the four Gate
 * abilities of the module.
 */
class CustomersParityTest extends TestCase
{
    /** The abilities the shared code may ask. */
    private const ABILITIES = ['customers.view', 'customers.edit', 'customer-groups.view', 'customer-groups.edit'];

    /** Names of app code or app data no shared file may contain, matched without case. */
    private const FORBIDDEN = [
        'hasPermission', 'hasRole', 'isSuperAdmin', 'super-admin', 'store-manager', 'role_id',
        'App\\Models', 'App\\Http', 'App\\Services', 'App\\Providers',
        "'admin.", '"admin.', 'store_id', 'store_money',
        "'permissions'", "'roles'", "'permission_role'", "'role_permission'",
        "'stores'", "'countries'", "'settings'", "'products'", "'product_discounts'", "'product_specials'",
        "'customer_group_product'", "'coupons'", "'carts'", "'users'",
        'customer_tin', "'tin'",
    ];

    /** @return list<string> the shared source files, relative to the app root */
    public static function sharedFiles(): array
    {
        $files = collect(File::allFiles(app_path('Support/Customers')))
            ->map(fn ($file) => 'app/Support/Customers/'.str_replace('\\', '/', $file->getRelativePathname()))
            ->push('app/Support/NameSearch.php')
            ->sort()
            ->values()
            ->all();

        return $files;
    }

    public function test_the_shared_set_is_present(): void
    {
        $files = self::sharedFiles();

        foreach ([
            'app/Support/Customers/Customers.php',
            'app/Support/Customers/CustomersServiceProvider.php',
            'app/Support/Customers/CustomerRules.php',
            'app/Support/Customers/CustomerWriter.php',
            'app/Support/Customers/CustomerGroups.php',
            'app/Support/Customers/CustomerGroupUsage.php',
            'app/Support/Customers/Usage/ColumnUsage.php',
            'app/Support/Customers/Usage/JsonUsage.php',
            'app/Support/Customers/Contracts/GroupUsageSource.php',
            'app/Support/Customers/Contracts/CustomerAppFields.php',
            'app/Support/Customers/Contracts/CustomerOrders.php',
            'app/Support/Customers/NoAppFields.php',
            'app/Support/Customers/NoCustomerOrders.php',
            'app/Support/Customers/Events/CustomerSaved.php',
            'app/Support/Customers/Events/CustomerDeleted.php',
            'app/Support/Customers/Events/CustomerGroupsChanged.php',
            'app/Support/Customers/Models/Customer.php',
            'app/Support/Customers/Models/CustomerAddress.php',
            'app/Support/Customers/Models/CustomerGroup.php',
            'app/Support/NameSearch.php',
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

            // Only the shared set's own classes are imported from the app.
            preg_match_all('/^use (App\\\\[^;]+);/m', $source, $imports);
            foreach ($imports[1] as $import) {
                $this->assertTrue(
                    str_starts_with($import, 'App\\Support\\Customers\\') || $import === 'App\\Support\\NameSearch',
                    "{$path} imports {$import}.",
                );
            }

            // The route() helper would tie the file to an app's route names.
            $this->assertDoesNotMatchRegularExpression('/(?<![>:\w$])route\(/', $source, "{$path} calls route().");
        }
    }

    public function test_the_shared_files_ask_only_the_four_abilities(): void
    {
        foreach (self::sharedFiles() as $path) {
            $source = File::get(base_path($path));

            // Any quoted name shaped like an ability (area.action).
            preg_match_all("/['\"]([a-z][a-z_-]*\\.(?:view|edit|create|delete|impersonate|manage|update))['\"]/", $source, $found);
            foreach ($found[1] as $ability) {
                $this->assertContains($ability, self::ABILITIES, "{$path} asks {$ability}.");
            }
        }
    }
}
