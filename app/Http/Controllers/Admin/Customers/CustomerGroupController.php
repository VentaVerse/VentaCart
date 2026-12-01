<?php

namespace App\Http\Controllers\Admin\Customers;

use App\Http\Controllers\Controller;
use App\Models\CustomerGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomerGroupController extends Controller
{
    public function index(Request $request)
    {
        $query = CustomerGroup::withCount('customers');

        if ($request->filled('store_id')) {
            $query->where('store_id', $request->input('store_id'));
        }

        $groups = $query->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.customers.customer-groups.index', compact('groups'));
    }

    public function create()
    {
        return view('admin.customers.customer-groups.form', [
            'group' => null,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->rules($request));

        if (!empty($validated['is_default'])) {
            CustomerGroup::where('store_id', $validated['store_id'])->update(['is_default' => false]);
        }

        CustomerGroup::create($validated);

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group created successfully.');
    }

    public function edit(CustomerGroup $customerGroup)
    {
        return view('admin.customers.customer-groups.form', [
            'group' => $customerGroup,
        ]);
    }

    public function update(Request $request, CustomerGroup $customerGroup)
    {
        $validated = $request->validate($this->rules($request, $customerGroup));

        if (!empty($validated['is_default'])) {
            CustomerGroup::where('store_id', $validated['store_id'])
                ->where('id', '!=', $customerGroup->id)
                ->update(['is_default' => false]);
        }

        $customerGroup->update($validated);

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group updated successfully.');
    }

    public function destroy(CustomerGroup $customerGroup)
    {
        if ($customerGroup->customers()->count() > 0) {
            return redirect()->route('admin.customer-groups.index')
                ->with('error', 'Cannot delete a group that has customers. Move them first.');
        }

        // A product shown only to this group would become visible to every
        // customer if its row went with the group, so the database refuses.
        if (DB::table('customer_group_product')->where('customer_group_id', $customerGroup->id)->exists()) {
            return redirect()->route('admin.customer-groups.index')
                ->with('error', 'Cannot delete a group that products are limited to. Change those products first.');
        }

        $customerGroup->delete();

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group deleted.');
    }

    /** A group's name is unique within its store and fits the 64-character column. */
    private function rules(Request $request, ?CustomerGroup $group = null): array
    {
        return [
            'store_id' => ['required', 'exists:stores,id'],
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('customer_groups', 'name')
                    ->where('store_id', (int) $request->input('store_id'))
                    ->ignore($group?->id),
            ],
            'description' => ['nullable', 'string'],
            'is_default' => ['boolean'],
        ];
    }
}
