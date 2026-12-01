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

    public function test_any_write_permission_of_an_area_is_its_edit(): void
    {
        foreach (['customers.create', 'customers.edit', 'customers.delete'] as $permission) {
            $user = \Tests\Feature\Customers\Fixtures\CustomerUser::with([$permission]);
            $this->assertTrue(Gate::forUser($user)->allows('customers.edit'), $permission);
            $this->assertFalse(Gate::forUser($user)->allows('customers.view'), $permission);
            $this->assertFalse(Gate::forUser($user)->allows('customer-groups.edit'), $permission);
        }

        foreach (['customer-groups.create', 'customer-groups.edit', 'customer-groups.delete'] as $permission) {
            $user = \Tests\Feature\Customers\Fixtures\CustomerUser::with([$permission]);
            $this->assertTrue(Gate::forUser($user)->allows('customer-groups.edit'), $permission);
            $this->assertFalse(Gate::forUser($user)->allows('customers.edit'), $permission);
        }

        $this->assertFalse(Gate::forUser(\Tests\Feature\Customers\Fixtures\CustomerUser::with(['customers.impersonate']))->allows('customers.edit'));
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
