{{-- Store credit's settings, where Configure lands: the credit line's place among the order totals,
     saved from the header or the save bar. Credit is granted or taken on each customer's own page;
     the ledger of every entry is linked from the header, beside the extension's own actions. --}}
@php
    $formId = 'store-credit-settings-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('store-credit');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page title="Store credit" line="Applies itself against the order total at checkout. Credit is granted or taken on each customer's own page."
    :trail="[['Order totals', route('admin.extensions.order-totals')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.button :href="route('admin.store-credit.ledger')">Ledger</x-ui.button>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <div class="pay-page">
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
            @csrf
            <input type="hidden" name="group" value="totals">
            <input type="hidden" name="_redirect" value="{{ route('admin.store-credit.index') }}">

            <x-ui.settings-sheet title="Checkout" line="Total lines run lowest sort order first. Credit after coupons stretches a balance further.">
                <x-ui.input name="settings[store_credit_sort_order]" label="Sort order" type="number" min="0" max="9999" step="1" mono
                    :value="(string) $sortOrder" />
            </x-ui.settings-sheet>
        </form>
    </div>
</x-admin.page>
