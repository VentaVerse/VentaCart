{{-- The General tab: Product (brand, name, SKU, the date it is available and the description),
     Price with the cost fields, and the Attributes. The brand box searches the store's brands and
     posts the pick as brand_id. The description is a textarea that the rich text editor takes
     over; the editor writes its HTML back into it on every change. The cost fields and their
     figures are the shared costs::fields partial; while the product has Variations they are
     hidden and disabled, and a note points to the Variations tab, where each row has its own. --}}
@php
    $brandError = $errors->first('brand_id') ?: null;
    $descError = $errors->first('description') ?: null;
@endphp
<section class="sheet" aria-labelledby="product-main-title">
    <div class="sheet__head"><h2 class="sheet__title" id="product-main-title">Product</h2></div>
    <div class="grid grid--2">
        <x-ui.field for="f-brand" label="Brand" :error="$brandError" error-id="f-brand-error" x-data="brandSearch()">
            <div class="csearch pbrand" @click.outside="open = false">
                <input class="input" id="f-brand" type="text" autocomplete="off" placeholder="Search brands"
                    x-model="search" @input.debounce.300ms="fetchResults()" @focus="open = true"
                    role="combobox" aria-controls="brand-options" aria-autocomplete="list" :aria-expanded="open && results.length > 0 ? 'true' : 'false'"
                    @if ($brandError) aria-invalid="true" aria-describedby="f-brand-error" @endif>
                <input type="hidden" name="brand_id" :value="selectedId">
                <x-ui.button variant="ghost" size="row" icon="x" class="rm pbrand__clear" x-show="selectedName" x-cloak
                    x-bind:aria-label="'Clear ' + selectedName" x-on:click="clear(); touch()" />
                <ul class="menu csearch__list" id="brand-options" role="listbox" aria-label="Brands" x-show="open && results.length > 0" x-cloak>
                    <template x-for="item in results" :key="item.id">
                        <li role="option"><button type="button" class="menu__item" @click="select(item); touch()" x-text="item.name"></button></li>
                    </template>
                </ul>
                <p class="note note--under" x-show="open && search.length > 0 && results.length === 0 && !loading" x-cloak>No brands found for this store.</p>
            </div>
        </x-ui.field>
        <div></div>
        <div class="span-all">
            <x-ui.input name="name" label="Name" required :value="$product?->name" />
        </div>
        <x-ui.input name="sku" label="SKU" mono :value="$product?->sku" />
        <x-ui.input name="date_available" label="Date available" type="date" mono
            :value="$product?->date_available?->format('Y-m-d')" help="Leave blank for available right away." />
        <x-ui.field class="span-all" for="f-description" label="Description" :error="$descError" error-id="f-description-error">
            <textarea class="input textarea" id="f-description" name="description" rows="12" data-product-description
                @if ($descError) aria-invalid="true" aria-describedby="f-description-error" @endif>{{ old('description', $product?->description) }}</textarea>
        </x-ui.field>
    </div>
</section>

<section class="sheet" aria-labelledby="product-price-title">
    <div class="sheet__head"><h2 class="sheet__title" id="product-price-title">Price</h2></div>
    <div class="grid grid--4 price-grid">
        <x-ui.input name="price" label="Price" type="number" step="0.01" min="0" required mono num
            :prefix="$storeSymbol !== '' ? $storeSymbol : null" x-model.number="basePrice" />
        @include('costs::fields', ['product' => $product, 'symbol' => $storeSymbol, 'hasVariations' => count($existingVariants) > 0, 'editable' => true, 'cameBack' => $errors->any()])
    </div>
    <p class="note note--after">Variations add to or take from this price by their own amount. A special or discount on the Specials &amp; Discounts tab can apply to every Variation or to one; while it runs it replaces the price it applies to.</p>
</section>

<section class="sheet" aria-labelledby="product-attributes-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-attributes-title">Attributes</h2>
        <span class="help" tabindex="0" role="img" data-tip="Facts about the product, listed under their groups on the product page. Leave a value empty to leave it out."
            aria-label="About attributes: facts about the product, listed under their groups on the product page. Leave a value empty to leave it out.">?</span>
    </div>
    @if (($attributeGroups ?? collect())->isEmpty())
        <p class="note">No attributes yet. <a class="rowlink" href="{{ route('admin.attributes.create') }}">Create one</a> under Catalog, Attributes.</p>
    @else
        @foreach ($attributeGroups as $group)
            <h3 class="sheet__sub">{{ $group->name }}</h3>
            <div class="grid grid--2">
                @foreach ($group->attributes as $attribute)
                    <x-ui.input :name="'attribute_values['.$attribute->id.']'" :label="$attribute->name" maxlength="255"
                        :value="$attributeValues[$attribute->id] ?? ''" />
                @endforeach
            </div>
        @endforeach
    @endif
</section>
