{{-- The product list: search, sort and the status links, the category and stock filters, the
     table with each row's menu, the bulk bar and the pager. Each product row is followed by its
     Variations (name, SKU, stock, price and For sale), so what gets picked and counted is shown
     outright. Every action posts to its own write route, and every delete asks first through the
     kit's confirm. --}}
@php
    $list = route('admin.products.index');
    $bulkForm = 'products-bulk';
    $filterForm = 'products-filter';
    $filtered = request()->filled('search') || request()->filled('category_id')
        || request()->filled('status') || request()->filled('stock') || request()->filled('store_id');
    $total = $products->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered ? null : match ($total) { 0 => null, 1 => '1 product.', default => number_format($total).' products.' };
    $status = in_array(request('status'), ['active', 'inactive'], true) ? request('status') : null;

    // The status choice is a set of links, so it lives in the URL. Each keeps every other query
    // value, a list as name[] pairs, and starts again at the first page.
    $pairs = [];
    foreach (request()->query() as $name => $value) {
        if (in_array($name, ['status', 'page'], true)) {
            continue;
        }
        foreach (is_array($value) ? array_values($value) : [$value] as $one) {
            if (is_string($one) && $one !== '') {
                $pairs[] = rawurlencode((string) $name).(is_array($value) ? '[]' : '').'='.rawurlencode($one);
            }
        }
    }
    $statusUrl = function (?string $value) use ($pairs, $list): string {
        $query = implode('&', [...$pairs, ...($value === null ? [] : ['status='.rawurlencode($value)])]);

        return $list.($query === '' ? '' : '?'.$query);
    };

    // The list sorts by a column and a direction, two query values. The select offers them as
    // pairs; the page's script writes the chosen pair into the two hidden fields, which already
    // hold the current sort, so the form keeps it even without the script.
    $sortChoices = [
        'created:desc' => 'Newest first',
        'created:asc' => 'Oldest first',
        'updated:desc' => 'Recently updated',
        'name:asc' => 'Name, A to Z',
        'name:desc' => 'Name, Z to A',
        'price:asc' => 'Price, low to high',
        'price:desc' => 'Price, high to low',
        'stock:asc' => 'Stock, low to high',
        'stock:desc' => 'Stock, high to low',
    ];
    $sortKey = $sort ?? 'created';
    $sortDir = $sort === null ? 'desc' : $dir;
    $sortNow = $sortKey.':'.$sortDir;

    $media = app(\App\Support\Media\MediaCache::class);
@endphp
<x-admin.page title="Products" :line="$line" :styles="['resources/css/pages/products.css', 'resources/js/pages/products.js']">
    @unless ($firstUse)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.products.create')">New product</x-ui.button>
        </x-slot:actions>
    @endunless
    @if ($errors->has('ids') || $errors->has('ids.*') || $errors->has('active'))
        <x-slot:banners>
            <x-ui.banner state="bad" data-refusal><strong>{{ $errors->first('ids') ?: ($errors->first('ids.*') ?: $errors->first('active')) }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    @unless ($firstUse)
        <div class="ltools products-tools">
            <form class="ltools__search ltools__search--wide" id="{{ $filterForm }}" method="GET" action="{{ $list }}" role="search" aria-label="Products" data-products-filter>
                <x-ui.page-size-kept :default="20" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search products</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Name or SKU" maxlength="200">
                </label>
                @if ($status !== null)
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                @if (request()->filled('store_id'))
                    <input type="hidden" name="store_id" value="{{ request('store_id') }}">
                @endif
                <input type="hidden" name="sort" value="{{ $sortKey }}" data-sort-key>
                <input type="hidden" name="dir" value="{{ $sortDir }}" data-sort-dir>
                <label class="lsort">
                    <span class="sr-only">Sort</span>
                    <select class="select" data-list-sort>
                        @foreach ($sortChoices as $value => $label)
                            <option value="{{ $value }}" @selected($value === $sortNow)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                {{-- The selects apply with Filter, never on change, so a keyboard can move through them. --}}
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            <nav class="seg" aria-label="Status">
                <a class="seg__opt" href="{{ $statusUrl(null) }}" @if ($status === null) aria-current="true" @endif>All</a>
                <a class="seg__opt" href="{{ $statusUrl('active') }}" @if ($status === 'active') aria-current="true" @endif>Enabled</a>
                <a class="seg__opt" href="{{ $statusUrl('inactive') }}" @if ($status === 'inactive') aria-current="true" @endif>Disabled</a>
            </nav>
            {{-- The store's own filters, sent with the search form above. --}}
            <label class="lfilter">
                <span class="sr-only">Category</span>
                <select class="select" name="category_id" form="{{ $filterForm }}">
                    <option value="">Every category</option>
                    @foreach (\App\Support\CategoryTree::options() as $category)
                        <option value="{{ $category['id'] }}" @selected((string) request('category_id') === (string) $category['id'])>{{ $category['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="lfilter">
                <span class="sr-only">Stock</span>
                <select class="select" name="stock" form="{{ $filterForm }}">
                    <option value="">Any stock</option>
                    <option value="low" @selected(request('stock') === 'low')>Low stock</option>
                </select>
            </label>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Products">
            @if ($filtered)
                <x-ui.empty icon="search" title="No products match these filters" line="Try another search, status, category or stock filter.">
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="box" title="No products yet" line="Products you add are listed here.">
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.products.create')">New product</x-ui.button>
                </x-ui.empty>
            @endif
        </section>
    @else
        <form id="{{ $bulkForm }}" method="POST" action="{{ route('admin.products.bulk-status') }}">@csrf</form>
        <x-ui.table caption="Products" class="table-products">
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.products.bulk-status')" name="active" value="1">Enable</x-ui.button>
                    <x-ui.button size="row" type="submit" :form="$bulkForm" :formaction="route('admin.products.bulk-status')" name="active" value="0">Disable</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm" :formaction="route('admin.products.bulk-delete')"
                        data-confirm="Delete the selected products?"
                        data-confirm-text="This cannot be undone. Their Variations, photos and pricing go with them. Order history keeps its own copy."
                        data-confirm-label="Delete">Delete</x-ui.button>
                </x-ui.bulk-bar>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every product on this page" data-all-check /></label></th>
                    <th>Product</th>
                    <th class="num col-stock">Stock</th>
                    <th class="num hide-phone">Price</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($products as $product)
                @php
                    $id = (int) $product->id;
                    $edit = route('admin.products.edit', $product);
                    $thumb = $product->image ? $media->url($product->image, 'thumb', true) : null;
                    $variations = $product->variants;
                    $variationCount = $variations->count();
                    $enabled = (bool) $product->is_active;
                    // A product with Variations holds its stock and prices on them: the row shows
                    // the total on hand and the range of prices.
                    $qty = $variationCount > 0 ? (int) $variations->sum('quantity') : (int) $product->quantity;
                    if ($variationCount > 0) {
                        $minPrice = (float) $variations->min('price');
                        $maxPrice = (float) $variations->max('price');
                        $price = $minPrice === $maxPrice
                            ? number_format($minPrice, 2)
                            : number_format($minPrice, 2).' to '.number_format($maxPrice, 2);
                    } else {
                        $price = number_format((float) $product->price, 2);
                    }
                @endphp
                <tr data-product="{{ $id }}">
                    <td class="col-check"><label class="checkcell"><x-ui.checkbox bare :label="'Select '.\Illuminate\Support\Str::limit($product->name, 60)" name="ids[]" :value="$id" :form="$bulkForm" data-row-check /></label></td>
                    <td>
                        <div class="pname">
                            @if ($thumb)
                                <img class="thumb" src="{{ $thumb }}" alt="" loading="lazy" decoding="async" width="56" height="56">
                            @else
                                <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                            @endif
                            <span class="pname__text">
                                <a class="pname__name rowlink" href="{{ $edit }}">{{ $product->name }}</a>
                                <span class="pname__sub">@if (filled($product->sku))<span class="mono">{{ $product->sku }}</span>@else<span>No SKU</span>@endif
                                    <span class="mono hide-phone">ID {{ $id }}</span>
                                    @if ($variationCount > 0)<span class="pname__vars" data-variation-count>{{ $variationCount === 1 ? '1 variation' : number_format($variationCount).' variations' }}</span>@endif</span>
                            </span>
                        </div>
                    </td>
                    <td @class(['num', 'col-stock', 'is-out' => $qty <= 0])><span class="mono">{{ number_format($qty) }}</span></td>
                    <td class="num hide-phone"><span class="mono">{{ $price }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$enabled ? 'good' : 'neutral'">{{ $enabled ? 'Enabled' : 'Disabled' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$product->name" :id="'product-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <form method="POST" action="{{ route('admin.products.bulk-status') }}">
                                @csrf
                                <input type="hidden" name="ids[]" value="{{ $id }}">
                                <input type="hidden" name="active" value="{{ $enabled ? '0' : '1' }}">
                                <x-ui.menu-item :icon="$enabled ? 'x' : 'check-circle'" type="submit">{{ $enabled ? 'Disable' : 'Enable' }}</x-ui.menu-item>
                            </form>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.products.destroy', $product) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$product->name.'?'"
                                    data-confirm-text="This cannot be undone. Its Variations, photos and pricing go with it."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
                {{-- Its Variations, under it: each opens the product form on its Variations tab. --}}
                @foreach ($variations as $variation)
                    @php
                        $variationThumb = $variation->image ? $media->url($variation->image, 'thumb', true) : null;
                        // Named by its values ("Blue / Large"), loaded with the page's products.
                        $variationName = (string) $variation->name;
                        $variationQty = (int) $variation->quantity;
                        $forSale = (bool) $variation->is_active;
                    @endphp
                    <tr class="is-child" data-variation="{{ (int) $variation->id }}">
                        <td class="col-check"></td>
                        <td>
                            <div class="pname pname--child">
                                <span class="pname__tree" aria-hidden="true"></span>
                                @if ($variationThumb)
                                    <img class="thumb" src="{{ $variationThumb }}" alt="" loading="lazy" decoding="async" width="56" height="56">
                                @endif
                                <span class="pname__text">
                                    <a class="pname__name rowlink" href="{{ $edit }}?tab=variations">{{ $variationName !== '' ? $variationName : 'Variation' }}</a>
                                    <span class="pname__sub">@if (filled($variation->sku))<span class="mono">{{ $variation->sku }}</span>@else<span>No SKU</span>@endif</span>
                                </span>
                            </div>
                        </td>
                        <td @class(['num', 'col-stock', 'is-out' => $forSale && $variationQty <= 0])><span class="mono">{{ number_format($variationQty) }}</span></td>
                        <td class="num hide-phone"><span class="mono">{{ number_format((float) $variation->price, 2) }}</span></td>
                        <td class="col-status"><x-ui.badge :state="$forSale ? 'good' : 'neutral'">{{ $forSale ? 'For sale' : 'Not for sale' }}</x-ui.badge></td>
                        <td class="col-menu"></td>
                    </tr>
                @endforeach
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$products" :default="20" param="per" />
    @endif
</x-admin.page>
