<?php

namespace Tests\Feature\Customers;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * The customers module's four abilities, read from the admin permissions: the shipped roles
 * reach the same screens and writes as before.
 */
class CustomerGatesTest extends TestCase
{
    use RefreshDatabase;

    private const ABILITIES = ['customers.view', 'customers.edit', 'customer-groups.view', 'customer-groups.edit'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    private function userWithRole(string $slug): User
    {
        return User::factory()->create(['role_id' => Role::where('slug', $slug)->value('id')]);
    }

    /** @return array<string, bool> */
    private function abilities(User $user): array
    {
        return collect(self::ABILITIES)->mapWithKeys(fn (string $ability) => [$ability => Gate::forUser($user)->allows($ability)])->all();
    }

    public function test_the_store_manager_may_do_everything(): void
    {
        $this->assertSame(array_fill_keys(self::ABILITIES, true), $this->abilities($this->userWithRole('store-manager')));
    }

    public function test_staff_may_only_look_customers_up(): void
    {
        $this->assertSame([
            'customers.view' => true, 'customers.edit' => false,
            'customer-groups.view' => false, 'customer-groups.edit' => false,
        ], $this->abilities($this->userWithRole('staff')));
    }

    public function test_the_super_admin_may_do_everything(): void
    {
        $this->assertSame(array_fill_keys(self::ABILITIES, true), $this->abilities($this->userWithRole(Role::SUPER_ADMIN)));
    }

    public function test_read_write_is_the_edit_ability_and_includes_read(): void
    {
        $writer = \Tests\Feature\Customers\Fixtures\CustomerUser::with(['customers.edit']);
        $this->assertTrue(Gate::forUser($writer)->allows('customers.edit'));
        $this->assertTrue(Gate::forUser($writer)->allows('customers.view'));
        $this->assertFalse(Gate::forUser($writer)->allows('customer-groups.edit'));

        $groups = \Tests\Feature\Customers\Fixtures\CustomerUser::with(['customer-groups.edit']);
        $this->assertTrue(Gate::forUser($groups)->allows('customer-groups.edit'));
        $this->assertFalse(Gate::forUser($groups)->allows('customers.edit'));

        // Permissions of the earlier, finer catalog grant nothing once folded away.
        foreach (['customers.create', 'customers.delete', 'customers.impersonate'] as $permission) {
            $this->assertFalse(Gate::forUser(\Tests\Feature\Customers\Fixtures\CustomerUser::with([$permission]))->allows('customers.edit'), $permission);
        }
    }

    public function test_a_customer_signed_in_on_the_storefront_holds_none(): void
    {
        $customer = \App\Models\Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
        ]);

        foreach (self::ABILITIES as $ability) {
            $this->assertFalse(Gate::forUser($customer)->allows($ability), $ability);
        }
    }
}
