<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\ExtensionManager;
use App\Support\AdminPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * The "permissions" block an extension or theme declares in its manifest: its roots, sections,
 * routes, controllers and aliases; the root a package without a block gets; and the rows kept in
 * step on install, enable and uninstall.
 */
class PackagePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Route::middleware(['web', 'auth'])->prefix('admin/loyalty')->name('admin.loyalty.')->group(function () {
            Route::get('/points', [Fixtures\LoyaltyPointsController::class, 'index'])->name('points.index');
            Route::post('/points', [Fixtures\LoyaltyPointsController::class, 'store'])->name('points.store');
            Route::get('/report', fn () => 'report')->name('report');
            Route::post('/report/export', fn () => 'exported')->name('report.export');
            Route::get('/settings', fn () => 'settings')->name('settings');
            Route::get('/ledger', fn () => 'ledger')->name('ledger')->defaults('permission_key', 'loyalty/points_ledger');
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        AdminPermissions::flushRegistered();

        parent::tearDown();
    }

    /** Stand an enabled package with this manifest in for the registry. */
    private function package(array $manifest): void
    {
        $manifest += ['name' => 'loyalty', 'title' => 'Loyalty Points', 'provider' => 'Tests\\Feature\\Admin\\Permissions\\Fixtures\\LoyaltyServiceProvider'];
        $this->app->instance(ExtensionManager::class, new class($manifest) extends ExtensionManager
        {
            public function __construct(private array $manifest)
            {
            }

            public function discovered(): Collection
            {
                return collect([$this->manifest['name'] => $this->manifest]);
            }

            public function state(string $name): string
            {
                return 'enabled';
            }

            public function bootEnabled(): void
            {
            }
        });
        app(AdminPermissions::class)->forget();
    }

    private function block(): array
    {
        return [
            'sections' => ['loyalty' => ['label' => 'Loyalty', 'priority' => 100]],
            'roots' => [
                ['key' => 'points', 'label' => 'Points', 'section' => 'loyalty', 'route' => 'admin.loyalty.points.index',
                    'controllers' => ['LoyaltyPointsController']],
                ['key' => 'report', 'label' => 'Points report', 'section' => 'loyalty', 'levels' => ['view'],
                    'routes' => ['admin.loyalty.report', 'admin.loyalty.report.*']],
                ['key' => 'extensions', 'routes' => ['admin.loyalty.settings']],
            ],
            'aliases' => ['points_ledger' => 'points'],
        ];
    }

    public function test_a_block_declares_roots_sections_routes_and_controllers(): void
    {
        $this->package(['permissions' => $this->block()]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('loyalty/points.view', $permissions->requirementFor('admin.loyalty.points.index', 'GET'));
        $this->assertSame('loyalty/points.edit', $permissions->requirementFor('admin.loyalty.points.store', 'POST'));
        $this->assertSame('loyalty/report.view', $permissions->requirementFor('admin.loyalty.report', 'GET'));
        // A root that only reads: its writes stay with the Administrator.
        $this->assertNull($permissions->requirementFor('admin.loyalty.report.export', 'POST'));
        // A root with no label joins core's.
        $this->assertSame('extensions.view', $permissions->requirementFor('admin.loyalty.settings', 'GET'));
        // A route default naming the old key follows the alias.
        $this->assertSame('loyalty/points.view', $permissions->requirementFor('admin.loyalty.ledger', 'GET'));

        $catalog = $permissions->catalog();
        $this->assertSame(['label' => 'Points', 'section' => 'loyalty', 'levels' => ['view', 'edit']],
            array_intersect_key($catalog['loyalty/points'], array_flip(['label', 'section', 'levels'])));
        $this->assertSame(['view'], $catalog['loyalty/report']['levels']);
        $this->assertArrayNotHasKey('loyalty/all', $catalog);
        $this->assertSame('Loyalty', AdminPermissions::sections()['loyalty']);
        $this->assertContains('loyalty/points.edit', AdminPermissions::slugs());
    }

    public function test_a_group_with_the_root_uses_the_screens(): void
    {
        $this->package(['permissions' => $this->block()]);
        \App\Support\PackagePermissionRows::sync();

        $role = Role::create(['slug' => 'loyalty-readers', 'name' => 'Loyalty readers']);
        $role->permissions()->sync(Permission::whereIn('slug', ['loyalty/points.view'])->pluck('id'));
        $this->actingAs(User::factory()->role('loyalty-readers')->create());

        $this->get('/admin/loyalty/points')->assertOk();
        $this->post('/admin/loyalty/points')->assertRefused();
        $this->get('/admin/loyalty/report')->assertForbidden();
    }

    public function test_a_package_without_a_block_gets_one_root_of_its_own(): void
    {
        $this->package([]);
        $permissions = app(AdminPermissions::class);

        // Its own controllers' routes; a closure route it did not name stays unmapped.
        $this->assertSame('loyalty/all.view', $permissions->requirementFor('admin.loyalty.points.index', 'GET'));
        $this->assertSame('loyalty/all.edit', $permissions->requirementFor('admin.loyalty.points.store', 'POST'));
        $this->assertNull($permissions->requirementFor('admin.loyalty.report', 'GET'));

        $this->assertSame('Loyalty Points', $permissions->catalog()['loyalty/all']['label']);
    }

    public function test_the_own_root_is_not_listed_while_something_else_maps_every_screen(): void
    {
        $this->package([]);
        AdminPermissions::map(['admin.loyalty.*' => 'themes.edit']);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('themes.edit', $permissions->requirementFor('admin.loyalty.points.index', 'GET'));
        $this->assertArrayNotHasKey('loyalty/all', $permissions->catalog());
    }

    public function test_the_earlier_admin_permissions_map_is_still_read(): void
    {
        $this->package(['admin_permissions' => [
            'admin.loyalty.report' => 'orders',
            'admin.loyalty.report.*' => 'marketing',
        ]]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('orders.view', $permissions->requirementFor('admin.loyalty.report', 'GET'));
        // A root that is gone falls to the package's own.
        $this->assertSame('loyalty/all.edit', $permissions->requirementFor('admin.loyalty.report.export', 'POST'));
        $this->assertSame('loyalty/all.view', $permissions->requirementFor('admin.loyalty.points.index', 'GET'));
    }

    public function test_a_block_cannot_claim_routes_or_controllers_that_are_not_its_own(): void
    {
        $this->package(['permissions' => ['roots' => [
            ['key' => 'grab', 'label' => 'Grab', 'routes' => ['admin.*', '*'],
                'controllers' => [\App\Http\Controllers\Admin\Settings\UserController::class, 'App\\Http\\Controllers\\']],
        ]]]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.users.store', 'POST'));
        $this->assertSame('users.view', $permissions->requirementFor('admin.users.index', 'GET'));
        $this->assertNull($permissions->requirementFor('admin.nothing-maps-this', 'GET'));
    }

    public function test_rows_follow_install_enable_and_uninstall(): void
    {
        $root = storage_path('framework/testing/package-permissions-' . uniqid());
        File::ensureDirectoryExists($root . '/loyalty');
        File::put($root . '/loyalty/extension.json', json_encode([
            'name' => 'loyalty', 'title' => 'Loyalty Points', 'version' => '1.0.0', 'type' => 'feature',
            'permissions' => ['roots' => [['key' => 'points', 'label' => 'Points', 'routes' => ['admin.loyalty.points.*']]]],
        ]));
        config(['extensions.path' => $root]);
        $this->app->forgetInstance(ExtensionManager::class);

        try {
            $manager = app(ExtensionManager::class);
            $manager->install('loyalty');

            $this->assertTrue(Permission::where('slug', 'loyalty/points.edit')->exists());
            $top = Role::where('slug', Role::SUPER_ADMIN)->first();
            $this->assertContains('loyalty/points.view', $top->permissions()->pluck('slug')->all());

            $manager->uninstall('loyalty');
            $this->assertFalse(Permission::where('slug', 'like', 'loyalty/%')->exists());
        } finally {
            File::deleteDirectory($root);
        }
    }
}
