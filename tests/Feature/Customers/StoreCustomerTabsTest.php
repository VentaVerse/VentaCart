<?php

namespace Tests\Feature\Customers;

use App\Models\Customer;
use App\Models\User;
use App\Services\ExtensionManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The store's own parts of the customer page: Newsletter and Password beside the details, the
 * Activity tab, and the Store credit tab while that extension is on.
 */
class StoreCustomerTabsTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret-pass', 'newsletter' => true,
        ]);
    }

    public function test_the_details_carry_newsletter_and_a_password_asked_for_on_purpose(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertSee('name="newsletter"', false)
            ->assertSee('Change password');
        $this->get(route('admin.customers.create'))->assertOk()
            ->assertSee('id="customer-password"', false);

        $this->patch(route('admin.customers.update', $customer), ['newsletter' => '0', 'password' => 'new-secret-1'])->assertSessionHasNoErrors();
        $this->assertFalse($customer->fresh()->newsletter);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-secret-1', $customer->fresh()->password));

        // A blank password keeps the old one.
        $this->patch(route('admin.customers.update', $customer), ['password' => ''])->assertSessionHasNoErrors();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-secret-1', $customer->fresh()->password));
    }

    public function test_the_activity_tab_lists_what_the_customer_did(): void
    {
        $customer = $this->customer();
        $customer->activities()->create(['type' => 'order_placed', 'description' => 'Placed order DEMO-001', 'created_at' => now()]);

        $this->actingAs(User::factory()->create())->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertSee('data-tab="activity"', false)
            ->assertSee('data-activity', false)
            ->assertSee('Placed order DEMO-001');
    }

    public function test_store_credit_shows_while_its_extension_is_on(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->create());

        $this->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertDontSee('data-tab="store-credit"', false)->assertDontSee('data-store-credit', false);

        app(ExtensionManager::class)->install('store-credit');
        app(ExtensionManager::class)->bootEnabled();

        $this->get(route('admin.customers.edit', $customer))->assertOk()
            ->assertSee('data-tab="store-credit"', false)
            ->assertSee('data-store-credit', false)
            ->assertSee('action="'.route('admin.store-credit.adjust').'"', false);
    }

    public function test_a_customer_reader_sees_the_store_credit_form_and_applying_it_is_refused(): void
    {
        $customer = $this->customer();
        app(ExtensionManager::class)->install('store-credit');
        app(ExtensionManager::class)->bootEnabled();
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $this->actingAs(User::factory()->role('staff')->create());
        $page = route('admin.customers.edit', $customer);

        $this->get($page)->assertOk()
            ->assertSee('data-store-credit', false)
            ->assertSee('action="'.route('admin.store-credit.adjust').'"', false);

        $this->from($page)->post(route('admin.store-credit.adjust'), [
            'customer_id' => $customer->getKey(), 'description' => 'Goodwill', 'amount' => '50',
        ])->assertRedirect($page)->assertRefused();
    }
}
