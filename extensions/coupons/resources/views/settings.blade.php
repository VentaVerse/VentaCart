{{-- Coupons' settings, where Configure lands: the coupon line's place among the order totals,
     saved from the header or the save bar. The coupons themselves are managed on the coupon list,
     linked from the header. The extension's own actions sit in the header too. --}}
@php
    $formId = 'coupon-settings-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('coupons');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page title="Coupon settings" line="Discount codes customers apply at checkout."
    :trail="[['Order totals', route('admin.extensions.order-totals')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.button :href="route('admin.coupons.index')">Manage coupons</x-ui.button>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <div class="pay-page">
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
            @csrf
            <input type="hidden" name="group" value="totals">
            <input type="hidden" name="_redirect" value="{{ route('admin.coupons.settings') }}">

            <x-ui.settings-sheet title="Checkout" line="Total lines run lowest sort order first. Coupons before store credit lets the discount land before credit is drawn.">
                <x-ui.input name="settings[coupon_sort_order]" label="Sort order" type="number" min="0" max="9999" step="1" mono
                    :value="(string) $sortOrder" />
            </x-ui.settings-sheet>
        </form>
    </div>
</x-admin.page>
