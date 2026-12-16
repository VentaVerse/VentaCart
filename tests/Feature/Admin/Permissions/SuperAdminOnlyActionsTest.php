<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminPermissions;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Some actions stay with super admins however much a role is granted:
 * managing users, installing code, revealing secrets, and writing HTML or
 * script the storefront prints.
 */
class SuperAdminOnlyActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /** A role holding every permission there is, short of being Super Admin. */
    private function everythingButSuperAdmin(): User
    {
        $role = Role::create(['name' => 'Everything', 'slug' => 'everything']);
        $role->permissions()->sync(Permission::pluck('id'));

        return User::factory()->role('everything')->create();
    }

    public function test_every_permission_still_does_not_reach_the_reserved_writes(): void
    {
        $this->actingAs($this->everythingButSuperAdmin());

        $this->post(route('admin.users.store'), [])->assertForbidden();
        $this->post(route('admin.user-groups.store'), ['name' => 'Demo'])->assertForbidden();
        $this->post(route('admin.extensions.install', 'seo'))->assertForbidden();
        $this->post(route('admin.extensions.uninstall', 'blog'))->assertForbidden();
        $this->post(route('admin.settings.reveal-secret'), [])->assertForbidden();
        $this->assertSame('not_installed', app(\App\Services\ExtensionManager::class)->state('seo'));

        // Reading still follows the role.
        $this->get(route('admin.users.index'))->assertOk();
        $this->get(route('admin.extensions.index'))->assertOk();
    }

    public function test_storefront_code_is_a_super_admin_gate(): void
    {
        $owner = User::factory()->create();
        $manager = $this->everythingButSuperAdmin();

        $this->assertTrue(Gate::forUser($owner)->allows(AdminPermissions::STOREFRONT_CODE));
        $this->assertFalse(Gate::forUser($manager)->allows(AdminPermissions::STOREFRONT_CODE));

        // Permission slugs answer as abilities too.
        $staff = User::factory()->role('staff')->create();
        $this->assertTrue(Gate::forUser($staff)->allows('orders.edit'));
        $this->assertFalse(Gate::forUser($staff)->allows('settings.edit'));
    }
}
