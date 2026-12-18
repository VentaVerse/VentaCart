<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The migration that grows the permission catalog, run against a store that
 * has the original set, custom roles and users with no role.
 */
class ExtendAdminPermissionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    /** The set the store had before routes checked permissions. */
    private const ORIGINAL = [
        'dashboard' => ['view'],
        'products' => ['view', 'create', 'edit', 'delete'],
        'categories' => ['view', 'create', 'edit', 'delete'],
        'orders' => ['view', 'create', 'edit', 'delete'],
        'customers' => ['view', 'create', 'edit', 'delete'],
        'reports' => ['view'],
        'settings' => ['view', 'edit'],
        'users' => ['view', 'create', 'edit', 'delete'],
    ];

    /** Slugs in the catalog that a later migration adds, not this one. */
    private const LATER = ['media.edit', 'media.upload', 'home-page.view', 'home-page.create', 'home-page.edit', 'home-page.delete'];

    /** Slugs this migration adds that a later migration renames: media.create became media.upload, menus.* became home-page.*. */
    private const RENAMED = ['media.create', 'menus.view', 'menus.create', 'menus.edit', 'menus.delete'];

    /** The catalog as it stood when this migration shipped, before the three levels. */
    private const EARLIER_CATALOG = [
        'dashboard' => ['view'],
        'reports' => ['view'],
        'orders' => ['view', 'create', 'edit', 'delete'],
        'couriers' => ['view', 'create', 'edit', 'delete'],
        'reviews' => ['view', 'edit', 'delete'],
        'products' => ['view', 'create', 'edit', 'delete'],
        'categories' => ['view', 'create', 'edit', 'delete'],
        'brands' => ['view', 'create', 'edit', 'delete'],
        'tags' => ['view', 'create', 'edit', 'delete'],
        'attributes' => ['view', 'create', 'edit', 'delete'],
        'media' => ['view', 'upload', 'edit', 'delete'],
        'customers' => ['view', 'create', 'edit', 'delete', 'impersonate'],
        'customer-groups' => ['view', 'create', 'edit', 'delete'],
        'marketing' => ['view', 'create', 'edit', 'delete'],
        'pages' => ['view', 'create', 'edit', 'delete'],
        'blog' => ['view', 'create', 'edit', 'delete'],
        'home-page' => ['view', 'create', 'edit', 'delete'],
        'themes' => ['view', 'edit'],
        'extensions' => ['view', 'edit', 'upload'],
        'settings' => ['view', 'edit'],
        'users' => ['view', 'create', 'edit', 'delete'],
    ];

    /** What the shipped roles started with then. */
    private const EARLIER_DEFAULTS = [
        'store-manager' => ['dashboard', 'reports', 'orders', 'couriers', 'reviews', 'products', 'categories', 'brands', 'tags',
            'attributes', 'media', 'customers', 'customer-groups', 'marketing', 'pages', 'blog', 'home-page'],
        'staff' => ['dashboard.view', 'orders', 'couriers.view', 'products.view', 'customers.view'],
    ];

    /** @return list<string> */
    private function earlierSlugs(): array
    {
        $slugs = [];
        foreach (self::EARLIER_CATALOG as $group => $actions) {
            foreach ($actions as $action) {
                $slugs[] = "{$group}.{$action}";
            }
        }

        return $slugs;
    }

    /** @return list<string> */
    private function earlierDefaults(string $role): array
    {
        $out = [];
        foreach (self::EARLIER_DEFAULTS[$role] as $entry) {
            if (str_contains($entry, '.')) {
                $out[] = $entry;

                continue;
            }
            foreach (self::EARLIER_CATALOG[$entry] as $action) {
                $out[] = "{$entry}.{$action}";
            }
        }

        return $out;
    }

    private function migrate(): void
    {
        (require database_path('migrations/2026_10_25_230000_extend_admin_permissions.php'))->up();
        (require database_path('migrations/2026_10_26_100000_add_extensions_upload_permission.php'))->up();
    }

    /** A store as the original seeder left it. */
    private function originalStore(): void
    {
        Permission::query()->delete();
        Role::query()->delete();

        foreach (self::ORIGINAL as $group => $actions) {
            foreach ($actions as $action) {
                Permission::create(['slug' => "{$group}.{$action}", 'name' => ucfirst($action) . ' ' . ucfirst($group), 'group' => $group]);
            }
        }

        $grant = fn (string $slug, string $name, callable $filter) => Role::create(['slug' => $slug, 'name' => $name])
            ->permissions()->sync(Permission::all()->filter($filter)->pluck('id'));

        $grant('super-admin', 'Super Admin', fn () => true);
        $grant('store-manager', 'Store Manager', fn ($p) => ! in_array($p->group, ['users', 'settings'], true));
        $grant('staff', 'Staff', fn ($p) => in_array($p->slug, ['dashboard.view', 'products.view', 'customers.view'], true)
            || $p->group === 'orders');
        $grant('catalog-editor', 'Catalog Editor', fn ($p) => in_array($p->slug, ['products.view', 'products.edit'], true));
    }

    /** @return list<string> */
    private function slugsOf(string $role): array
    {
        return Role::where('slug', $role)->firstOrFail()->permissions()->pluck('slug')->sort()->values()->all();
    }

    public function test_it_adds_the_whole_catalog_and_shipped_role_defaults(): void
    {
        $this->originalStore();
        $this->migrate();

        // The migration keeps the catalog as it was then, Layout's two
        // permissions included; a later migration takes those away.
        // Slugs from later migrations are not here yet.
        $this->assertEqualsCanonicalizing([...array_diff($this->earlierSlugs(), self::LATER), ...self::RENAMED, 'layout.view', 'layout.edit'], Permission::pluck('slug')->all());
        $this->assertSame(Permission::count(), Role::where('slug', 'super-admin')->first()->permissions()->count());

        $manager = $this->slugsOf('store-manager');
        $this->assertEqualsCanonicalizing([...array_values(array_diff($this->earlierDefaults('store-manager'), self::LATER)), ...self::RENAMED], $manager);

        $this->assertEqualsCanonicalizing($this->earlierDefaults('staff'), $this->slugsOf('staff'));
    }

    public function test_a_custom_role_keeps_what_its_old_permissions_covered(): void
    {
        $this->originalStore();
        $this->migrate();

        $editor = $this->slugsOf('catalog-editor');

        foreach (['brands.view', 'brands.edit', 'tags.edit', 'attributes.edit', 'media.view', 'reviews.edit'] as $slug) {
            $this->assertContains($slug, $editor);
        }
        foreach (['brands.delete', 'marketing.view', 'themes.edit', 'extensions.edit'] as $slug) {
            $this->assertNotContains($slug, $editor);
        }
    }

    public function test_users_with_no_role_keep_full_access_as_super_admins(): void
    {
        $this->originalStore();
        $owner = User::factory()->withoutRole()->create();
        $staff = User::factory()->role('staff')->create();

        $this->migrate();

        $this->assertTrue($owner->fresh()->isSuperAdmin());
        $this->assertFalse($staff->fresh()->isSuperAdmin());
    }

    public function test_it_creates_super_admin_when_a_roleless_user_has_nowhere_to_go(): void
    {
        Permission::query()->delete();
        Role::query()->delete();
        $owner = User::factory()->withoutRole()->create();

        $this->migrate();

        $this->assertTrue($owner->fresh()->isSuperAdmin());
    }

    public function test_running_twice_changes_nothing_and_respects_removed_grants(): void
    {
        $this->originalStore();
        $this->migrate();

        $manager = Role::where('slug', 'store-manager')->firstOrFail();
        $manager->permissions()->detach(Permission::where('slug', 'brands.delete')->value('id'));
        $count = Permission::count();

        $this->migrate();
        $this->assertSame($count, Permission::count());

        $missing = array_diff(AdminPermissions::slugs(), Permission::pluck('slug')->all());
        $this->seed(RolePermissionSeeder::class);

        // The seeder only fills in what the store lacks.
        $this->assertSame($count + count($missing), Permission::count());
        $this->assertNotContains('brands.delete', $this->slugsOf('store-manager'));
    }

    public function test_roles_that_arranged_menus_keep_the_home_page(): void
    {
        $this->originalStore();
        $this->migrate();
        $rename = require database_path('migrations/2026_12_15_120000_give_menu_permissions_to_the_home_page.php');

        $rename->up();
        $rename->up();

        $this->assertContains('home-page.edit', $this->slugsOf('store-manager'));
        $this->assertContains('home-page.delete', $this->slugsOf('super-admin'));
        $this->assertNotContains('home-page.view', $this->slugsOf('staff'));
        $this->assertSame(0, Permission::where('slug', 'like', 'menus.%')->count());
        $this->assertSame('View Home Page', Permission::where('slug', 'home-page.view')->value('name'));
    }

    public function test_on_a_fresh_install_the_seeder_grants_the_shipped_roles(): void
    {
        // RefreshDatabase already ran the migration on an empty database.
        $this->assertSame(0, Role::count());

        $this->seed(RolePermissionSeeder::class);

        $this->assertEqualsCanonicalizing(AdminPermissions::slugs(), Permission::pluck('slug')->all());
        $this->assertEqualsCanonicalizing(AdminPermissions::defaultsFor('store-manager'), $this->slugsOf('store-manager'));
        $this->assertEqualsCanonicalizing(AdminPermissions::defaultsFor('staff'), $this->slugsOf('staff'));
    }
}
