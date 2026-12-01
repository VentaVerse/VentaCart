{{-- The SEO tab: the product's address and what search engines show for it, then the SEO
     extension's suggestions when that extension is on. --}}
<section class="sheet" aria-labelledby="product-seo-title">
    <div class="sheet__head"><h2 class="sheet__title" id="product-seo-title">SEO</h2></div>
    <div class="grid grid--2">
        <div class="span-all">
            <x-ui.input name="slug" label="Slug" mono :value="$product?->slug"
                help="Leave blank to make it from the name. The product's address is /product/ and then the slug." />
        </div>
        <x-ui.input name="meta_title" label="Meta title" maxlength="255" :value="$product?->meta_title" />
        <x-ui.input name="meta_keywords" label="Meta keywords" maxlength="255" :value="$product?->meta_keywords" />
        @php $metaError = $errors->first('meta_description') ?: null; @endphp
        <x-ui.field class="span-all" for="f-meta-description" label="Meta description" :error="$metaError" error-id="f-meta-description-error">
            <textarea class="input textarea textarea--short" id="f-meta-description" name="meta_description" rows="3" maxlength="500"
                @if ($metaError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('meta_description', $product?->meta_description) }}</textarea>
        </x-ui.field>
    </div>
    @include('admin.partials.seo_optimizer', ['entityType' => 'product', 'entityId' => $product?->id, 'kit' => true])
</section>
