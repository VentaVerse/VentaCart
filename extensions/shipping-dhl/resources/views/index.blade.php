{{-- DHL Express, the extension's page: its credentials (a saved key or password is never sent back
     to the page; its field stays blank with a hint naming the last characters, and a blank field
     keeps it), saved from the header or the save bar, and a connection test that asks DHL for one
     live quote with the saved credentials. The extension's own actions sit in the header. --}}
@php
    $formId = 'dhl-form';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get('shipping-dhl');
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page title="DHL Express" line="International shipments priced live by DHL." :trail="[['Shipping', route('admin.shipping-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <div class="pay-page">
        <form id="{{ $formId }}" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
            @csrf
            <input type="hidden" name="group" value="shipping">
            <input type="hidden" name="_redirect" value="{{ route('admin.shipping-settings.dhl') }}">

            <x-ui.settings-sheet title="Credentials">
                <x-ui.input name="settings[dhl_site_id]" label="Site ID" mono autocomplete="off" placeholder="Enter Site ID"
                    :help="! empty($maskedKeys['dhl_site_id'] ?? null) ? 'The current key ends in '.$maskedKeys['dhl_site_id'].'. Blank keeps it.' : null" />
                <x-ui.input name="settings[dhl_password]" type="password" label="Password" mono autocomplete="new-password" placeholder="Enter Password"
                    :help="! empty($maskedKeys['dhl_password'] ?? null) ? 'The current password ends in '.$maskedKeys['dhl_password'].'. Blank keeps it.' : null" />
                <x-ui.input name="settings[dhl_account_number]" label="Account number" mono :value="$settings['shipping']['dhl_account_number'] ?? ''" />
            </x-ui.settings-sheet>
        </form>

        <x-ui.settings-sheet title="Test connection" line="Asks DHL for one live quote, Manila to Singapore, with the saved credentials, so save first.">
            <div class="set-sheet__row" x-data="{ testing: false }">
                <span class="note">Uses the credentials as saved, not as typed.</span>
                <button type="button" class="btn btn--secondary btn--row" :disabled="testing" data-test-dhl
                        @click="testing = true; vPost(@js(route('admin.settings.test-dhl'))).finally(() => testing = false)">
                    <span x-text="testing ? 'Testing…' : 'Test connection'">Test connection</span>
                </button>
            </div>
        </x-ui.settings-sheet>
    </div>
</x-admin.page>
