<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttributeRequest;
use App\Models\Attribute;
use App\Models\AttributeGroup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Attributes: the named facts products carry (origin, weight, lens width),
 * listed under their groups. A group is named on the attribute form and
 * disappears when its last attribute goes.
 */
class AttributeController extends Controller
{
    /**
     * One page of attributes in group order, each with its group (and the group's attribute
     * count, for its heading row) and the number of products that carry a value for it. A search
     * matches the attribute's name or its group's name.
     */
    public function index(Request $request)
    {
        $search = $request->input('search');
        $search = is_string($search) ? mb_substr(trim($search), 0, 200) : '';

        // The pager's rows choice, bounded to the sizes it offers.
        $perPage = (int) $request->input('per', 20);
        $perPage = in_array($perPage, [20, 50, 100], true) ? $perPage : 20;

        $attributes = Attribute::query()
            ->select('attributes.*')
            ->join('attribute_groups', 'attribute_groups.id', '=', 'attributes.attribute_group_id')
            ->with(['group' => fn ($q) => $q->withCount('attributes')])
            ->withCount('values')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('attributes.name', 'like', "%{$search}%")
                ->orWhere('attribute_groups.name', 'like', "%{$search}%")))
            ->orderBy('attribute_groups.sort_order')->orderBy('attribute_groups.name')->orderBy('attribute_groups.id')
            ->orderBy('attributes.sort_order')->orderBy('attributes.name')->orderBy('attributes.id')
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.catalog.attributes.index', compact('attributes', 'search'));
    }

    public function create()
    {
        return view('admin.catalog.attributes.form', ['attribute' => null, 'groupNames' => $this->groupNames()]);
    }

    public function store(AttributeRequest $request)
    {
        DB::transaction(fn () => Attribute::create($this->fields($request)));

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute created.');
    }

    public function edit(Attribute $attribute)
    {
        return view('admin.catalog.attributes.form', ['attribute' => $attribute->load('group')->loadCount('values'), 'groupNames' => $this->groupNames()]);
    }

    public function update(AttributeRequest $request, Attribute $attribute)
    {
        DB::transaction(function () use ($request, $attribute) {
            $old = $attribute->attribute_group_id;
            $attribute->update($this->fields($request));
            $this->dropIfEmpty($old);
        });

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute updated.');
    }

    public function destroy(Attribute $attribute)
    {
        DB::transaction(function () use ($attribute) {
            $group = $attribute->attribute_group_id;
            $attribute->delete();
            $this->dropIfEmpty($group);
        });

        return redirect()->route('admin.attributes.index')->with('success', 'Attribute deleted.');
    }

    private function fields(AttributeRequest $request): array
    {
        $data = $request->validated();
        $group = AttributeGroup::firstOrCreate(['name' => trim($data['group'])]);

        return [
            'attribute_group_id' => $group->id,
            'name' => trim($data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_filterable' => $request->boolean('is_filterable'),
            'show_on_card' => $request->boolean('show_on_card'),
        ];
    }

    private function dropIfEmpty(int $groupId): void
    {
        AttributeGroup::whereKey($groupId)->whereDoesntHave('attributes')->delete();
    }

    private function groupNames(): array
    {
        return AttributeGroup::orderBy('name')->pluck('name')->all();
    }
}
