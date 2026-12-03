@php
    $brandItems = $brands->map(fn ($b) => ['id' => $b->id, 'name' => $b->name])->values()->all();
    // Every category at any depth, by its full path.
    $categoryItems = [];
    foreach (\App\Support\CategoryTree::options() as $cat) {
        $categoryItems[] = ['id' => $cat['id'], 'name' => $cat['name']];
    }
    $groupItems = $customerGroups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->values()->all();
    $zoneItems = $geoZones->map(fn ($z) => ['id' => $z->id, 'name' => $z->name])->values()->all();
    $shippingItems = collect($shippingMethods)->map(fn ($m) => ['id' => $m['key'], 'name' => $m['name']])->all();
    $currencyItems = $currencies->map(fn ($c) => ['id' => $c->code, 'name' => $c->code . ' (' . $c->symbol . ')'])->values()->all();

    $resolveNames = function (array $ids, array $items) {
        $byId = collect($items)->keyBy('id');
        return collect($ids)->map(fn ($id) => $byId->get($id)['name'] ?? (string) $id)->implode(', ');
    };

    $sentences = [];
    if ($restriction) {
        if ($restriction->min_total) $sentences[] = 'Minimum order total: ' . store_money($restriction->min_total);
        if ($restriction->max_total) $sentences[] = 'Maximum order total: ' . store_money($restriction->max_total);
        if ($restriction->min_weight) $sentences[] = 'Minimum weight: ' . $restriction->min_weight . 'kg';
        if ($restriction->max_weight) $sentences[] = 'Maximum weight: ' . $restriction->max_weight . 'kg';
        if ($restriction->min_quantity) $sentences[] = 'Minimum quantity: ' . $restriction->min_quantity . ' items';
        if ($restriction->max_quantity) $sentences[] = 'Maximum quantity: ' . $restriction->max_quantity . ' items';
        if (!empty($restriction->geo_zone_ids)) $sentences[] = 'Only available in geo zones: ' . $resolveNames($restriction->geo_zone_ids, $zoneItems);
        if (!empty($restriction->customer_group_ids)) $sentences[] = 'Only available for customer groups: ' . $resolveNames($restriction->customer_group_ids, $groupItems);
        if (!empty($restriction->category_ids)) $sentences[] = 'Only available when the cart contains categories: ' . $resolveNames($restriction->category_ids, $categoryItems);
        if (!empty($restriction->brand_ids)) $sentences[] = 'Only available when the cart contains brands: ' . $resolveNames($restriction->brand_ids, $brandItems);
        if (!empty($restriction->shipping_method_keys)) $sentences[] = 'Only available with shipping methods: ' . $resolveNames($restriction->shipping_method_keys, $shippingItems);
        if (!empty($restriction->currency_codes)) $sentences[] = 'Only available in currencies: ' . $resolveNames($restriction->currency_codes, $currencyItems);
        if (!empty($restriction->exclude_geo_zone_ids)) $sentences[] = 'Hidden for geo zones: ' . $resolveNames($restriction->exclude_geo_zone_ids, $zoneItems);
        if (!empty($restriction->exclude_customer_group_ids)) $sentences[] = 'Hidden for customer groups: ' . $resolveNames($restriction->exclude_customer_group_ids, $groupItems);
        if (!empty($restriction->exclude_category_ids)) $sentences[] = 'Hidden when the cart contains categories: ' . $resolveNames($restriction->exclude_category_ids, $categoryItems);
        if (!empty($restriction->exclude_brand_ids)) $sentences[] = 'Hidden when the cart contains brands: ' . $resolveNames($restriction->exclude_brand_ids, $brandItems);
        if (!empty($restriction->exclude_currency_codes)) $sentences[] = 'Hidden in currencies: ' . $resolveNames($restriction->exclude_currency_codes, $currencyItems);
    }
@endphp

{{-- The method's one availability rule: what it says now, in sentences, then the rule's fields.
     Order limits, the conditions that must all match, and the ones that hide the method. The
     rule is its own form, saved from the save bar; Delete rule removes it behind the kit's
     confirm, and the method is then available everywhere. --}}
<x-ui.settings-sheet title="Availability rule" id="sheet-rule-now">
    @if ($restriction && count($sentences) > 0)
        <div class="set-sheet__pad">
            <ul class="pay-rules">
                @foreach ($sentences as $sentence)
                    <li>{{ $sentence }}</li>
                @endforeach
            </ul>
        </div>
    @else
        <div class="set-sheet__pad"><p class="note">No condition is set, so {{ $name }} shows at every checkout.</p></div>
    @endif
    @if ($restriction)
        <x-slot:tools>
            <form method="POST" action="{{ route('admin.payment-restrictions.destroy', $restriction) }}">
                @csrf
                @method('DELETE')
                <x-ui.button size="row" variant="danger" type="submit" icon="trash"
                    data-confirm="Delete the availability rule?"
                    :data-confirm-text="'Every condition is removed. '.$name.' becomes available everywhere.'"
                    data-confirm-label="Delete rule">Delete rule</x-ui.button>
            </form>
        </x-slot:tools>
    @endif
</x-ui.settings-sheet>

<form id="pay-availability-form" method="POST" autocomplete="off" data-save-mode="page"
      action="{{ $restriction ? route('admin.payment-restrictions.update', $restriction) : route('admin.payment-restrictions.store') }}">
    @csrf
    @if ($restriction)
        @method('PUT')
    @else
        <input type="hidden" name="payment_method" value="{{ $method }}">
    @endif

    <x-ui.settings-sheet title="Order limits" line="Leave a limit blank to skip it.">
        <div class="set-sheet__pad">
            <div class="grid grid--3">
                <x-ui.input name="min_total" type="number" label="Min order total" min="0" step="0.01" mono :value="$restriction?->min_total" />
                <x-ui.input name="max_total" type="number" label="Max order total" min="0" step="0.01" mono :value="$restriction?->max_total" />
                <x-ui.input name="min_weight" type="number" label="Min weight (kg)" min="0" step="0.01" mono :value="$restriction?->min_weight" />
                <x-ui.input name="max_weight" type="number" label="Max weight (kg)" min="0" step="0.01" mono :value="$restriction?->max_weight" />
                <x-ui.input name="min_quantity" type="number" label="Min quantity" min="1" mono :value="$restriction?->min_quantity" />
                <x-ui.input name="max_quantity" type="number" label="Max quantity" min="1" mono :value="$restriction?->max_quantity" />
            </div>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Include conditions" line="A section left empty is skipped; every filled section must match.">
        <div class="set-sheet__pad">
            <div class="grid grid--2">
                <x-admin.picklist kit name="geo_zone_ids" label="Only for these geo zones"
                    hint="The shipping address must fall in one of the picked zones."
                    :items="$zoneItems" :selected="old('geo_zone_ids', $restriction?->geo_zone_ids ?? [])" />
                <x-admin.picklist kit name="customer_group_ids" label="Only for these customer groups"
                    :items="$groupItems" :selected="old('customer_group_ids', $restriction?->customer_group_ids ?? [])" />
                <x-admin.picklist kit name="category_ids" label="Only when the cart contains these categories"
                    :items="$categoryItems" :selected="old('category_ids', $restriction?->category_ids ?? [])" />
                <x-admin.picklist kit name="brand_ids" label="Only when the cart contains these brands"
                    :items="$brandItems" :selected="old('brand_ids', $restriction?->brand_ids ?? [])" />
                <x-admin.picklist kit name="currency_codes" label="Only in these currencies"
                    :items="$currencyItems" :selected="old('currency_codes', $restriction?->currency_codes ?? [])" />
                <x-admin.picklist kit name="shipping_method_keys" label="Only with these shipping methods"
                    :items="$shippingItems" :selected="old('shipping_method_keys', $restriction?->shipping_method_keys ?? [])" />
            </div>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Exclude conditions" :line="'One match anywhere below hides '.$name.'.'">
        <div class="set-sheet__pad">
            <div class="grid grid--2">
                <x-admin.picklist kit name="exclude_geo_zone_ids" label="Exclude geo zones"
                    :items="$zoneItems" :selected="old('exclude_geo_zone_ids', $restriction?->exclude_geo_zone_ids ?? [])" />
                <x-admin.picklist kit name="exclude_customer_group_ids" label="Exclude customer groups"
                    :items="$groupItems" :selected="old('exclude_customer_group_ids', $restriction?->exclude_customer_group_ids ?? [])" />
                <x-admin.picklist kit name="exclude_category_ids" label="Exclude categories"
                    :items="$categoryItems" :selected="old('exclude_category_ids', $restriction?->exclude_category_ids ?? [])" />
                <x-admin.picklist kit name="exclude_brand_ids" label="Exclude brands"
                    :items="$brandItems" :selected="old('exclude_brand_ids', $restriction?->exclude_brand_ids ?? [])" />
                <x-admin.picklist kit name="exclude_currency_codes" label="Exclude currencies"
                    :items="$currencyItems" :selected="old('exclude_currency_codes', $restriction?->exclude_currency_codes ?? [])" />
            </div>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Rule" id="sheet-rule-active">
        <x-ui.switch name="is_active" label="Active" :checked="(bool) ($restriction?->is_active ?? true)" id="f-rule-active" />
    </x-ui.settings-sheet>
</form>
