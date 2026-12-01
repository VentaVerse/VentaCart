<?php

namespace Tests\Feature\Customers;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An address keeps a copy of its country's name and code, following
 * country_id.
 */
class CustomerAddressCountryTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test',
        ]);
    }

    private function country(string $iso2, string $name): Country
    {
        return Country::firstOrCreate(['iso2' => $iso2], ['iso3' => $iso2 . 'X', 'name' => $name, 'phone_code' => '99', 'is_active' => true]);
    }

    public function test_a_new_address_copies_its_country(): void
    {
        $address = $this->customer->addresses()->create(['country_id' => $this->country('XT', 'Testland')->id, 'city' => 'Demo City']);

        $this->assertSame('Testland', $address->refresh()->country);
        $this->assertSame('XT', $address->country_code);
        $this->assertSame('Testland', $address->countryRecord->name);
    }

    public function test_changing_the_country_changes_the_copy_and_clearing_it_empties_it(): void
    {
        $address = $this->customer->addresses()->create(['country_id' => $this->country('XT', 'Testland')->id]);

        $address->update(['country_id' => $this->country('XU', 'Otherland')->id]);
        $this->assertSame(['Otherland', 'XU'], [$address->refresh()->country, $address->country_code]);

        $address->update(['country_id' => null]);
        $this->assertSame([null, null], [$address->refresh()->country, $address->country_code]);
    }

    public function test_the_copy_cannot_be_set_directly(): void
    {
        $address = CustomerAddress::create([
            'customer_id' => $this->customer->id, 'country_id' => $this->country('XT', 'Testland')->id,
            'country' => 'Elsewhere', 'country_code' => 'EE',
        ]);

        $this->assertSame(['Testland', 'XT'], [$address->refresh()->country, $address->country_code]);
    }
}
