<?php

namespace App\Http\Controllers\Admin\Customers;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use App\Support\Customers\CustomerWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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

    public function store(Request $request, CustomerWriter $writer)
    {
        $validated = $this->validateCustomer($request);

        DB::transaction(function () use ($request, $validated, $writer): void {
            $customer = $writer->create($this->details($validated));
            $this->syncAddresses($writer, $customer, $request);
        });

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

    public function update(Request $request, Customer $customer, CustomerWriter $writer)
    {
        $validated = $this->validateCustomer($request, $customer->id);

        DB::transaction(function () use ($request, $validated, $writer, $customer): void {
            $writer->update($customer, $this->details($validated));
            $this->syncAddresses($writer, $customer, $request);
        });

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer updated successfully.');
    }

    /** Its addresses go with it, and its cart (the model's own hook); its orders stay. */
    public function destroy(Customer $customer, CustomerWriter $writer)
    {
        $writer->delete($customer);

        return redirect()->route('admin.customers.index')
            ->with('success', 'Customer deleted successfully.');
    }

    /**
     * The form's checks. The writer holds the same limits; these keep the form's own
     * messages. An address's required levels are the writer's to check.
     */
    protected function validateCustomer(Request $request, ?int $customerId = null): array
    {
        $rules = [
            'customer_group_id' => ['nullable', 'exists:customer_groups,id'],
            'first_name' => ['required', 'string', 'max:128'],
            'last_name' => ['required', 'string', 'max:128'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('customers')->where('store_id', (int) config('app.store_id', 1))->ignore($customerId),
            ],
            'telephone' => ['nullable', 'string', 'max:32'],
            'enabled' => ['boolean'],
            'addresses.*.postcode' => ['nullable', 'string', 'max:16'],
            'addresses.*.telephone' => ['nullable', 'string', 'max:32'],
            'newsletter' => ['boolean'],
            'password' => $customerId ? ['nullable', 'string', 'min:8'] : ['required', 'string', 'min:8'],
        ];

        return $request->validate($rules);
    }

    /**
     * The customer's own fields as the writer takes them. A blank password on a change keeps
     * the old one.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function details(array $validated): array
    {
        return Arr::only($validated, [
            'customer_group_id', 'first_name', 'last_name', 'email', 'telephone', 'enabled', 'newsletter', 'password',
        ]);
    }

    /**
     * The form sends the whole address list: a row with an id changes that address, a row
     * without one adds an address, a row with no street is skipped, and an address left out is
     * deleted. A refusal is reported under the row it came from.
     */
    protected function syncAddresses(CustomerWriter $writer, Customer $customer, Request $request): void
    {
        $existing = CustomerAddress::where('customer_id', $customer->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $keepIds = [];

        foreach ($request->input('addresses', []) as $i => $data) {
            if (! is_array($data) || empty($data['address_1'])) {
                continue;
            }

            $fields = [
                'first_name' => $data['first_name'] ?? $customer->first_name,
                'last_name' => $data['last_name'] ?? $customer->last_name,
                'address_1' => $data['address_1'],
                'city' => $data['city'] ?? null,
                'district' => $data['district'] ?? null,
                'barangay' => $data['barangay'] ?? null,
                'state' => $data['state'] ?? null,
                'postcode' => $data['postcode'] ?? null,
                'telephone' => $data['telephone'] ?? null,
                'country_id' => $data['country_id'] ?? null,
                'is_default' => ! empty($data['is_default']),
            ];

            // An id that is not one of this customer's addresses is treated as a new row.
            $id = (int) ($data['id'] ?? 0);
            $id = in_array($id, $existing, true) ? $id : null;

            try {
                $keepIds[] = $writer->saveAddress($customer, $id, $fields)->id;
            } catch (ValidationException $e) {
                throw ValidationException::withMessages(
                    collect($e->errors())->mapWithKeys(fn ($messages, $key) => ["addresses.{$i}.{$key}" => $messages])->all()
                );
            }
        }

        foreach (array_diff($existing, $keepIds) as $removed) {
            $writer->deleteAddress($customer, $removed);
        }
    }
}
