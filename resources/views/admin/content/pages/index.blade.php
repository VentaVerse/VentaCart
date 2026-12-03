{{-- The store pages list: search by title and the status filter, then each page with its address
     in the store, its sort order and status, its row menu, and the pager. Delete asks first
     through the kit's confirm. With no pages at all, the empty state holds the page's one primary
     and there is nothing to search. On a phone each page is a card. --}}
@php
    $list = route('admin.pages.index');
    $total = $pages->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 page.', default => number_format($total).' pages.' };
@endphp
<x-admin.page title="Pages" :line="$line" :styles="['resources/css/pages/content.css']">
    @unless ($firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.pages.create')">New page</x-ui.button>
        </x-slot:actions>
    @endunless

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Pages">
                <x-ui.page-size-kept :default="20" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search pages</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Page title" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Status</span>
                    <select class="select" name="status" data-list-filter="status">
                        <option value="">Any status</option>
                        <option value="active" @selected($status === 'active')>Active</option>
                        <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Pages">
            @if ($filtered)
                <x-ui.empty icon="search" title="No pages match" line="Try another title or status.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="file" title="No pages yet" line="Store pages such as About us, Terms or Delivery live here.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.pages.create')">New page</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <x-ui.table caption="Pages" phone="cards" class="table-content table-pages">
            <x-slot:head>
                <tr>
                    <th>Title</th>
                    <th>Address</th>
                    <th class="num col-order">Order</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($pages as $page)
                @php
                    $id = (int) $page->id;
                    $edit = route('admin.pages.edit', $page);
                @endphp
                <tr data-page="{{ $id }}" @class(['is-off' => ! $page->is_active])>
                    <td class="is-wide" data-label="Title"><a class="rowlink" href="{{ $edit }}">{{ $page->title }}</a></td>
                    <td class="is-wide" data-label="Address"><a class="link mono content-url" href="{{ url('/'.$page->slug) }}" target="_blank" rel="noopener">/{{ $page->slug }}</a></td>
                    <td class="num" data-label="Order"><span class="mono">{{ $page->sort_order }}</span></td>
                    <td class="col-status" data-label="Status"><x-ui.badge :state="$page->is_active ? 'good' : 'neutral'">{{ $page->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="col-menu" data-label="">
                        <x-ui.row-menu :label="'Actions for '.$page->title" :id="'page-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <x-ui.menu-item icon="eye" :href="url('/'.$page->slug)" target="_blank" rel="noopener">View in store</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.pages.destroy', $page) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$page->title.'?'"
                                    data-confirm-text="This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$pages" :default="20" param="per" />
    @endif
</x-admin.page>
