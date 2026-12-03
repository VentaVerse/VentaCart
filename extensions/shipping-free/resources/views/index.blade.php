{{-- Free Shipping, the extension's page: its rules, in the order checkout tries them (the first
     match applies), with New rule and the extension's own actions in the header. --}}
@php
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('shipping-free');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
    $rules = $freeShippingRules;
@endphp
<x-admin.page title="Free Shipping" line="The first matching rule applies; the ones below it are not tried." :trail="[['Shipping', route('admin.shipping-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        @if ($rules->isNotEmpty())
            <x-ui.button variant="primary" icon="plus" :href="route('admin.free-shipping-rules.create')">New rule</x-ui.button>
        @endif
    </x-slot:actions>

    @include('shipping-free::partials.rules-table')
</x-admin.page>
