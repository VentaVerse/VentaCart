<?php

namespace Tests\Feature\Customers;

use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\OrderStatus;
use App\Models\User;
use App\Services\Address\DeepAddressProvider;
use App\Services\AddressProviderRegistry;
use App\Support\Customers\Events\CustomerGroupsChanged;
use App\Support\Customers\Events\CustomerSaved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Customers\Fixtures\CustomerRows;
use Tests\TestCase;

/**
 * Every page that writes a customer, an address or a customer group goes through the shared
 * writers: sign-up, the profile, the address book, the checkout's new address, the admin's new
 * customer on an order, and the admin customer and group forms.
 */
class CustomerWritesTest extends TestCase
{
    use RefreshDatabase;

    private Country $ph;

    private CustomerGroup $default;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ph = Country::create(['iso2' => 'PH', 'iso3' => 'PHL', 'name' => 'Philippines', 'phone_code' => '63', 'is_active' => true]);
        app(AddressProviderRegistry::class)->register(new DeepAddressProvider('PH', config('localization.deep_address.PH')));
        $this->default = CustomerGroup::where('is_default', true)->first()
            ?? CustomerGroup::create(['name' => 'Default', 'is_default' => true]);
    }

    private function customer(): Customer
    {
        return Customer::create([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'password' => 'secret-pass',
        ]);
    }

    /** @return array<string, mixed> */
    private function manila(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'address_1' => '1046 Demo Street', 'telephone' => '9171234567',
            'postcode' => '1008', 'country_id' => $this->ph->id, 'state' => 'Metro Manila', 'city' => 'Manila',
            'district' => 'Sampaloc', 'barangay' => 'Barangay 556',
        ], $overrides);
    }

    private function savedEvents(): \ArrayObject
    {
        $events = new \ArrayObject;
        Event::listen(CustomerSaved::class, function (CustomerSaved $event) use ($events): void {
            $events[] = $event;
        });

        return $events;
    }

    public function test_sign_up_writes_through_the_writer_into_the_default_group(): void
    {
        $events = $this->savedEvents();

        $this->post(route('customer.register.submit'), [
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test',
            'password' => 'secret-pass', 'password_confirmation' => 'secret-pass', 'newsletter' => '1',
        ])->assertRedirect(route('account.dashboard'));

        $row = DB::table('customers')->where('email', 'maria@example.test')->first();
        $this->assertSame($this->default->id, (int) $row->customer_group_id);
        $this->assertTrue(Hash::check('secret-pass', $row->password));
        $this->assertTrue((bool) $row->newsletter);
        $this->assertCount(1, $events);
        $this->assertTrue($events[0]->created);
    }

    public function test_the_profile_writes_through_the_writer(): void
    {
        $customer = $this->customer();
        $events = $this->savedEvents();

        $this->actingAs($customer, 'customer')
            ->post(route('account.profile.update'), ['first_name' => 'Juan', 'last_name' => 'Santos', 'telephone' => '9170000000'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['last_name' => ['Dela Cruz', 'Santos'], 'telephone' => [null, '9170000000']], $events[0]->changes);
    }

    public function test_the_address_book_keeps_one_default_and_promotes_the_lowest_id(): void
    {
        $customer = $this->customer();
        $as = $this->actingAs($customer, 'customer');

        foreach (['Manila A', 'Manila B', 'Manila C'] as $street) {
            $as->post(route('account.addresses.store'), $this->manila(['address_1' => $street]))->assertSessionHasNoErrors();
        }
        [$first, $second, $third] = $customer->addresses()->orderBy('id')->pluck('id')->all();
        $this->assertSame([$first], $customer->addresses()->where('is_default', true)->pluck('id')->all());

        $as->post(route('account.addresses.default', $third))->assertSessionHasNoErrors();
        $this->assertSame([$third], $customer->addresses()->where('is_default', true)->pluck('id')->all());

        // Deleting the default makes the lowest remaining id the default.
        $as->delete(route('account.addresses.destroy', $third));
        $this->assertSame([$first], $customer->addresses()->where('is_default', true)->pluck('id')->all());

        // An edit that leaves "default" unticked keeps the default where it is.
        $as->put(route('account.addresses.update', $first), $this->manila(['address_1' => 'Manila A2']))->assertSessionHasNoErrors();
        $this->assertSame([$first], $customer->addresses()->where('is_default', true)->pluck('id')->all());
        $as->put(route('account.addresses.update', $second), $this->manila(['is_default' => '1']))->assertSessionHasNoErrors();
        $this->assertSame([$second], $customer->addresses()->where('is_default', true)->pluck('id')->all());
    }

    public function test_the_address_book_refuses_a_missing_barangay_and_another_customers_address(): void
    {
        $customer = $this->customer();
        $other = Customer::create(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'password' => 'secret-pass']);
        $foreign = $other->addresses()->create($this->manila());

        $this->actingAs($customer, 'customer')
            ->post(route('account.addresses.store'), $this->manila(['barangay' => '']))
            ->assertSessionHasErrors(['barangay' => 'Choose a barangay.']);
        $this->assertSame(0, $customer->addresses()->count());

        $this->actingAs($customer, 'customer')->delete(route('account.addresses.destroy', $foreign))->assertForbidden();
        $this->assertTrue($foreign->fresh() !== null);
    }

    public function test_the_checkout_saves_a_new_address_through_the_writer(): void
    {
        $customer = $this->customer();

        $this->actingAs($customer, 'customer')
            ->postJson(route('checkout.address.save'), $this->manila())
            ->assertOk()
            ->assertJsonPath('address.telephone', '9171234567')
            ->assertJsonPath('address.country_code', 'PH')
            ->assertJsonPath('address.is_default', true);

        $this->actingAs($customer, 'customer')
            ->postJson(route('checkout.address.save'), $this->manila(['barangay' => '']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['barangay']);
        $this->assertSame(1, $customer->addresses()->count());
    }

    public function test_a_new_customer_on_an_admin_order_gets_the_shipping_address(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('admin.orders.store'), $this->adminOrder(['is_new_customer' => '1', 'shipping_phone' => '9171234567']))
            ->assertSessionHasNoErrors();

        $customer = Customer::where('email', 'maria@example.test')->sole();
        $this->assertSame($this->default->id, $customer->customer_group_id);
        $this->assertNotNull($customer->password);
        $address = $customer->addresses()->sole();
        $this->assertSame(['9171234567', true, 'PH'], [$address->telephone, $address->is_default, $address->country_code]);
        $this->assertSame($customer->id, (int) DB::table('orders')->latest('id')->value('customer_id'));
    }

    public function test_a_new_customer_on_an_admin_order_with_a_taken_email_is_refused_and_nothing_is_placed(): void
    {
        $this->actingAs(User::factory()->create());
        Customer::create(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test', 'password' => 'secret-pass']);
        $orders = DB::table('orders')->count();

        $this->post(route('admin.orders.store'), $this->adminOrder(['is_new_customer' => '1']))
            ->assertSessionHasErrors('email');

        $this->assertSame(1, Customer::where('email', 'maria@example.test')->count());
        $this->assertSame($orders, DB::table('orders')->count());
    }

    public function test_the_admin_customer_form_keeps_address_ids_and_reports_a_refusal_under_its_row(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = $this->customer();
        $kept = $customer->addresses()->create($this->manila(['is_default' => true]));
        $dropped = $customer->addresses()->create($this->manila(['address_1' => 'Old Street']));

        $form = [
            'first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', 'enabled' => '1', 'newsletter' => '0',
            'addresses' => [
                array_merge($this->manila(['address_1' => 'New Street']), ['id' => $kept->id]),
                array_merge($this->manila(['barangay' => '']), ['id' => '']),
            ],
        ];
        $this->put(route('admin.customers.update', $customer), $form)
            ->assertSessionHasErrors(['addresses.1.barangay' => 'Choose a barangay.']);
        $this->assertSame('1046 Demo Street', $kept->fresh()->address_1);
        $this->assertNotNull($dropped->fresh());

        unset($form['addresses'][1]);
        $this->put(route('admin.customers.update', $customer), $form)->assertRedirect(route('admin.customers.index'));
        $this->assertSame([$kept->id], $customer->addresses()->pluck('id')->all());
        $this->assertSame('New Street', $kept->fresh()->address_1);
        $this->assertNull($dropped->fresh());
    }

    public function test_admin_deletes_remove_the_customer_with_its_cart(): void
    {
        $this->actingAs(User::factory()->create());
        $customer = $this->customer();
        $customer->addresses()->create($this->manila());
        DB::table('carts')->insert(['store_id' => 1, 'customer_id' => $customer->id, 'session_id' => 'demo-session', 'created_at' => now(), 'updated_at' => now()]);

        $this->delete(route('admin.customers.destroy', $customer))->assertRedirect(route('admin.customers.index'));

        $this->assertNull($customer->fresh());
        $this->assertSame(0, DB::table('customer_addresses')->count());
        $this->assertSame(0, DB::table('carts')->where('customer_id', $customer->id)->count());
    }

    public function test_the_admin_group_form_uses_the_group_writer(): void
    {
        $this->actingAs(User::factory()->create());
        Event::fake([CustomerGroupsChanged::class]);

        $this->post(route('admin.customer-groups.store'), ['name' => 'Resellers', 'is_default' => '0'])
            ->assertSessionHasNoErrors();
        $resellers = CustomerGroup::where('name', 'Resellers')->sole();
        Event::assertDispatched(CustomerGroupsChanged::class, fn ($e) => $e->change === 'created' && $e->groupId === $resellers->id);

        $this->post(route('admin.customer-groups.store'), ['name' => 'RESELLERS', 'is_default' => '0'])
            ->assertSessionHasErrors(['name' => 'A customer group named RESELLERS already exists.']);

        // The form cannot switch the default off; making another group the default moves it.
        $this->put(route('admin.customer-groups.update', $this->default), ['name' => $this->default->name, 'is_default' => '0'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($this->default->fresh()->is_default);
        $this->post(route('admin.customer-groups.default', $resellers))->assertSessionHasNoErrors();
        $this->assertFalse($this->default->fresh()->is_default);
        $this->assertTrue($resellers->fresh()->is_default);
    }

    public function test_an_admin_group_delete_in_use_is_refused_with_its_uses(): void
    {
        $this->actingAs(User::factory()->create());
        $resellers = CustomerGroup::create(['name' => 'Resellers']);
        CustomerRows::discount($resellers->id);
        CustomerRows::customer(['customer_group_id' => $resellers->id]);

        $this->from(route('admin.customer-groups.index'))
            ->delete(route('admin.customer-groups.destroy', $resellers))
            ->assertRedirect(route('admin.customer-groups.index'))
            ->assertSessionHasErrors(['group' => 'Resellers is used by 1 discount and 1 customer.']);
        $this->assertNotNull($resellers->fresh());

        $this->delete(route('admin.customer-groups.destroy', $this->default))
            ->assertSessionHasErrors(['group' => "{$this->default->name} is the default group and cannot be deleted."]);

        $unused = CustomerGroup::create(['name' => 'Retail']);
        $this->delete(route('admin.customer-groups.destroy', $unused))->assertSessionHas('status');
        $this->assertNull($unused->fresh());
    }

    /** @return array<string, mixed> */
    private function adminOrder(array $overrides = []): array
    {
        $status = OrderStatus::firstOrCreate(['store_id' => 1, 'name' => 'Pending'], ['sort_order' => 1]);

        return array_merge([
            'store_id' => 1, 'order_status_id' => $status->id,
            'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.test',
            'shipping_first_name' => 'Maria', 'shipping_last_name' => 'Santos', 'shipping_address_1' => '1046 Demo Street',
            'shipping_country_id' => $this->ph->id, 'shipping_state' => 'Metro Manila', 'shipping_city' => 'Manila',
            'shipping_district' => 'Sampaloc', 'shipping_barangay' => 'Barangay 556',
            'payment_method' => 'cod', 'shipping_method' => 'flat',
            'items' => [['name' => 'Demo cable', 'price' => 500, 'quantity' => 1]],
        ], $overrides);
    }
}
