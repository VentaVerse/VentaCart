<?php

namespace Tests\Feature\Customers;

use App\Models\Country;
use App\Models\Customer;
use App\Models\Store;
use App\Services\Address\DeepAddressProvider;
use App\Services\AddressProviderRegistry;
use App\Support\Customers\CustomerWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The store's own customer and address fields, written through the shared writer. */
class StoreCustomerFieldsTest extends TestCase
{
    use RefreshDatabase;

    private Country $ph;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ph = Country::create(['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true]);
        app(AddressProviderRegistry::class)->register(new DeepAddressProvider('PH', config('localization.deep_address.PH')));
    }

    private function writer(): CustomerWriter
    {
        return app(CustomerWriter::class);
    }

    private function errorsOf(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    /** @return array<string, mixed> */
    private function details(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret-pass',
        ], $overrides);
    }

    /** @return array<string, mixed> */
    private function manila(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1046 Demo Street', 'telephone' => '9171234567',
            'country_id' => $this->ph->id, 'state' => 'Metro Manila', 'city' => 'Manila',
            'district' => 'Sampaloc', 'barangay' => 'Barangay 556',
        ], $overrides);
    }

    public function test_a_new_customer_needs_an_email_and_a_password_kept_hashed(): void
    {
        $this->assertArrayHasKey('email', $this->errorsOf(fn () => $this->writer()->create($this->details(['email' => null]))));
        $this->assertArrayHasKey('password', $this->errorsOf(fn () => $this->writer()->create($this->details(['password' => null]))));
        $this->assertArrayHasKey('password', $this->errorsOf(fn () => $this->writer()->create($this->details(['password' => 'short']))));

        $customer = $this->writer()->create($this->details(['newsletter' => true]));

        $row = DB::table('customers')->find($customer->id);
        $this->assertNotSame('secret-pass', $row->password);
        $this->assertTrue(Hash::check('secret-pass', $row->password));
        $this->assertTrue((bool) $row->newsletter);
        $this->assertSame((int) config('app.store_id'), (int) $row->store_id);
        $this->assertInstanceOf(Customer::class, $customer);
    }

    public function test_an_email_is_unique_within_its_store_only(): void
    {
        $this->writer()->create($this->details());

        $this->assertArrayHasKey('email', $this->errorsOf(fn () => $this->writer()->create($this->details(['first_name' => 'Maria']))));

        $other = Store::create(['code' => 'demo-two', 'name' => 'Demo Store Two']);
        $elsewhere = Customer::create(['store_id' => $other->id, 'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test']);
        $this->assertSame('maria@example.test', $this->writer()->create($this->details(['email' => 'maria@example.test']))->email);

        // The customer's own email is not a clash with itself.
        $this->assertSame('Santos', $this->writer()->update($elsewhere, ['email' => 'maria@example.test', 'last_name' => 'Santos'])->last_name);
    }

    public function test_a_blank_password_on_a_change_keeps_the_old_one(): void
    {
        $customer = $this->writer()->create($this->details());
        $hash = DB::table('customers')->where('id', $customer->id)->value('password');

        $this->writer()->update($customer, ['password' => null, 'newsletter' => true]);
        $this->assertSame($hash, DB::table('customers')->where('id', $customer->id)->value('password'));

        $this->writer()->update($customer, ['password' => 'another-pass']);
        $this->assertTrue(Hash::check('another-pass', DB::table('customers')->where('id', $customer->id)->value('password')));
    }

    public function test_an_address_copies_its_countrys_name_and_code_and_refuses_them_sent(): void
    {
        $customer = $this->writer()->create($this->details());

        $address = $this->writer()->saveAddress($customer, null, $this->manila());
        $this->assertSame(['Philippines', 'PH', $this->ph->id], [$address->country, $address->country_code, (int) $address->country_id]);

        $errors = $this->errorsOf(fn () => $this->writer()->saveAddress($customer, $address->id, ['country' => 'Elsewhere', 'country_code' => 'XX']));
        $this->assertArrayHasKey('country', $errors);
        $this->assertArrayHasKey('country_code', $errors);
        $this->assertArrayHasKey('country_id', $this->errorsOf(fn () => $this->writer()->saveAddress($customer, $address->id, ['country_id' => 999999])));
    }

    public function test_a_new_or_moved_address_names_every_required_level(): void
    {
        $customer = $this->writer()->create($this->details());

        $this->assertSame(
            ['barangay' => ['Choose a barangay.']],
            $this->errorsOf(fn () => $this->writer()->saveAddress($customer, null, $this->manila(['barangay' => null]))),
        );
        $this->assertSame(0, DB::table('customer_addresses')->count());

        $address = $this->writer()->saveAddress($customer, null, $this->manila());
        $this->assertArrayHasKey('barangay', $this->errorsOf(fn () => $this->writer()->saveAddress($customer, $address->id, ['barangay' => null])));
        $this->assertSame('Barangay 556', DB::table('customer_addresses')->where('id', $address->id)->value('barangay'));
    }

    public function test_an_untouched_old_address_is_not_asked_again(): void
    {
        $customer = $this->writer()->create($this->details());
        // Saved before the barangay was required.
        $old = $customer->addresses()->create($this->manila(['district' => null, 'barangay' => null]));

        $this->writer()->saveAddress($customer, $old->id, array_merge($this->manila(['district' => null, 'barangay' => null]), ['address_1' => '2 Demo Street']));

        $this->assertSame('2 Demo Street', DB::table('customer_addresses')->where('id', $old->id)->value('address_1'));
    }

    public function test_a_refusal_in_an_address_list_names_its_row(): void
    {
        $errors = $this->errorsOf(fn () => $this->writer()->create($this->details([
            'addresses' => [$this->manila(), $this->manila(['barangay' => null])],
        ])));

        $this->assertSame(['addresses.1.barangay' => ['Choose a barangay.']], $errors);
        $this->assertSame(0, DB::table('customers')->count());
    }
}
