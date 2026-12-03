{{-- The free shipping rules list, in the order checkout tries them (the first match applies),
     with New rule in the header. --}}
<x-admin.page title="Free shipping rules" line="The first matching rule applies; the ones below it are not tried." :trail="[['Shipping', route('admin.shipping-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    @if ($rules->isNotEmpty())
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.free-shipping-rules.create')">New rule</x-ui.button>
        </x-slot:actions>
    @endif

    @include('shipping-free::partials.rules-table')
</x-admin.page>
