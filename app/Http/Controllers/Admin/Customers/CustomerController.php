<?php

namespace App\Http\Controllers\Admin\Customers;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerGroup;
use App\Services\Address\DeepAddressRules;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $query = Customer::with(['customerGroup']);

        if ($request->filled('store_id')) {
            $query->where('store_id', $request->input('store_id'));
        }

        if ($request->filled('customer_group_id')) {
            $query->where('customer_group_id', $request->input('customer_group_id'));
        }

        if ($request->filled('status')) {
            $query->where('enabled', $request->input('status') === 'active');
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            // Every typed word must appear in the name, so a middle name
            // between the first and last name no longer hides the customer.
            // Email and telephone are matched whole: they are single tokens.
            \App\Support\NameSearch::apply($query, $search, ['email', 'telephone']);
        }

        $customers = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();
        $customerGroups = CustomerGroup::orderBy('name')->get();

        return view('admin.customers.customers.index', compact('customers', 'customerGroups'));
    }

    public function create()
    {
        $customerGroups = CustomerGroup::orderBy('name')->get();
        $countries = Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.customers.customers.form', [
            'customer' => null,
            'customerGroups' => $customerGroups,
            'countries' => $countries,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateCustomer($request);
        $validated['password'] = Hash::make($validated['password']);

        $customer = Customer::create($validated);

        $this->syncAddresses($customer, $request);

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer created successfully.');
    }

    public function edit(Customer $customer)
    {
        $customer->load('addresses', 'activities');
        $customerGroups = CustomerGroup::orderBy('name')->get();
        $countries = Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.customers.customers.form', compact('customer', 'customerGroups', 'countries'));
    }

    public function update(Request $request, Customer $customer)
    {
        $validated = $this->validateCustomer($request, $customer->id);

        if (!empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $customer->update($validated);

        $this->syncAddresses($customer, $request);

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer updated successfully.');
    }

    public function destroy(Customer $customer)
    {
        $customer->addresses()->delete();
        $customer->cart()?->first()?->items()->delete();
        $customer->cart()?->delete();
        $customer->delete();

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer deleted successfully.');
    }

    protected function validateCustomer(Request $request, ?int $customerId = null): array
    {
        $rules = [
            'store_id' => ['required', 'exists:stores,id'],
            'customer_group_id' => ['nullable', 'exists:customer_groups,id'],
            'first_name' => ['required', 'string', 'max:128'],
            'last_name' => ['required', 'string', 'max:128'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('customers')->where('store_id', $request->input('store_id'))->ignore($customerId),
            ],
            'telephone' => ['nullable', 'string', 'max:32'],
            'enabled' => ['boolean'],
            'addresses.*.postcode' => ['nullable', 'string', 'max:16'],
            'addresses.*.telephone' => ['nullable', 'string', 'max:32'],
            'newsletter' => ['boolean'],
        ];

        if ($customerId) {
            $rules['password'] = ['nullable', 'string', 'min:8'];
        } else {
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        $validated = $request->validate($rules);

        // Asked before the customer row is written, so a refused address
        // leaves nothing half saved. Blank rows are skipped, as syncAddresses
        // does, and so is a saved address sent back untouched: changing a
        // customer's group must not wait on an old address's barangay.
        $input = Arr::dot($request->input());
        $saved = $customerId ? CustomerAddress::where('customer_id', $customerId)->get()->keyBy('id') : collect();
        foreach ($request->input('addresses', []) as $i => $address) {
            if (empty($address['address_1'])) {
                continue;
            }
            $before = $saved->get($address['id'] ?? null);
            $untouched = $before && collect(['country_id', 'state', 'city', 'district', 'barangay'])
                ->every(fn ($f) => (string) ($address[$f] ?? '') === (string) ($before->{$f} ?? ''));
            if (!$untouched) {
                app(DeepAddressRules::class)->validate($input, "addresses.{$i}.");
            }
        }

        return $validated;
    }

    protected function syncAddresses(Customer $customer, Request $request): void
    {
        $addressesData = $request->input('addresses', []);
        $keepIds = [];

        foreach ($addressesData as $data) {
            if (empty($data['address_1'])) {
                continue;
            }

            $addressData = [
                'first_name' => $data['first_name'] ?? $customer->first_name,
                'last_name' => $data['last_name'] ?? $customer->last_name,
                'address_1' => $data['address_1'],
                'city' => $data['city'] ?? '',
                'district' => $data['district'] ?? null,
                'barangay' => $data['barangay'] ?? null,
                'state' => $data['state'] ?? null,
                'postcode' => $data['postcode'] ?? null,
                'telephone' => $data['telephone'] ?? null,
                'country_id' => $data['country_id'] ?? null,
                'is_default' => !empty($data['is_default']),
            ];

            if (!empty($data['id'])) {
                $address = $customer->addresses()->find($data['id']);
                if ($address) {
                    $address->update($addressData);
                    $keepIds[] = $address->id;
                }
            } else {
                $address = $customer->addresses()->create($addressData);
                $keepIds[] = $address->id;
            }
        }

        // Delete removed addresses
        $customer->addresses()->whereNotIn('id', $keepIds)->delete();

        // Ensure exactly one default if addresses exist
        if ($customer->addresses()->count() > 0 && !$customer->addresses()->where('is_default', true)->exists()) {
            $customer->addresses()->oldest()->first()->update(['is_default' => true]);
        }
    }
}
