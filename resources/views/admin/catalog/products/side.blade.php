{{-- The product page's side panel: the Status, Stock and Shipping cards, the same on every tab.
     With Variations the quantity is their sum, worked out as their rows change and shown read
     only; it is still posted, and the server keeps it in step with the Variations on save. --}}
@php
    $ownQuantity = (string) old('quantity', $product?->quantity ?? 0);
    $quantityError = $errors->first('quantity') ?: null;
@endphp
<aside class="pform__side" aria-label="Status, stock and shipping">
    <section class="sheet card" aria-labelledby="product-status-title">
        <div class="sheet__head"><h2 class="sheet__title" id="product-status-title">Status</h2></div>
        <x-ui.switch name="is_active" label="Enabled" :checked="$product?->is_active ?? true" />
        <p class="note note--after">An enabled product is for sale. A disabled one stays in the catalog, hidden from buyers.</p>
        @error('is_active')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
    </section>

    <section class="sheet card" aria-labelledby="product-stock-title">
        <div class="sheet__head"><h2 class="sheet__title" id="product-stock-title">Stock</h2></div>
        <div class="stack">
            <div class="grid grid--2 grid--keep">
                <x-ui.field for="f-quantity" label="Quantity" :error="$quantityError" error-id="f-quantity-error">
                    <input class="input mono num" id="f-quantity" type="number" name="quantity" min="0" value="{{ $ownQuantity }}"
                        :value="hasVariations ? totalVariationQty : @js($ownQuantity)" :readonly="hasVariations"
                        @if ($quantityError) aria-invalid="true" aria-describedby="f-quantity-error" @endif>
                </x-ui.field>
                <x-ui.input name="minimum_quantity" label="Minimum order" type="number" min="1" mono num
                    :value="(string) ($product?->minimum_quantity ?? 1)" />
            </div>
            <p class="note note--under" :hidden="!hasVariations" @if ($existingVariants === []) hidden @endif>The sum of the Variation stock.</p>
            <p class="note note--under">Minimum order is the fewest a buyer can buy at once.</p>
            <x-ui.switch name="track_stock" label="Track stock" :checked="$product?->track_stock ?? true" />
        </div>
    </section>

    <section class="sheet card" aria-labelledby="product-shipping-title">
        <div class="sheet__head"><h2 class="sheet__title" id="product-shipping-title">Shipping</h2></div>
        <div class="grid grid--2 grid--keep">
            <x-ui.input name="weight" label="Weight" type="number" step="0.001" min="0" mono num
                :value="(string) ($product?->weight ?? '0.000')" />
            <x-ui.select name="weight_unit" label="Unit" :options="['kg' => 'kg', 'g' => 'g', 'lb' => 'lb', 'oz' => 'oz']"
                :value="$product?->weight_unit ?? 'kg'" />
            @foreach (['length' => 'Length', 'width' => 'Width', 'height' => 'Height'] as $field => $label)
                <x-ui.input :name="$field" :label="$label" type="number" step="0.01" min="0" mono num
                    :value="(string) ($product?->{$field} ?? '0.00')" />
            @endforeach
        </div>
        <p class="note note--after">Length, width and height in centimeters.</p>
    </section>
</aside>
