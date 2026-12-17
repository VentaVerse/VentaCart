{{--
    A product listing with core's filters, sort and pages: the category, brand
    and search pages draw it. Expects $products (a paginator), $filters (from
    core's filter helper) and $sort. Optional: $vCategoryLinks (subcategories
    as links), $vNoBrandFilter, $vKeep (query values the form carries along).
--}}
@php
    $vSettings = app(\App\Services\ThemeService::class)->getGroup('filters');
    $vOn = fn (string $key) => ($vSettings[$key . '_enabled'] ?? '1') !== '0';
    $vFilters = $filters ?? ['brands' => [], 'price' => null, 'in_stock' => 0, 'on_sale' => 0];
    $vQuery = request()->query();
    $vPicked = collect((array) request('brand', []))->flatMap(fn ($v) => is_scalar($v) ? explode(',', (string) $v) : [])->map(fn ($v) => (int) $v)->filter()->all();
    $vInStock = \App\Support\ProductListing::inStock(request('in_stock'));
    $vOnSale = \App\Support\ProductListing::onSale(request('on_sale'));
    $vMin = is_numeric(request('min_price')) ? request('min_price') : null;
    $vMax = is_numeric(request('max_price')) ? request('max_price') : null;
    $vAttrs = $availableAttributes ?? [];
    $vPickedAttrs = is_array(request('attr')) ? request('attr') : [];
    $vSorts = $vSortOptions ?? \App\Support\ProductListing::sorts();

    // An address without one of the shopper's choices: the chips below remove one each.
    $vWithout = function (string $key, $value = null) use ($vQuery) {
        $q = $vQuery;
        unset($q['page']);
        if ($value === null) {
            unset($q[$key]);
        } else {
            $q[$key] = array_values(array_filter((array) ($q[$key] ?? []), fn ($v) => (string) $v !== (string) $value));
            if ($q[$key] === []) unset($q[$key]);
        }
        return url()->current() . ($q ? '?' . http_build_query($q) : '');
    };
    $vBrandNames = collect($vFilters['brands'])->keyBy('id');
    $vChips = [];
    foreach ($vPicked as $vId) {
        if ($vBrandNames->has($vId)) $vChips[] = [$vBrandNames[$vId]['name'], $vWithout('brand', $vId)];
    }
    if ($vMin !== null || $vMax !== null) {
        $q = $vQuery; unset($q['min_price'], $q['max_price'], $q['page']);
        $vChips[] = [($vMin !== null ? money($vMin) : 'Any') . ' to ' . ($vMax !== null ? money($vMax) : 'any'), url()->current() . ($q ? '?' . http_build_query($q) : '')];
    }
    if ($vInStock) $vChips[] = ['In stock', $vWithout('in_stock')];
    if ($vOnSale) $vChips[] = ['On sale', $vWithout('on_sale')];
    $vClearQ = array_intersect_key($vQuery, array_flip(['q', 'sort']));
    $vClear = url()->current() . ($vClearQ ? '?' . http_build_query($vClearQ) : '');

    $vHasBrands = $vOn('brand') && empty($vNoBrandFilter) && count($vFilters['brands']) > 0;
    $vHasPrice = $vOn('price') && $vFilters['price'] && $vFilters['price']['max'] > $vFilters['price']['min'];
    $vHasStock = $vOn('availability') && ($vFilters['in_stock'] > 0 || $vInStock);
    $vHasSale = $vOn('on_sale') && ($vFilters['on_sale'] > 0 || $vOnSale);
    $vHasAny = ! empty($vCategoryLinks) || $vHasBrands || $vHasPrice || $vHasStock || $vHasSale || $vAttrs;
    $vCount = count($vChips);
@endphp

<form class="wrap listing @if (! $vHasAny) no-filters @endif" method="get" action="{{ url()->current() }}" data-listing-form>
    @foreach (($vKeep ?? []) as $vName => $vValue)
        <input type="hidden" name="{{ $vName }}" value="{{ $vValue }}">
    @endforeach

    @if ($vHasAny)
        <aside class="filters" id="filters" aria-label="Filters">
            <div class="filters-head">
                <h2>Filters</h2>
                <button class="icon-btn" type="button" data-close-filters aria-label="Close filters"><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
            </div>

            @if (! empty($vCategoryLinks))
                <details class="fgroup" open>
                    <summary>Category<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
                    <div class="fbody">
                        @foreach ($vCategoryLinks as $vLink)
                            <a class="check" href="{{ $vLink['url'] }}"><span>{{ $vLink['name'] }}</span></a>
                        @endforeach
                    </div>
                </details>
            @endif

            @if ($vHasPrice)
                <details class="fgroup" open>
                    <summary>Price<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
                    <div class="fbody">
                        <div class="range">
                            <label><span>Min</span><input type="number" name="min_price" inputmode="decimal" min="0" step="any" value="{{ $vMin }}" placeholder="{{ floor($vFilters['price']['min']) }}"></label>
                            <span aria-hidden="true">to</span>
                            <label><span>Max</span><input type="number" name="max_price" inputmode="decimal" min="0" step="any" value="{{ $vMax }}" placeholder="{{ ceil($vFilters['price']['max']) }}"></label>
                        </div>
                        <button class="btn btn-ghost btn-sm range-go" type="submit">Apply price</button>
                    </div>
                </details>
            @endif

            @if ($vHasBrands)
                <details class="fgroup" open>
                    <summary>Brand<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
                    <div class="fbody">
                        @foreach ($vFilters['brands'] as $vBrand)
                            <label class="check">
                                <input type="checkbox" name="brand[]" value="{{ $vBrand['id'] }}" @checked(in_array($vBrand['id'], $vPicked, true))>
                                <span class="box"><svg class="i" aria-hidden="true"><use href="#i-check"/></svg></span>
                                <span>{{ $vBrand['name'] }}</span>
                                <small>{{ $vBrand['count'] }}</small>
                            </label>
                        @endforeach
                    </div>
                </details>
            @endif

            @if ($vHasStock || $vHasSale)
                <details class="fgroup" open>
                    <summary>Availability<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
                    <div class="fbody">
                        @if ($vHasStock)
                            <label class="check">
                                <input type="checkbox" name="in_stock" value="1" @checked($vInStock)>
                                <span class="box"><svg class="i" aria-hidden="true"><use href="#i-check"/></svg></span>
                                <span>In stock</span>
                                <small>{{ $vFilters['in_stock'] }}</small>
                            </label>
                        @endif
                        @if ($vHasSale)
                            <label class="check">
                                <input type="checkbox" name="on_sale" value="1" @checked($vOnSale)>
                                <span class="box"><svg class="i" aria-hidden="true"><use href="#i-check"/></svg></span>
                                <span>On sale</span>
                                <small>{{ $vFilters['on_sale'] }}</small>
                            </label>
                        @endif
                    </div>
                </details>
            @endif

            @foreach ($vAttrs as $vAttr)
                <details class="fgroup" open>
                    <summary>{{ $vAttr['name'] }}<svg class="i" aria-hidden="true"><use href="#i-down"/></svg></summary>
                    <div class="fbody">
                        @foreach ($vAttr['values'] as $vVal)
                            <label class="check">
                                <input type="checkbox" name="attr[{{ $vAttr['slug'] }}][]" value="{{ $vVal['value'] }}" @checked(in_array($vVal['value'], (array) ($vPickedAttrs[$vAttr['slug']] ?? []), true))>
                                <span class="box"><svg class="i" aria-hidden="true"><use href="#i-check"/></svg></span>
                                <span>{{ $vVal['value'] }}</span>
                                <small>{{ $vVal['count'] }}</small>
                            </label>
                        @endforeach
                    </div>
                </details>
            @endforeach

            <div class="filters-foot">
                <a class="btn btn-ghost" href="{{ $vClear }}">Clear all</a>
                <button class="btn btn-primary" type="submit">Show results</button>
            </div>
        </aside>
    @endif

    <div class="results">
        <div class="toolbar">
            @if ($vHasAny)
                <button class="btn btn-ghost filter-open" type="button" data-open-filters aria-controls="filters">
                    <svg class="i" aria-hidden="true"><use href="#i-sliders"/></svg> Filters @if ($vCount) <b>{{ $vCount }}</b> @endif
                </button>
            @endif
            <p class="count-line">{{ number_format($products->total()) }} {{ Str::plural('product', $products->total()) }}</p>
            @if ($vChips)
                <ul class="chips" aria-label="Active filters">
                    @foreach ($vChips as [$vLabel, $vHref])
                        <li><a href="{{ $vHref }}" aria-label="Remove {{ $vLabel }}">{{ $vLabel }} <svg class="i" aria-hidden="true"><use href="#i-x"/></svg></a></li>
                    @endforeach
                    @if (count($vChips) > 1)
                        <li><a class="chips-clear" href="{{ $vClear }}">Clear all</a></li>
                    @endif
                </ul>
            @endif
            <label class="sort">
                <span>Sort by</span>
                <select name="sort" data-sort aria-label="Sort by">
                    @foreach ($vSorts as $vValue => $vLabel)
                        <option value="{{ $vValue }}" @selected(($sort ?? null) === $vValue)>{{ $vLabel }}</option>
                    @endforeach
                </select>
                <svg class="i" aria-hidden="true"><use href="#i-down"/></svg>
            </label>
        </div>

        @if ($products->isNotEmpty())
            @php
                $badgeService = app(\App\Services\BadgeService::class);
                $vCardLines = \App\Support\ProductCardLines::for($products);
            @endphp
            <div class="plp-grid @if (! $vHasAny) cols-4 @endif">
                @foreach ($products as $product)
                    @include('partials.product-card', ['product' => $product, 'badgeService' => $badgeService])
                @endforeach
            </div>
            {{ $products->onEachSide(1)->links('partials.pager') }}
        @else
            <div class="empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-search"/></svg></span>
                <h2>No products match</h2>
                <p>{{ $vChips ? 'Try removing a filter to see more.' : 'There is nothing here yet. Please check back soon.' }}</p>
                @if ($vChips)<a class="btn btn-ghost" href="{{ $vClear }}">Clear filters</a>@endif
            </div>
        @endif
    </div>
    <div class="filters-scrim" data-close-filters></div>
</form>
