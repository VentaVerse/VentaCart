{{-- The Variations tab: at most two Variation types, each with its values as chips, then the
     combinations they make, one row each: photo, name, SKU, price modifier, cost, additional cost,
     stock, weight and For sale. Each row's cost is its own; a row made when the first Variations
     are added starts from the product's cost. Editing the types rebuilds the rows in the browser, keeping each combination's row as
     it was. The posted names are variant_types[] and variants[], which the save reads. --}}
@php
    $typeErrors = collect($errors->getMessages())->filter(fn ($m, $key) => $key === 'variant_types' || $key === 'variants' || str_starts_with((string) $key, 'variant_types.'))->flatten()->unique()->all();
@endphp
<section class="sheet" aria-labelledby="product-vtypes-title">
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-vtypes-title">Variation types</h2>
        <span class="sheet__meta mono"><span x-text="variationTypes.length">{{ count($existingTypes) }}</span>/2</span>
        <div class="sheet__tools">
            <x-ui.button size="row" icon="plus" x-on:click="addVariationType(); touch()" x-bind:disabled="variationTypes.length >= 2">Add a Variation type</x-ui.button>
        </div>
    </div>
    @foreach ($typeErrors as $message)
        <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
    @endforeach
    <div class="vtypes">
        <template x-for="(type, typeIndex) in variationTypes" :key="typeIndex">
            @include('admin.catalog.products.variation-type')
        </template>
    </div>
    <p class="field__error" x-show="comboRefused" x-cloak role="alert">
        <x-ui.icon name="alert" /><span x-text="comboRefused + ' combinations is more than this table can hold. Reduce the values to ' + maxCombinations + ' or fewer.'"></span>
    </p>
    <x-ui.empty icon="layers" title="No Variations" class="empty--flush"
        line="This product has one price and one stock quantity. Add a Variation type, such as Size or Color, to sell it in options."
        x-show="variationTypes.length === 0 && variations.length === 0" />
</section>

<section class="sheet sheet--flush" aria-labelledby="product-combos-title" :hidden="variations.length === 0" @if ($existingVariants === []) hidden @endif>
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-combos-title">Combinations</h2>
        <span class="sheet__meta mono" x-text="variations.length">{{ count($existingVariants) }}</span>
    </div>
    <div class="tscroll tscroll--edge" tabindex="0" role="region" aria-label="Combinations">
        <table class="table table--edit pvrows">
            <caption class="sr-only">Combinations</caption>
            <thead>
                <tr>
                    <th class="pin pin-1">Image</th>
                    <th class="pin pin-2">Variation</th>
                    <th>SKU</th>
                    <th>Price modifier</th>
                    <th class="num">Cost</th>
                    <th class="num">Additional cost</th>
                    <th class="num">Stock</th>
                    <th class="num">Weight</th>
                    <th class="center">For sale</th>
                    <th class="col-menu"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody>
                <template x-for="(variation, vIndex) in variations" :key="vIndex">
                    @include('admin.catalog.products.variation-row')
                </template>
            </tbody>
        </table>
    </div>
</section>

{{-- One photo field for the whole table, aimed at a row when its photo button is pressed, so a
     large table opens one library dialog rather than one per row. --}}
<x-media-picker name="__variant_image" root="products" kind="products" mode="single" bare
    @media:picked="assignVariationImage($event.detail.paths[0] ?? '')" />
