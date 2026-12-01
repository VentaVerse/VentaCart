{{-- The attribute list: search, then each attribute group as a heading row with its attributes
     below, showing the filterable and show on card flags and the product count, and each
     attribute's row menu; then the pager. A group is named on the attribute form and goes when
     its last attribute goes, so it has no page or menu of its own. The rows are paged; a group
     split over two pages has its heading row on each. With no attributes at all, the empty state
     holds the page's one primary and there is nothing to search. --}}
@php
    $list = route('admin.attributes.index');
    $filtered = $search !== '';
    $total = $attributes->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 attribute.', default => number_format($total).' attributes.' };
    $groups = $attributes->getCollection()->groupBy('attribute_group_id');
@endphp
<x-admin.page title="Attributes" :line="$line" :styles="['resources/css/pages/catalog.css']">
    @unless ($firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.attributes.create')">New attribute</x-ui.button>
        </x-slot:actions>
    @endunless

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Attributes">
                <x-ui.page-size-kept :default="20" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search attributes and groups</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Attribute or group name" maxlength="200">
                </label>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Attributes">
            @if ($filtered)
                <x-ui.empty icon="search" title="No attributes match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No attributes yet" line="An attribute is a fact a product carries, such as origin, weight or lens width. Cards can show it and shoppers can filter by it.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.attributes.create')">New attribute</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Attributes by group" :rows="false">
            <x-slot:head>
                <tr>
                    <th>Attribute</th>
                    <th class="col-status">Filterable</th>
                    <th class="col-status hide-phone">On cards</th>
                    <th class="num col-count">Products</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($groups as $groupId => $rows)
                @php
                    $group = $rows->first()->group;
                    $count = (int) $group->attributes_count;
                @endphp
                <tr class="group-row" data-group="{{ (int) $groupId }}">
                    {{-- Three columns, then a filler cell that leaves with the On cards column on a
                         phone, so the heading always spans exactly the columns shown. --}}
                    <th scope="colgroup" colspan="3">
                        {{ $group->name }}
                        <span class="group-row__count">{{ match ($count) { 0 => 'No attributes', 1 => '1 attribute', default => number_format($count).' attributes' } }}</span>
                    </th>
                    <td class="hide-phone" aria-hidden="true"></td>
                    <td class="col-menu" aria-hidden="true"></td>
                </tr>
                @foreach ($rows as $attribute)
                    @php
                        $id = (int) $attribute->id;
                        $edit = route('admin.attributes.edit', $attribute);
                    @endphp
                    <tr data-attribute="{{ $id }}" data-group-of="{{ (int) $groupId }}">
                        <td class="attr-name"><a class="rowlink" href="{{ $edit }}">{{ $attribute->name }}</a></td>
                        <td class="col-status" data-filterable="{{ $attribute->is_filterable ? 1 : 0 }}"><x-ui.badge :state="$attribute->is_filterable ? 'good' : 'neutral'">{{ $attribute->is_filterable ? 'Yes' : 'No' }}</x-ui.badge></td>
                        <td class="col-status hide-phone" data-show-on-card="{{ $attribute->show_on_card ? 1 : 0 }}"><x-ui.badge :state="$attribute->show_on_card ? 'good' : 'neutral'">{{ $attribute->show_on_card ? 'Yes' : 'No' }}</x-ui.badge></td>
                        <td class="num"><span class="mono" data-products>{{ number_format((int) $attribute->values_count) }}</span></td>
                        <td class="col-menu">
                            <x-ui.row-menu :label="'Actions for '.$attribute->name" :id="'attribute-menu-'.$id">
                                <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.attributes.destroy', $attribute) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$attribute->name.'?'"
                                        data-confirm-text="This removes the attribute and its value from every product. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$attributes" :default="20" param="per" />
    @endif
</x-admin.page>
