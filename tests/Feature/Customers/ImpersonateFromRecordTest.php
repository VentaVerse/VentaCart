<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The customer page's Sign in as: shown only to an admin who may sign in as customers, asked
 * first through the kit's confirm, and it opens the storefront as that customer.
 */
class ImpersonateFromRecordTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret-pass',
        ]);
    }

    /** @param  list<string>  $permissions */
    private function admin(array $permissions): User
    {
        $role = Role::create(['slug' => 'demo-'.md5(implode(',', $permissions)), 'name' => 'Demo Role']);
        $role->permissions()->sync(collect($permissions)->map(fn (string $slug): int => Permission::firstOrCreate(
            ['slug' => $slug], ['name' => $slug, 'group' => strtok($slug, '.')],
        )->id));

        return User::factory()->create(['role_id' => $role->id]);
    }

    public function test_the_record_offers_sign_in_as_behind_a_confirm(): void
    {
        $customer = $this->customer();

        $html = $this->actingAs($this->admin(['customers.view', 'customers.impersonate']))
            ->get(route('admin.customers.edit', $customer))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote(route('admin.customers.impersonate', $customer), '/').'"[^>]*data-sign-in-as[^>]*data-confirm="Sign in as Juan Dela Cruz\?"/',
            $html,
        );
    }

    public function test_an_admin_who_may_not_sign_in_as_customers_sees_no_button(): void
    {
        $customer = $this->customer();

        $this->actingAs($this->admin(['customers.view', 'customers.edit']))
            ->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertDontSee('data-sign-in-as', false)
            ->assertDontSee(route('admin.customers.impersonate', $customer), false);

        $this->get(route('admin.customers.impersonate', $customer))->assertForbidden();
        $this->assertGuest('customer');
    }

    public function test_signing_in_opens_the_store_as_the_customer_and_stopping_comes_back(): void
    {
        $customer = $this->customer();
        $this->actingAs($this->admin(['customers.view', 'customers.impersonate']));

        $this->get(route('admin.customers.impersonate', $customer))->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($customer, 'customer');

        $this->get(route('admin.impersonate.stop'))->assertRedirect(route('admin.customers.edit', $customer));
        $this->assertGuest('customer');
    }
}
