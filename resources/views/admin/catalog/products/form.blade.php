{{-- The product page, one view for adding a product ($product null) and for one product. A record
     editor: Save in the header. The tabs are General, Images, Links, Variations, Specials &
     Discounts and SEO, all in
     the one form, beside the side panel's Status, Stock and Shipping cards. A form that came back
     with errors says nothing was saved, opens the tab of the first error and marks each tab that
     has one. The fields are worked by resources/js/pages/product-form.js, which reads the page's
     starting values from the product-form-data block. --}}
@php
    $creating = $product === null;
    $formId = 'product-form';
    $list = route('admin.products.index');
    $title = $creating ? 'New product' : $product->name;
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString(
        (filled($product->sku) ? '<span class="mono">'.e($product->sku).'</span>' : '<span>No SKU</span>')
        .'<span aria-hidden="true">&middot;</span><span>ID <span class="mono">'.e((string) $product->id).'</span></span>'
        .($product->created_at ? '<span aria-hidden="true">&middot;</span><span>Added <span class="mono">'.e($product->created_at->format('Y-m-d')).'</span></span>' : '')
    );
    $saveLabel = $creating ? 'Create product' : 'Save';

    $tabs = [
        'general' => 'General',
        'images' => 'Images',
        'links' => 'Links',
        'variations' => 'Variations',
        'pricing' => 'Specials & Discounts',
        'seo' => 'SEO',
    ];

    // Each tab and the fields it holds. The side panel's fields count as General's, because on a
    // phone the side panel shows on the General tab only. An error key matches a field when it is
    // the field or starts with it and a dot: a refused Variation SKU arrives as variants.3.sku.
    $tabFields = [
        'general' => ['name', 'sku', 'brand_id', 'description', 'date_available', 'price', 'cost_amount', 'cost_percentage', 'cost_additional', 'quantity', 'minimum_quantity', 'weight', 'weight_unit', 'length', 'width', 'height', 'is_active', 'track_stock', 'attribute_values'],
        'images' => ['images_json'],
        'links' => ['category_ids', 'tag_ids', 'related_ids', 'customer_group_ids'],
        'variations' => ['variants', 'variant_types'],
        'pricing' => ['pricing', 'specials', 'discounts', '_pricing'],
        'seo' => ['slug', 'meta_title', 'meta_description', 'meta_keywords'],
    ];
    $tabOf = function (string $key) use ($tabFields): ?string {
        foreach ($tabFields as $tab => $fields) {
            foreach ($fields as $field) {
                if ($key === $field || str_starts_with($key, $field.'.')) {
                    return $tab;
                }
            }
        }

        return null;
    };
    $failed = $errors->any();
    $errorTabs = [];
    $loose = [];
    if ($failed) {
        foreach ($errors->messages() as $key => $messages) {
            $tab = $tabOf((string) $key);
            if ($tab === null) {
                array_push($loose, ...$messages);
            } elseif (! in_array($tab, $errorTabs, true)) {
                $errorTabs[] = $tab;
            }
        }
        $errorTabs = array_values(array_filter(array_keys($tabs), fn ($key) => in_array($key, $errorTabs, true)));
    }

    // The tab asked for in the address. "variants" is the name the tab had before, which older
    // links still carry.
    $asked = (string) request('tab', '');
    $asked = $asked === 'variants' ? 'variations' : $asked;
    $open = $errorTabs[0] ?? (array_key_exists($asked, $tabs) ? $asked : 'general');

    // Which Variation rows the server refused, so each one says so in its own row.
    $variationErrors = [];
    foreach ($errors->messages() as $key => $messages) {
        if (preg_match('/^variants\.(\d+)\./', (string) $key, $m)) {
            $variationErrors[(int) $m[1]] ??= $messages[0];
        }
    }

    // The brand as last submitted when the save was refused, otherwise as stored. Its name is
    // looked up, so a refused save still shows the brand the merchant picked.
    $brandId = old('brand_id', $product?->brand_id);
    $brandId = is_scalar($brandId) && ctype_digit((string) $brandId) ? (int) $brandId : null;
    $brandName = match (true) {
        $brandId === null => '',
        $brandId === $product?->brand_id => (string) $product?->brand?->name,
        default => (string) \App\Models\Brand::whereKey($brandId)->value('name'),
    };

    // Every category by its full path at any depth ("Guitars > Electric Guitars > Strings").
    $allCategories = array_map(fn ($o) => ['id' => $o['id'], 'name' => $o['name']], \App\Support\CategoryTree::options());
    $selectedCategoryIds = array_map('intval', (array) old('category_ids', $product?->categories->pluck('id')->all() ?? []));
    // The related products as last submitted when the save was refused, otherwise as stored, in
    // their order; the rest of the catalog is found by searching.
    $relatedIds = array_map('intval', array_filter((array) old('related_ids', $product?->relatedProducts()->withoutGlobalScopes()->pluck('products.id')->all() ?? []), 'is_scalar'));
    $relatedRows = $relatedIds === [] ? collect() : \App\Models\Product::withoutGlobalScopes()->whereIn('id', $relatedIds)->get(['id', 'name', 'sku', 'is_active'])->keyBy('id');
    $related = array_values(array_filter(array_map(fn (int $id) => ($p = $relatedRows->get($id)) ? ['id' => $id, 'name' => $p->name, 'note' => trim($p->sku.($p->is_active ? '' : ' (off)'))] : null, $relatedIds)));

    $allTags = ($tags ?? collect())->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->values()->all();
    $selectedTagIds = array_map('intval', (array) old('tag_ids', $product?->tags->pluck('id')->all() ?? []));

    // Every attribute, with the value it shows: as last submitted when the save was refused,
    // otherwise as stored. The Attributes card shows the ones with a value and offers the rest
    // in its Add attribute search.
    $attributeRows = [];
    foreach (($attributeGroups ?? collect()) as $group) {
        foreach ($group->attributes as $attribute) {
            $value = old('attribute_values.'.$attribute->id, $attributeValues[$attribute->id] ?? '');
            $attributeRows[] = [
                'id' => (int) $attribute->id,
                'name' => $attribute->name,
                'group' => $group->name,
                'shown' => is_scalar($value) && trim((string) $value) !== '',
            ];
        }
    }
    $shownAttributeIds = array_values(array_map(fn ($row) => $row['id'], array_filter($attributeRows, fn ($row) => $row['shown'])));

    $storeSymbol = (string) app(\App\Services\ThemeService::class)->getDefaultCurrency()?->symbol;

    $pageData = [
        'types' => $existingTypes,
        'variations' => $existingVariants,
        'refused' => \App\Support\RefusedProductForm::was(),
        'basePrice' => old('price', $product?->price ?? 0),
        'storeSymbol' => $storeSymbol,
        'rowErrors' => (object) $variationErrors,
        'brand' => ['id' => (string) ($brandId ?? ''), 'name' => $brandName, 'searchUrl' => route('admin.brands.search')],
        'categories' => $allCategories,
        'selectedCategoryIds' => $selectedCategoryIds,
        'tags' => $allTags,
        'selectedTagIds' => $selectedTagIds,
        'related' => ['chosen' => $related, 'searchUrl' => route('admin.products.search', $creating ? [] : ['except' => $product->id])],
        'images' => array_values($existingImages ?? []),
        'attributes' => array_map(fn ($row) => ['id' => $row['id'], 'name' => $row['name'], 'group' => $row['group']], $attributeRows),
        'shownAttributeIds' => $shownAttributeIds,
    ];
@endphp
<x-admin.page :title="$title" :trail="[['Products', $list]]" :stamp="$stamp"
    :styles="['resources/css/pages/products.css', 'resources/css/pages/catalog.css', 'resources/js/pages/product-form.js']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$product->name" id="product-more">
                <form method="POST" action="{{ route('admin.products.destroy', $product) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$product->name.'?'"
                        data-confirm-text="This cannot be undone. Its Variations, photos and pricing go with it. Order history keeps its own copy."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed>
                <strong>Nothing was saved. Check the fields marked below.</strong>
                @foreach (array_unique($loose) as $message)
                    <p data-loose-error>{{ $message }}</p>
                @endforeach
            </x-ui.banner>
        </x-slot:banners>
    @endif

    <script type="application/json" id="product-form-data">{!! json_encode($pageData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) !!}</script>

    <div class="precord" x-data="productForm()">
        <div class="tabs" role="tablist" aria-label="Product sections" data-tabs="tab">
            @foreach ($tabs as $key => $label)
                <button type="button" class="tab" role="tab" id="product-tab-{{ $key }}" aria-controls="product-panel-{{ $key }}" data-tab="{{ $key }}"
                    aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}"
                    @if ($failed && $key === $open) data-tab-start @endif>
                    {{ $label }}
                    @if ($key === 'images')
                        <span class="tab__count" data-tab-count="images" @if (count($existingImages ?? []) === 0) hidden @endif>{{ count($existingImages ?? []) }}</span>
                    @elseif ($key === 'variations')
                        <span class="tab__count" data-tab-count="variations" :hidden="variations.length === 0" x-text="variations.length"
                            @if (count($existingVariants) === 0) hidden @endif>{{ count($existingVariants) }}</span>
                    @endif
                    @if (in_array($key, $errorTabs, true))
                        <span class="tab__error" aria-hidden="true" data-tab-error></span><span class="sr-only">(has errors)</span>
                    @endif
                </button>
            @endforeach
        </div>

        <form id="{{ $formId }}" method="POST" enctype="multipart/form-data" novalidate autocomplete="off"
              action="{{ $creating ? route('admin.products.store') : route('admin.products.update', $product) }}"
              data-save-mode="page" @if ($failed) data-start-dirty @endif data-product-form>
            @csrf
            @unless ($creating)
                @method('PUT')
            @endunless
            <input type="hidden" name="store_id" id="store_id" value="1">

            <div class="pform" data-tab-host data-active-tab="{{ $open }}">
                @include('admin.catalog.products.side')
                <div class="pform__main">
                    @foreach (array_keys($tabs) as $key)
                        <div class="pform__panel" role="tabpanel" id="product-panel-{{ $key }}" aria-labelledby="product-tab-{{ $key }}" @if ($open !== $key) hidden @endif>
                            @if ($key === 'pricing')
                                @include('pricing::tab', ['pricing' => $pricing, 'editable' => $pricingEditable, 'cameBack' => $pricingCameBack, 'symbol' => $pricingSymbol])
                            @else
                                @include('admin.catalog.products.'.$key)
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </form>
    </div>

    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    @endpush
</x-admin.page>
