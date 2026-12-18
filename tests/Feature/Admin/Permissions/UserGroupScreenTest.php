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
 * The user group page: one row per root, grouped by section, each a None / Read / Read/Write
 * choice (the kit's permission matrix), and the Administrator with no rows.
 */
class UserGroupScreenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    public function test_each_root_is_a_three_way_row_in_its_section_with_set_alls(): void
    {
        $staff = Role::where('slug', 'staff')->firstOrFail();
        $html = $this->get(route('admin.user-groups.edit', $staff))->assertOk()->getContent();

        foreach (AdminPermissions::SECTIONS as $id => $label) {
            $this->assertStringContainsString('id="ug-sec-' . $id . '"', $html, $id);
            $this->assertStringContainsString('data-ug-target="ug-sec-' . $id . '"', $html, $id);
        }
        $this->assertStringContainsString('data-ug-target="ug-all"', $html);

        foreach (AdminPermissions::ROOTS as $key => $root) {
            $this->assertStringContainsString('name="perm[' . $key . ']" value="none"', $html, $key);
            $this->assertStringContainsString('name="perm[' . $key . ']" value="read"', $html, $key);
            $this->assertSame(in_array('edit', $root['levels'], true), str_contains($html, 'name="perm[' . $key . ']" value="rw"'), $key);
        }

        // Staff's levels as stored: orders Read/Write, products Read, settings None.
        $this->assertMatchesRegularExpression('~data-level="rw" data-key="orders"~', $html);
        $this->assertMatchesRegularExpression('~data-level="read" data-key="products"~', $html);
        $this->assertMatchesRegularExpression('~data-level="none" data-key="settings"~', $html);
        $this->assertStringContainsString('Change own password', $html);
        $this->assertStringContainsString('Read/Write', $html);
    }

    public function test_the_administrator_shows_no_rows(): void
    {
        $top = Role::where('slug', Role::SUPER_ADMIN)->firstOrFail();

        $this->get(route('admin.user-groups.edit', $top))->assertOk()
            ->assertSee('Administrator')
            ->assertSee('Administrator has every permission')
            ->assertDontSee('data-ug-row', false)
            ->assertDontSee('data-ug-setall', false);
    }

    public function test_a_save_and_a_reload_show_the_same_levels(): void
    {
        $this->post(route('admin.user-groups.store'), [
            'name' => 'Catalog desk',
            'perm' => ['products' => 'rw', 'categories' => 'read', 'dashboard' => 'read'],
        ])->assertRedirect(route('admin.user-groups.index'));

        $group = Role::where('name', 'Catalog desk')->firstOrFail();
        $this->assertEqualsCanonicalizing(['products.view', 'products.edit', 'categories.view', 'dashboard.view'],
            $group->permissions()->pluck('slug')->all());

        $html = $this->get(route('admin.user-groups.edit', $group))->assertOk()->getContent();
        $this->assertStringContainsString('data-level="rw" data-key="products"', $html);
        $this->assertStringContainsString('data-level="read" data-key="categories"', $html);
        $this->assertStringContainsString('data-level="none" data-key="orders"', $html);

        $this->get(route('admin.user-groups.index'))->assertOk()->assertSee('of ' . count(AdminPermissions::ROOTS));
    }

    public function test_a_save_keeps_grants_of_areas_the_screen_does_not_show(): void
    {
        $group = Role::create(['slug' => 'desk', 'name' => 'Desk']);
        $hidden = Permission::create(['slug' => 'switched-off/points.view', 'name' => 'Points: Read', 'group' => 'switched-off/points']);
        $group->permissions()->sync([$hidden->id]);

        $this->put(route('admin.user-groups.update', $group), ['name' => 'Desk', 'perm' => ['orders' => 'read']]);

        $this->assertEqualsCanonicalizing(['switched-off/points.view', 'orders.view'], $group->permissions()->pluck('slug')->all());
    }
}
