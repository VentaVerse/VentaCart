{{-- Where a product row takes its products from. The category choice shows for "A category",
     the picker and its ordered list for "Hand picked", and the number of products for every other
     source. Hidden fields are still sent; the server reads only those of the chosen source. --}}
@php
    $source = (string) old('source', $section->setting('source', 'latest'));
    $categoryChoices = collect($categoryOptions)->mapWithKeys(fn (array $c) => [$c['id'] => $c['name'].($c['is_active'] ? '' : ' (off)')])->all();
@endphp
<x-ui.select name="source" label="Products" :options="\App\Models\HomeSection::SOURCES" :value="$source" data-home-source />

<div data-source-show="category" @if ($source !== 'category') hidden @endif>
    <x-ui.select name="category_id" label="Category" :options="$categoryChoices" placeholder="Choose a category"
        :value="(string) $section->setting('category_id', '')" help="The newest products of this category and the categories under it." />
</div>

<div data-source-hide="hand_picked" @if ($source === 'hand_picked') hidden @endif>
    <x-ui.input name="limit" label="Number of products" type="number" mono num
        min="{{ \App\Models\HomeSection::LIMIT_MIN }}" max="{{ \App\Models\HomeSection::LIMIT_MAX }}" step="1"
        :value="(string) $section->setting('limit', \App\Models\HomeSection::LIMIT_DEFAULT)"
        :help="'From '.\App\Models\HomeSection::LIMIT_MIN.' to '.\App\Models\HomeSection::LIMIT_MAX.'. Products a shopper may not see are left out.'" />
</div>

<div data-source-show="hand_picked" @if ($source !== 'hand_picked') hidden @endif>
    @php $picksError = $errors->first('product_ids') ?: ($errors->first('product_ids.*') ?: null); @endphp
    <div class="field">
        <span class="label"><label for="f-product-search">Hand-picked products</label></span>
        <div class="hpicker" data-product-picker data-search-url="{{ route('admin.home-page.products') }}">
            <label class="lsearch">
                <x-ui.icon name="search" />
                <input class="input" type="search" id="f-product-search" placeholder="Search by name or SKU" maxlength="100" autocomplete="off" data-picker-search>
            </label>
            <ul class="hresults" data-picker-results hidden></ul>
            <p class="hnote" data-picker-status aria-live="polite"></p>
        </div>
        <ol class="hpicks" data-repeat="products" data-repeat-max="{{ \App\Models\HomeSection::PICKS_MAX }}">
            @foreach ($pickedProducts as $product)
                @include('admin.storefront.home-page.partials.picked', [
                    'field' => 'product_ids[]',
                    'id' => (int) $product->id,
                    'name' => $product->name,
                    'note' => trim(($product->sku ? $product->sku : '').($product->is_active ? '' : ' (off)')),
                ])
            @endforeach
        </ol>
        <p class="hnote" data-repeat-empty="products" @if ($pickedProducts->isNotEmpty()) hidden @endif>No products picked yet.</p>
        @if ($picksError)<p class="field__error"><x-ui.icon name="alert" />{{ $picksError }}</p>@endif
        <template data-repeat-template="products">
            @include('admin.storefront.home-page.partials.picked', ['field' => 'product_ids[]', 'id' => '', 'name' => '', 'note' => ''])
        </template>
    </div>
</div>
