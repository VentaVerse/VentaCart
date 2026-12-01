{{-- Catalog: how the storefront lists products, which filters its sidebar offers, and the badges
     on product cards. --}}
@php
    $formId = 'catalog-form';
    $listing = \App\Support\ProductListing::class;
    $filters = ['price_enabled' => 'Price range', 'availability_enabled' => 'Availability', 'brand_enabled' => 'Brand', 'rating_enabled' => 'Rating', 'on_sale_enabled' => 'On sale', 'tags_enabled' => 'Tags'];
@endphp
<x-admin.settings-shell active="catalog">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.settings.update')" autocomplete="off">
        <input type="hidden" name="_redirect" value="{{ route('admin.settings.section', 'catalog') }}">

        <x-ui.settings-sheet title="Product listings" line="How a category page lists its products.">
            <x-ui.input name="groups[category_page][products_per_page]" type="number" label="Products per page" mono
                :min="$listing::PER_PAGE_MIN" :max="$listing::PER_PAGE_MAX"
                :value="$settings['category_page']['products_per_page'] ?? $listing::PER_PAGE_DEFAULT" />
            <x-ui.select name="groups[category_page][default_sort]" label="Default sort" :options="$listing::sorts()"
                :value="$settings['category_page']['default_sort'] ?? $listing::DEFAULT_SORT" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Sidebar filters" line="The filters shoppers can narrow a category by.">
            @foreach ($filters as $key => $label)
                <x-ui.switch :name="'groups[filters]['.$key.']'" :label="$label" :checked="($settings['filters'][$key] ?? '0') === '1'" />
            @endforeach
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Badges" line="The NEW and HOT marks on product cards. 0 turns a badge off.">
            <x-ui.input name="groups[badges][new_count]" type="number" label="NEW badge: the last products added" mono min="0" max="100"
                :value="$settings['badges']['new_count'] ?? '10'" help="How many of the most recently added products carry it." />
            <x-ui.input name="groups[badges][hot_count]" type="number" label="HOT badge: the best sellers" mono min="0" max="100"
                :value="$settings['badges']['hot_count'] ?? '5'" help="How many of the products with the most orders carry it." />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
