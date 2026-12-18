<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\User;
use App\Services\ExtensionManager;
use App\Support\AdminPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * How an extension or theme says what its own admin routes need, and the
 * limits on what such a declaration can change.
 */
class DeclaredPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Route::middleware(['web', 'auth'])->prefix('admin/demo-module')->name('admin.demo-module.')->group(function () {
            Route::get('/', fn () => 'list')->name('index');
            Route::post('/', fn () => 'saved')->name('store');
        });
        app('router')->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        AdminPermissions::flushRegistered();

        parent::tearDown();
    }

    public function test_an_unmapped_extension_route_is_super_admin_only(): void
    {
        $this->actingAs(User::factory()->role('store-manager')->create());
        $this->get('/admin/demo-module')->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->get('/admin/demo-module')->assertOk();
    }

    public function test_a_provider_maps_its_routes_to_a_permission_group(): void
    {
        AdminPermissions::map(['admin.demo-module.*' => 'coupons']);

        $this->actingAs(User::factory()->role('store-manager')->create());
        $this->get('/admin/demo-module')->assertOk();
        $this->post('/admin/demo-module')->assertOk();

        $this->actingAs(User::factory()->role('staff')->create());
        $this->get('/admin/demo-module')->assertForbidden();
    }

    public function test_a_manifest_maps_its_routes_while_the_extension_is_enabled(): void
    {
        $this->app->instance(ExtensionManager::class, new class extends ExtensionManager
        {
            public function discovered(): Collection
            {
                return collect(['demo-module' => [
                    'name' => 'demo-module',
                    'admin_permissions' => ['admin.demo-module.*' => 'orders'],
                ]]);
            }

            public function state(string $name): string
            {
                return 'enabled';
            }

            public function bootEnabled(): void
            {
            }
        });

        $this->actingAs(User::factory()->role('staff')->create());
        $this->get('/admin/demo-module')->assertOk();
    }

    public function test_a_declaration_cannot_loosen_core_routes(): void
    {
        AdminPermissions::map([
            'admin.settings.*' => '@admin',
            'admin.users.store' => '@admin',
        ]);

        $this->actingAs(User::factory()->role('staff')->create());
        $this->get(route('admin.settings.index'))->assertForbidden();
        $this->post(route('admin.users.store'), [])->assertRefused();
    }

    public function test_a_theme_editor_is_closed_until_its_theme_maps_it(): void
    {
        $permissions = app(AdminPermissions::class);

        // Core names no theme's routes: an editor nobody declared stays
        // super admin only.
        $this->assertNull($permissions->requirementFor('admin.sample.panel', 'GET'));

        AdminPermissions::map(['admin.sample.*' => 'themes.edit']);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('themes.edit', $permissions->requirementFor('admin.sample.panel', 'GET'));
        $this->assertSame('themes.edit', $permissions->requirementFor('admin.sample.editor.save', 'POST'));
    }

    public function test_a_theme_can_hold_one_of_its_screens_to_a_stricter_permission(): void
    {
        AdminPermissions::map([
            'admin.sample.*' => 'themes.edit',
            'admin.sample.messages.*' => 'customers',
        ]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('themes.edit', $permissions->requirementFor('admin.sample.panel', 'GET'));
        $this->assertSame('customers.view', $permissions->requirementFor('admin.sample.messages.index', 'GET'));
        $this->assertSame('customers.edit', $permissions->requirementFor('admin.sample.messages.destroy', 'DELETE'));
    }

    public function test_a_declaration_cannot_relax_the_super_admin_only_list(): void
    {
        AdminPermissions::map([
            'admin.users.*' => '@admin',
            'admin.extensions.install' => '@admin',
            'admin.theme.package.install' => 'themes.edit',
        ]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.users.store', 'POST'));
        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.extensions.install', 'POST'));
        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.theme.package.install', 'POST'));
    }

    public function test_a_declaration_broader_than_its_own_prefix_is_ignored(): void
    {
        AdminPermissions::map([
            'admin.*' => '@admin',
            '*' => '@admin',
            'admin.demo*' => '@admin',
            'other.demo-module.*' => '@admin',
        ]);

        $permissions = app(AdminPermissions::class);
        $this->assertNull($permissions->requirementFor('admin.demo-module.index', 'GET'));
        $this->assertNull($permissions->requirementFor('admin.nothing-maps-this', 'GET'));

        $this->actingAs(User::factory()->role('staff')->create());
        $this->get('/admin/demo-module')->assertForbidden();
    }

    public function test_reading_needs_read_and_any_write_needs_read_write(): void
    {
        $permissions = app(AdminPermissions::class);

        $this->assertSame('products.view', $permissions->requirementFor('admin.products.index', 'GET'));
        $this->assertSame('products.view', $permissions->requirementFor('admin.products.create', 'GET'));
        $this->assertSame('products.edit', $permissions->requirementFor('admin.products.store', 'POST'));
        $this->assertSame('products.edit', $permissions->requirementFor('admin.products.update', 'PUT'));
        $this->assertSame('products.edit', $permissions->requirementFor('admin.products.destroy', 'DELETE'));
        $this->assertSame('categories.edit', $permissions->requirementFor('admin.categories.bulk-delete', 'POST'));
        $this->assertSame('settings.edit', $permissions->requirementFor('admin.settings.identity.destroy', 'DELETE'));
        $this->assertSame('coupons.edit', $permissions->requirementFor('admin.coupons.store', 'POST'));
        $this->assertSame('customers.edit', $permissions->requirementFor('admin.customers.impersonate', 'POST'));
        $this->assertSame('media.edit', $permissions->requirementFor('media.upload', 'POST'));
        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.users.update', 'PUT'));
        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.extensions.upload.store', 'POST'));
        $this->assertSame('users.view', $permissions->requirementFor('admin.users.index', 'GET'));
        $this->assertSame('own-password.edit', $permissions->requirementFor('password.update', 'PUT'));
        $this->assertNull($permissions->requirementFor('admin.nothing-maps-this', 'GET'));
    }

    public function test_an_earlier_finer_permission_is_read_as_its_level(): void
    {
        AdminPermissions::map([
            'admin.sample.create-only' => 'products.create',
            'admin.sample.delete-only' => 'products.delete',
            'admin.sample.upload' => 'media.upload',
            'admin.sample.code' => 'storefront.code',
        ]);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('products.edit', $permissions->requirementFor('admin.sample.create-only', 'GET'));
        $this->assertSame('products.edit', $permissions->requirementFor('admin.sample.delete-only', 'POST'));
        $this->assertSame('media.edit', $permissions->requirementFor('admin.sample.upload', 'POST'));
        $this->assertSame(AdminPermissions::SUPER_ADMIN, $permissions->requirementFor('admin.sample.code', 'POST'));
    }

    public function test_a_read_only_root_refuses_writes_to_everyone_but_the_top_role(): void
    {
        AdminPermissions::map(['admin.sample.report' => 'reports']);
        $permissions = app(AdminPermissions::class);

        $this->assertSame('reports.view', $permissions->requirementFor('admin.sample.report', 'GET'));
        $this->assertNull($permissions->requirementFor('admin.sample.report', 'POST'));
    }
}
