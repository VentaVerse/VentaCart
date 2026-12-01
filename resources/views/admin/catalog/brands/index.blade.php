{{-- The brand list: search, then each brand with its logo, product count and status, its row
     menu, the bulk bar and the pager. Every action posts to its own write route, and every
     delete asks first through the kit's confirm. With no brands at all, the empty state holds
     the page's one primary and there is nothing to search. --}}
@php
    $list = route('admin.brands.index');
    $bulkForm = 'brands-bulk';
    $filtered = request()->filled('search') || request()->filled('store_id');
    $total = $brands->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 brand.', default => number_format($total).' brands.' };
    $media = app(\App\Support\Media\MediaCache::class);
@endphp
<x-admin.page title="Brands" :line="$line" :styles="['resources/css/pages/catalog.css']">
    @unless ($firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.brands.create')">New brand</x-ui.button>
        </x-slot:actions>
    @endunless
    @if ($errors->has('ids') || $errors->has('ids.*') || $errors->has('active'))
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $errors->first('ids') ?: ($errors->first('ids.*') ?: $errors->first('active')) }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Brands">
                <x-ui.page-size-kept :default="20" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search brands</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Brand name" maxlength="200">
                </label>
                @if (request()->filled('store_id'))
                    <input type="hidden" name="store_id" value="{{ request('store_id') }}">
                @endif
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Brands">
            @if ($filtered)
                <x-ui.empty icon="search" title="No brands match this search" line="Try another name.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No brands yet" line="A brand groups the products made by one maker.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.brands.create')">New brand</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <form id="{{ $bulkForm }}" method="POST" action="{{ route('admin.brands.bulk-status') }}">@csrf</form>
        <x-ui.table caption="Brands">
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.brands.bulk-status')" name="active" value="1">Enable</x-ui.button>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.brands.bulk-status')" name="active" value="0">Disable</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm" :formaction="route('admin.brands.bulk-delete')"
                        data-confirm="Delete the selected brands?"
                        data-confirm-text="This cannot be undone. Their products stay and lose the brand link."
                        data-confirm-label="Delete">Delete</x-ui.button>
                </x-ui.bulk-bar>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every brand on this page" data-all-check /></label></th>
                    <th>Brand</th>
                    <th class="num col-count">Products</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($brands as $brand)
                @php
                    $id = (int) $brand->id;
                    $edit = route('admin.brands.edit', $brand);
                    $thumb = $brand->image ? $media->url($brand->image, 'thumb', true) : null;
                    $enabled = (bool) $brand->is_active;
                @endphp
                <tr data-brand="{{ $id }}">
                    <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.\Illuminate\Support\Str::limit($brand->name, 60)" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    <td>
                        <div class="pname">
                            @if ($thumb)
                                <img class="thumb" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <a class="pname__name rowlink" href="{{ $edit }}">{{ $brand->name }}</a>
                            </span>
                        </div>
                    </td>
                    <td class="num"><span class="mono" data-products>{{ number_format((int) $brand->products_count) }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$enabled ? 'good' : 'neutral'">{{ $enabled ? 'Enabled' : 'Disabled' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$brand->name" :id="'brand-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.brands.destroy', $brand) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$brand->name.'?'"
                                    data-confirm-text="This cannot be undone. Its products stay and lose the brand link."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$brands" :default="20" param="per" />
    @endif
</x-admin.page>
