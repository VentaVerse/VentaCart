<?php

namespace App\Http\Controllers\Admin\Customers;

use App\Http\Controllers\Controller;
use App\Models\CustomerGroup;
use App\Support\Customers\CustomerGroups;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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

    public function store(Request $request, CustomerGroups $groups)
    {
        $validated = $request->validate($this->rules());

        $groups->actingAs($request->user())->create($this->fields($validated));

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group created successfully.');
    }

    public function edit(CustomerGroup $customerGroup)
    {
        return view('admin.customers.customer-groups.form', [
            'group' => $customerGroup,
        ]);
    }

    /** Unticking "default" on the default group is refused: another group is made the default instead. */
    public function update(Request $request, CustomerGroup $customerGroup, CustomerGroups $groups)
    {
        $validated = $request->validate($this->rules());

        $groups->actingAs($request->user())->update($customerGroup, $this->fields($validated));

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group updated successfully.');
    }

    /**
     * The default group, and a group anything in the store still names, are kept; the reason
     * shows on the list.
     */
    public function destroy(Request $request, CustomerGroup $customerGroup, CustomerGroups $groups)
    {
        try {
            $groups->actingAs($request->user())->delete($customerGroup);
        } catch (ValidationException $e) {
            return redirect()->route('admin.customer-groups.index')
                ->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('admin.customer-groups.index')
            ->with('success', 'Customer group deleted.');
    }

    /**
     * The form's checks; the writer holds the name's uniqueness (within the store, whatever
     * the case) and the default's rules.
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:' . CustomerGroups::NAME_MAX],
            'description' => ['nullable', 'string', 'max:' . CustomerGroups::DESCRIPTION_MAX],
            'is_default' => ['boolean'],
        ];
    }

    /** @return array{name: string, description: ?string, is_default?: bool} */
    private function fields(array $validated): array
    {
        $fields = ['name' => $validated['name'], 'description' => $validated['description'] ?? null];
        if (array_key_exists('is_default', $validated)) {
            $fields['is_default'] = (bool) $validated['is_default'];
        }

        return $fields;
    }
}
