{{-- The category list: an indented tree in tree order, each category with its full path, product
     and subcategory counts and status, its row menu and the bulk bar. Search and the status links
     keep the matching categories, still in tree order, each with its full path.

     On the whole list a category moves with its subcategories, by its handle: dragged, where it
     is dropped sets its place and how far left or right its level; or with the arrow keys, Up
     and Down among its siblings, Right under the sibling above, Left one level out. Nothing is
     saved as it moves: the arranged order sits in the order form's one field, every category
     with its level, and is saved from the header or the save bar like any edit. A filtered list
     is not the whole tree, so it offers no arranging. The moves are the kit's tree list
     (data-tree), which keeps each row's path and subcategory count current as it moves. --}}
@php
    $list = route('admin.categories.index');
    $bulkForm = 'categories-bulk';
    $orderForm = 'category-order';
    $status = in_array(request('status'), ['active', 'inactive'], true) ? request('status') : null;
    $searched = request()->filled('search');
    $firstUse = $rows === [] && ! $filtered;
    $reorder = ! $filtered && count($rows) > 1;
    $line = $filtered ? null : match (count($rows)) { 0 => null, 1 => '1 category.', default => number_format(count($rows)).' categories.' };

    // The order as loaded: every category with its level.
    $order = [];
    foreach ($rows as $row) {
        $order[] = [(int) $row['category']->id, (int) $row['depth']];
    }

    // The status choice is a set of links that keep the search.
    $statusUrl = fn (?string $value): string => route('admin.categories.index', array_filter([
        'search' => $searched ? (string) request('search') : null,
        'status' => $value,
    ]));
@endphp
<x-admin.page title="Categories" :line="$line" :styles="['resources/css/pages/catalog.css']">
    @unless ($firstUse)
        <x-slot:actions>
            @if ($reorder)
                <x-ui.button type="submit" :form="$orderForm" class="order-save">Save order</x-ui.button>
            @endif
            <x-ui.button variant="primary" icon="plus" :href="route('admin.categories.create')">New category</x-ui.button>
        </x-slot:actions>
    @endunless
    @if ($reorder)
        <x-slot:savebar>
            <x-ui.savebar :form="$orderForm" save-label="Save order" />
        </x-slot:savebar>
    @endif
    @if ($errors->has('ids') || $errors->has('ids.*') || $errors->has('active') || $errors->has('order'))
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $errors->first('ids') ?: ($errors->first('ids.*') ?: ($errors->first('active') ?: $errors->first('order'))) }}</strong></x-ui.banner>
        </x-slot:banners>
    @elseif (is_string(session('error')) && session('error') !== '')
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ session('error') }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Categories">
                <label class="lsearch">
                    <span class="sr-only">Search categories</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Category name" maxlength="200">
                </label>
                @if ($status !== null)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
            </form>
            <nav class="seg" aria-label="Status">
                <a class="seg__opt" href="{{ $statusUrl(null) }}" @if ($status === null) aria-current="true" @endif>All</a>
                <a class="seg__opt" href="{{ $statusUrl('active') }}" @if ($status === 'active') aria-current="true" @endif>Enabled</a>
                <a class="seg__opt" href="{{ $statusUrl('inactive') }}" @if ($status === 'inactive') aria-current="true" @endif>Disabled</a>
            </nav>
            @if ($filtered && $rows !== [])
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">{{ $status === null ? 'Clear search' : 'Clear filters' }}</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($rows === [])
        <section class="sheet" aria-label="Categories">
            @if ($filtered)
                @if ($status === null)
                    <x-ui.empty icon="search" title="No categories match this search" line="Try another name.">
                        <x-ui.button :href="$list">Clear search</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="search" title="No categories match these filters" line="Try another search or status.">
                        <x-ui.button :href="$list">Clear filters</x-ui.button>
                    </x-ui.empty>
                @endif
            @else
                <x-ui.empty icon="box" title="No categories yet" line="Categories sort products into a tree.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.categories.create')">New category</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <form id="{{ $bulkForm }}" method="POST" action="{{ route('admin.categories.bulk-status') }}">@csrf</form>
        <x-ui.table caption="Categories" class="table-categories" :data-tree="$reorder ? $orderForm.'-field' : null">
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.categories.bulk-status')" name="active" value="1">Enable</x-ui.button>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.categories.bulk-status')" name="active" value="0">Disable</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm" :formaction="route('admin.categories.bulk-delete')"
                        data-confirm="Delete the selected categories?"
                        data-confirm-text="This cannot be undone. Their subcategories move up a level."
                        data-confirm-label="Delete">Delete</x-ui.button>
                </x-ui.bulk-bar>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every category on this page" data-all-check /></label></th>
                    @if ($reorder)
                        <th class="col-handle"><span class="sr-only">Move</span></th>
                    @endif
                    <th>Category</th>
                    <th class="num col-count">Products</th>
                    <th class="num col-count hide-phone">Subcategories</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($rows as $row)
                @php
                    $category = $row['category'];
                    $id = (int) $category->id;
                    $edit = route('admin.categories.edit', $category);
                    $enabled = (bool) $category->is_active;
                @endphp
                <tr data-category="{{ $id }}" data-depth="{{ (int) $row['depth'] }}" @if ($reorder) data-tree-id="{{ $id }}" @endif>
                    <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.\Illuminate\Support\Str::limit($category->name, 60)" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    @if ($reorder)
                        <td class="col-handle">
                            <button type="button" class="tree-handle" data-tree-handle
                                aria-label="Move {{ \Illuminate\Support\Str::limit($category->name, 60) }}: drag, or use the arrow keys"
                                title="Drag to move. Left and right change the level."><x-ui.icon name="grip" /></button>
                        </td>
                    @endif
                    <td class="who">
                        <span class="tree-name">
                            <a class="rowlink" href="{{ $edit }}" data-tree-name>{{ $category->name }}</a>
                            <span class="who__desc" data-path data-tree-path @if ($row['path'] === $category->name) hidden @endif>{{ $row['path'] !== $category->name ? $row['path'] : '' }}</span>
                        </span>
                    </td>
                    <td class="num"><span class="mono" data-products>{{ number_format((int) $category->products_count) }}</span></td>
                    <td class="num hide-phone"><span class="mono" data-children data-tree-children>{{ number_format((int) $category->children_count) }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$enabled ? 'good' : 'neutral'">{{ $enabled ? 'Enabled' : 'Disabled' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$category->name" :id="'category-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.categories.destroy', $category) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$category->name.'?'"
                                    data-confirm-text="This cannot be undone. Its subcategories move up a level."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>

        @if ($reorder)
            {{-- The arranged order: every category in display order with its level. --}}
            <form id="{{ $orderForm }}" method="POST" action="{{ route('admin.categories.arrange') }}" data-save-mode="supplied" hidden>
                @csrf
                <input type="hidden" name="order" id="{{ $orderForm }}-field" value="{{ json_encode($order) }}">
            </form>
        @endif
    @endif
</x-admin.page>
