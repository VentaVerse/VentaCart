{{-- One flat rate, for adding one ($rate null) and for one on file. A record under a link back
     to Flat Rate: the name shoppers see, the cost, its geo zone and customer group, its order
     and whether it is active. Save in the header and the save bar, Delete in the overflow menu
     behind the kit's confirm. The fields post as before. --}}
@php
    $creating = $rate === null;
    $formId = 'flat-rate-form';
    $list = route('admin.shipping-settings.flat-rate');
    $title = $creating ? 'New flat rate' : ($rate->name ?: 'Flat rate');
    $saveLabel = $creating ? 'Create flat rate' : 'Save';
    $failed = $errors->any();
    $storeSymbol = (string) app(\App\Services\ThemeService::class)->getDefaultCurrency()?->symbol;
    $costLabel = $storeSymbol !== '' ? "Cost ({$storeSymbol})" : 'Cost';
@endphp
<x-admin.page :title="$title" :trail="[['Flat Rate', $list]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="flat-rate-more">
                <form method="POST" action="{{ route('admin.flat-rates.destroy', $rate) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="The method stops being offered at checkout at once."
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
          action="{{ $creating ? route('admin.flat-rates.store') : route('admin.flat-rates.update', $rate) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Method">
            <x-ui.input name="name" label="Name" required :value="$rate?->name" help="Shown at checkout exactly as typed." />
            <x-ui.input name="cost" type="number" :label="$costLabel" required step="0.01" min="0" mono num
                :value="$rate?->cost ?? '0.00'" help="0 makes it free, for pickup or promotions." />
            <x-ui.select name="geo_zone_id" label="Geo zone" placeholder="All zones"
                :options="$geoZones->pluck('name', 'id')->all()" :value="$rate?->geo_zone_id" />
            <x-ui.select name="customer_group_id" label="Customer group" placeholder="All customers"
                :options="$customerGroups->pluck('name', 'id')->all()" :value="$rate?->customer_group_id" />
            <x-ui.input name="sort_order" type="number" label="Sort order" mono :value="$rate?->sort_order ?? 0" />
            <x-ui.switch name="is_active" label="Active" :checked="(bool) ($rate?->is_active ?? true)" />
        </x-ui.settings-sheet>
    </form>
</x-admin.page>
