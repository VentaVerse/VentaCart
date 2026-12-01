<?php

namespace Tests\Feature\Customers;

use App\Models\Country;
use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The storefront writes a customer's number as telephone and reads whether
 * the account is enabled, within the shared column limits.
 */
class StorefrontTelephoneTest extends TestCase
{
    use RefreshDatabase;

    private Country $country;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->country = Country::firstOrCreate(['iso2' => 'XT'], ['iso3' => 'XTL', 'name' => 'Testland', 'phone_code' => '99', 'is_active' => true]);
        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.test', 'password' => 'secret-password',
        ]);
    }

    private function address(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Maria', 'last_name' => 'Santos', 'address_1' => '7 Sample Lane',
            'city' => 'Demo City', 'postcode' => '1000', 'country_id' => $this->country->id,
            'telephone' => '9001234567',
        ], $overrides);
    }

    public function test_the_address_book_saves_the_telephone(): void
    {
        $this->actingAs($this->customer, 'customer')
            ->post(route('account.addresses.store'), $this->address())
            ->assertSessionHasNoErrors();

        $address = $this->customer->addresses()->sole();
        $this->assertSame('9001234567', $address->telephone);
        $this->assertSame('+99 9001234567', $address->telephone_display);
        $this->assertTrue($address->is_default);
    }

    public function test_the_address_book_refuses_a_telephone_or_postcode_that_does_not_fit(): void
    {
        $this->actingAs($this->customer, 'customer')
            ->post(route('account.addresses.store'), $this->address(['telephone' => str_repeat('9', 33), 'postcode' => str_repeat('1', 17)]))
            ->assertSessionHasErrors(['telephone', 'postcode']);

        $this->assertSame(0, $this->customer->addresses()->count());
    }

    public function test_the_checkout_answers_with_the_telephone_key(): void
    {
        $this->actingAs($this->customer, 'customer')
            ->postJson(route('checkout.address.save'), $this->address())
            ->assertOk()
            ->assertJsonPath('address.telephone', '9001234567')
            ->assertJsonMissingPath('address.phone');
    }

    public function test_the_profile_saves_the_telephone(): void
    {
        $this->actingAs($this->customer, 'customer')
            ->post(route('account.profile.update'), ['first_name' => 'Maria', 'last_name' => 'Santos', 'telephone' => '09171234567'])
            ->assertSessionHasNoErrors();

        $this->assertSame('09171234567', $this->customer->refresh()->telephone);
    }

    public function test_only_an_enabled_customer_can_sign_in(): void
    {
        $this->customer->update(['enabled' => false]);
        $this->post(route('customer.login.submit'), ['email' => 'maria@example.test', 'password' => 'secret-password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('customer');

        $this->customer->update(['enabled' => true]);
        $this->post(route('customer.login.submit'), ['email' => 'maria@example.test', 'password' => 'secret-password']);
        $this->assertAuthenticatedAs($this->customer, 'customer');
    }
}
