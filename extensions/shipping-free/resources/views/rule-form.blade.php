{{-- One free shipping rule, for adding one ($rule null) and for one on file. A record under a link
     back to the rules: General (names, minimums, order, Active, whole cart, badge), Conditions
     (every filled section must match) and Exclusions (one match withholds it). Save in the
     header and the save bar, Delete in the overflow menu behind the kit's confirm. The fields
     post as before. --}}
@php
    $creating = $rule === null;
    $formId = 'free-rule-form';
    $list = route('admin.free-shipping-rules.index');
    $title = $creating ? 'New free shipping rule' : $rule->name;
    $saveLabel = $creating ? 'Create rule' : 'Save';
    $failed = $errors->any();
    $brandItems = $brands->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()->all();
    // Every category at any depth, by its full path.
    $categoryItems = [];
    foreach (\App\Support\CategoryTree::options() as $cat) {
        $categoryItems[] = ['id' => $cat['id'], 'name' => $cat['name']];
    }
    $groupItems = $customerGroups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all();
    $zoneItems = $shippingZones->map(fn ($z) => ['id' => $z->id, 'name' => $z->name])->values()->all();
@endphp
<x-admin.page :title="$title" :trail="[['Free shipping rules', $list]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$rule->name" id="rule-more">
                <form method="POST" action="{{ route('admin.free-shipping-rules.destroy', $rule) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$rule->name.'?'"
                        data-confirm-text="The rule stops applying at once."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off" class="pay-page"
          action="{{ $creating ? route('admin.free-shipping-rules.store') : route('admin.free-shipping-rules.update', $rule) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="General">
            <x-ui.input name="name" label="Rule name" required :value="$rule?->name" help="For you; shoppers see the checkout name." />
            <x-ui.input name="checkout_name" label="Checkout name" :value="$rule?->checkout_name" help="Shown to the customer. Blank uses the rule name." />
            <x-ui.input name="min_order_total" type="number" label="Minimum order total" min="0" step="0.01" mono :value="$rule?->min_order_total" />
            <x-ui.input name="min_quantity" type="number" label="Minimum quantity" min="1" mono :value="$rule?->min_quantity" />
            <x-ui.input name="sort_order" type="number" label="Sort order" min="0" mono :value="$rule?->sort_order ?? 0" help="Lower numbers are tried first." />
            <x-ui.switch name="is_active" label="Active" :checked="(bool) ($rule?->is_active ?? true)" />
            <x-ui.switch name="apply_whole_cart" label="Apply to the whole cart" :checked="(bool) ($rule?->apply_whole_cart ?? false)" />
            <div class="set-sheet__pad"><p class="note">With the whole cart on, one qualifying product frees the whole cart, including products that fail the brand and category conditions.</p></div>
            <x-ui.switch name="show_badge" label="Show the Free Shipping badge" :checked="(bool) ($rule?->show_badge ?? false)" />
            <div class="set-sheet__pad"><p class="note">The badge appears on product cards and product pages in the storefront.</p></div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Conditions" line="A section left empty is skipped; every section with entries must match.">
            <div class="set-sheet__pad">
                <div class="grid grid--2">
                    <x-admin.picklist kit name="brand_ids" label="Only for these brands"
                        hint="The cart must contain only products from the picked brands."
                        :items="$brandItems" :selected="old('brand_ids', $rule?->brand_ids ?? [])" />
                    <x-admin.picklist kit name="category_ids" label="Only for these categories"
                        hint="The cart must contain only products from the picked categories."
                        :items="$categoryItems" :selected="old('category_ids', $rule?->category_ids ?? [])" />
                    <x-admin.picklist kit name="customer_group_ids" label="Only for these customer groups"
                        hint="Empty means every group."
                        :items="$groupItems" :selected="old('customer_group_ids', $rule?->customer_group_ids ?? [])" />
                    <x-admin.picklist kit name="shipping_zone_ids" label="Only for these shipping zones"
                        hint="Empty means every zone."
                        :items="$zoneItems" :selected="old('shipping_zone_ids', $rule?->shipping_zone_ids ?? [])" />
                </div>
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Exclusions" line="One match anywhere below is enough to withhold free shipping.">
            <div class="set-sheet__pad">
                <div class="grid grid--2">
                    <x-admin.picklist kit name="exclude_customer_group_ids" label="Exclude customer groups"
                        hint="These groups never get free shipping from this rule."
                        :items="$groupItems" :selected="old('exclude_customer_group_ids', $rule?->exclude_customer_group_ids ?? [])" />
                    <x-admin.picklist kit name="exclude_brand_ids" label="Exclude brands"
                        hint="Any product from these brands in the cart withholds free shipping."
                        :items="$brandItems" :selected="old('exclude_brand_ids', $rule?->exclude_brand_ids ?? [])" />
                    <x-admin.picklist kit name="exclude_category_ids" label="Exclude categories"
                        hint="Any product from these categories in the cart withholds free shipping."
                        :items="$categoryItems" :selected="old('exclude_category_ids', $rule?->exclude_category_ids ?? [])" />
                </div>
            </div>
        </x-ui.settings-sheet>
    </form>
</x-admin.page>
