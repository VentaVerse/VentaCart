<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRefusal;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Changing your own password is a root of its own, Change own password. The rest of the profile
 * stays open to every signed-in admin.
 */
class OwnPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /** @param  list<string>  $slugs */
    private function member(array $slugs): User
    {
        $role = Role::create(['slug' => 'demo-' . uniqid(), 'name' => 'Demo ' . uniqid()]);
        $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'password' => Hash::make('old-password')]);
    }

    private function change(): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('admin.profile.edit'))->put(route('password.update'), [
            'current_password' => 'old-password',
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);
    }

    public function test_without_the_root_the_form_is_gone_and_the_change_is_refused(): void
    {
        $user = $this->member(['dashboard.view']);
        $this->actingAs($user);

        $this->get(route('admin.profile.edit'))->assertOk()
            ->assertDontSee('profile-password-form', false)
            ->assertDontSee('data-open="account-password"', false);

        $this->change()->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('error', PermissionRefusal::MESSAGE)
            ->assertSessionMissing('_old_input.password');
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_with_read_write_the_admin_changes_their_own_password(): void
    {
        $user = $this->member(['own-password.view', 'own-password.edit']);
        $this->actingAs($user);

        $this->get(route('admin.profile.edit'))->assertOk()->assertSee('profile-password-form', false);
        $this->change()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertTrue(Hash::check('New-password-123', $user->fresh()->password));
    }

    public function test_the_shipped_groups_hold_it(): void
    {
        foreach (['store-manager', 'staff'] as $slug) {
            $this->assertContains('own-password.edit', Role::where('slug', $slug)->first()->permissions()->pluck('slug')->all(), $slug);
        }
    }
}
