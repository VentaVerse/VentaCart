<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Country;
use App\Models\CustomerAddress;
use App\Support\AddressRules;
use App\Support\Customers\CustomerWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountAddressController extends Controller
{
    public function index()
    {
        $customer = Auth::guard('customer')->user();
        $addresses = $customer->addresses()->with('countryRecord')->latest()->get();

        return view('account.addresses', compact('addresses'));
    }

    public function create()
    {
        $countries = Country::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'iso2', 'name']);

        $address = null;

        return view('account.address-form', compact('countries', 'address'));
    }

    /** The first address is the default; a new one marked default takes it over. */
    public function store(Request $request, CustomerWriter $writer)
    {
        $customer = Auth::guard('customer')->user();
        $validated = $request->validate(AddressRules::address());
        $validated['is_default'] = $request->boolean('is_default');

        $writer->saveAddress($customer, null, $validated);

        return redirect()->route('account.addresses')->with('success', 'Address added successfully.');
    }

    public function edit(CustomerAddress $address)
    {
        abort_if($address->customer_id !== Auth::guard('customer')->id(), 403);

        $countries = Country::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'iso2', 'name']);

        return view('account.address-form', compact('countries', 'address'));
    }

    /** Leaving "default" unticked keeps the address's standing; ticking it makes it the default. */
    public function update(Request $request, CustomerAddress $address, CustomerWriter $writer)
    {
        $customer = Auth::guard('customer')->user();
        abort_if($address->customer_id !== $customer->id, 403);

        $validated = $request->validate(AddressRules::address());
        if ($request->boolean('is_default')) {
            $validated['is_default'] = true;
        }

        $writer->saveAddress($customer, $address->id, $validated);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'address' => $address->fresh(),
                'addresses' => $customer->addresses()->latest()->get(),
            ]);
        }

        return redirect()->route('account.addresses')->with('success', 'Address updated successfully.');
    }

    /** Deleting the default makes the oldest remaining address (lowest id) the default. */
    public function destroy(CustomerAddress $address, CustomerWriter $writer)
    {
        abort_if($address->customer_id !== Auth::guard('customer')->id(), 403);

        $writer->deleteAddress(Auth::guard('customer')->user(), $address->id);

        return redirect()->route('account.addresses')->with('success', 'Address deleted.');
    }

    public function setDefault(CustomerAddress $address, CustomerWriter $writer)
    {
        abort_if($address->customer_id !== Auth::guard('customer')->id(), 403);

        $writer->makeDefaultAddress(Auth::guard('customer')->user(), $address->id);

        return redirect()->route('account.addresses')->with('success', 'Default address updated.');
    }
}
