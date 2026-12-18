<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Support\AdminPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The migration that folds view / create / edit / delete into Read and Read/Write, run on a store
 * that has the earlier catalog, its shipped groups and a group with partial rights.
 */
class FoldPermissionsMigrationTest extends TestCase
{
    use RefreshDatabase;

    /** The catalog before the three levels. */
    private const EARLIER = [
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

    private function migrate(): void
    {
        (require database_path('migrations/2026_12_19_100000_fold_admin_permissions_into_three_levels.php'))->up();
    }

    /** A store as it stood before the three levels. */
    private function earlierStore(): void
    {
        Permission::query()->delete();
        Role::query()->delete();

        foreach (self::EARLIER as $group => $actions) {
            foreach ($actions as $action) {
                Permission::create(['slug' => "{$group}.{$action}", 'name' => ucfirst($action) . ' ' . $group, 'group' => $group]);
            }
        }
        // An extension's own area, from an earlier manifest.
        foreach (['view', 'create', 'delete'] as $action) {
            Permission::create(['slug' => "loyalty.{$action}", 'name' => ucfirst($action) . ' loyalty', 'group' => 'loyalty']);
        }

        $grant = fn (string $slug, string $name, array $slugs) => Role::create(['slug' => $slug, 'name' => $name])
            ->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));

        $grant('super-admin', 'Super Admin', Permission::pluck('slug')->all());
        $grant('staff', 'Staff', ['dashboard.view', 'orders.view', 'orders.create', 'orders.edit', 'orders.delete',
            'couriers.view', 'products.view', 'customers.view']);
        // Partial rights: add products but not view them, delete categories only, upload media,
        // sign in as customers, read marketing, write blog, upload packages, a create on an
        // extension's own area.
        $grant('partial', 'Partial', ['products.create', 'categories.delete', 'media.view', 'media.upload',
            'customers.view', 'customers.impersonate', 'marketing.view', 'blog.edit', 'extensions.upload',
            'users.view', 'users.edit', 'loyalty.create']);
    }

    /** @return list<string> */
    private function slugsOf(string $role): array
    {
        return Role::where('slug', $role)->firstOrFail()->permissions()->pluck('slug')->sort()->values()->all();
    }

    public function test_a_group_with_partial_rights_keeps_its_reach_in_three_levels(): void
    {
        $this->earlierStore();
        $this->migrate();

        $this->assertEqualsCanonicalizing([
            'products.edit',
            'categories.edit',
            'media.view', 'media.edit',
            'customers.view', 'customers.edit',
            'coupons.view', 'email-campaigns.view', 'stock-alerts.view', 'seo.view', 'abandoned-carts.view',
            'blog.edit',
            'users.view',
            'loyalty.edit',
            'own-password.view', 'own-password.edit',
        ], $this->slugsOf('partial'));
    }

    public function test_the_shipped_groups_carry_over_and_every_group_may_change_its_own_password(): void
    {
        $this->earlierStore();
        $this->migrate();

        $this->assertEqualsCanonicalizing([
            'dashboard.view', 'orders.view', 'orders.edit', 'couriers.view', 'products.view', 'customers.view',
            'own-password.view', 'own-password.edit',
        ], $this->slugsOf('staff'));

        $this->assertEqualsCanonicalizing(Permission::pluck('slug')->all(), $this->slugsOf('super-admin'));
        $this->assertSame('Administrator', Role::where('slug', 'super-admin')->value('name'));
    }

    public function test_rows_nothing_asks_for_any_more_are_removed(): void
    {
        $this->earlierStore();
        $this->migrate();

        $left = Permission::pluck('slug')->all();
        $this->assertSame([], array_values(array_diff($left, [...AdminPermissions::slugs(), 'loyalty.view', 'loyalty.edit'])));
        $this->assertContains('loyalty.edit', $left);
        foreach (['marketing.view', 'products.create', 'media.upload', 'customers.impersonate', 'extensions.upload', 'users.edit'] as $gone) {
            $this->assertNotContains($gone, $left, $gone);
        }
        $this->assertSame('Coupons: Read/Write', Permission::where('slug', 'coupons.edit')->value('name'));
    }

    public function test_running_twice_changes_nothing_and_a_renamed_top_role_keeps_its_name(): void
    {
        $this->earlierStore();
        Role::where('slug', 'super-admin')->update(['name' => 'Owners']);
        $this->migrate();
        $before = [Permission::count(), $this->slugsOf('partial'), $this->slugsOf('staff')];

        $this->migrate();

        $this->assertSame($before, [Permission::count(), $this->slugsOf('partial'), $this->slugsOf('staff')]);
        $this->assertSame('Owners', Role::where('slug', 'super-admin')->value('name'));
    }

    public function test_on_a_fresh_install_the_seeder_then_grants_the_shipped_groups(): void
    {
        // RefreshDatabase ran every migration on an empty database: no groups yet, and no row
        // the three levels do not ask for.
        $this->assertSame(0, Role::count());
        $this->assertSame([], array_values(array_diff(Permission::pluck('slug')->all(), AdminPermissions::slugs())));

        $this->seed(RolePermissionSeeder::class);

        $this->assertEqualsCanonicalizing(AdminPermissions::slugs(), Permission::pluck('slug')->all());
        $this->assertEqualsCanonicalizing(AdminPermissions::defaultsFor('store-manager'), $this->slugsOf('store-manager'));
        $this->assertSame('Administrator', Role::where('slug', 'super-admin')->value('name'));
    }
}
