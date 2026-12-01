<?php

namespace App\Support\CustomerAdapters;

use App\Models\Customer;
use App\Services\Address\DeepAddressRules;
use App\Support\Customers\Contracts\CustomerAppFields;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * The store's own customer and address fields, written through the shared customer writer.
 *
 * - password: required when a customer is made, at least 8 characters, kept hashed; left
 *   blank on a change, the old one stays.
 * - newsletter: whether the customer gets the store's newsletter.
 * - email: required, and unique within the customer's store.
 * - country_id on an address: the country chosen from the store's list. The address model
 *   copies its name and code into country and country_code, so those are never sent.
 *
 * A new address, or one whose country, province, city, district or barangay changed, must
 * name every level its country requires. An address sent back untouched is not asked again,
 * so an address saved before a level became required does not block other changes.
 */
class StoreCustomerFields implements CustomerAppFields
{
    public const PASSWORD_MIN = 8;

    /** The address columns the country's required levels are read from. */
    private const LOCATION = ['country_id', 'state', 'city', 'district', 'barangay'];

    public function __construct(private readonly DeepAddressRules $deepAddress) {}

    public function customerRules(?Model $customer): array
    {
        $storeId = $customer?->store_id ?? (int) config('app.store_id', 1);
        $unique = Rule::unique((new Customer)->getTable(), 'email')
            ->where('store_id', $storeId)
            ->ignore($customer?->getKey());

        return [
            'email' => $customer === null ? ['required', $unique] : ['sometimes', 'required', $unique],
            'password' => $customer === null
                ? ['required', 'string', 'min:'.self::PASSWORD_MIN, 'max:255']
                : ['sometimes', 'nullable', 'string', 'min:'.self::PASSWORD_MIN, 'max:255'],
            'newsletter' => ['sometimes', 'boolean'],
        ];
    }

    public function fillCustomer(Model $customer, array $values, bool $creating): void
    {
        if (filled($values['password'] ?? null)) {
            // The model's hashed cast stores it hashed.
            $customer->password = $values['password'];
        }

        if (array_key_exists('newsletter', $values)) {
            $customer->newsletter = (bool) $values['newsletter'];
        }
    }

    public function addressRules(?Model $address): array
    {
        return [
            'country_id' => ['nullable', 'integer', Rule::exists('countries', 'id')],
            'country' => ['prohibited'],
            'country_code' => ['prohibited'],
        ];
    }

    public function fillAddress(Model $address, array $values): void
    {
        if (array_key_exists('country_id', $values)) {
            $address->country_id = $values['country_id'] === null ? null : (int) $values['country_id'];
        }

        if ($address->exists && ! $address->isDirty(self::LOCATION)) {
            return;
        }

        $this->deepAddress->validate($address->only(self::LOCATION));
    }
}
