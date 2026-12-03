{{-- One payment method's page, under a link back to Payments, in two tabs (the open one is in
     the address, ?tab=): Configuration, the method extension's own form, and Availability, the
     method's one availability rule. Each tab's form saves from its own save bar. The header
     carries the method's extension actions, the same main button and row menu as the
     Extensions list. --}}
@php
    $tabs = ['config' => 'Configuration', 'availability' => 'Availability'];
    $open = array_key_exists((string) request('tab'), $tabs) ? (string) request('tab') : 'config';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get($extension);
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page :title="$name" :line="$description" :trail="[['Payments', route('admin.payment-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    @if ($module)
        <x-slot:actions>
            @include('admin.extensions.partials.row-actions')
        </x-slot:actions>
    @endif
    <x-slot:savebar>
        <x-ui.savebar form="pay-config-form" />
        <x-ui.savebar form="pay-availability-form" />
    </x-slot:savebar>
    @if ($errors->any() || (is_string(session('error')) && session('error') !== ''))
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>{{ session('error') ?: 'Nothing was saved. Check the fields marked below.' }}</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <div class="pay-page">
        <div class="tabs" role="tablist" aria-label="{{ $name }} sections" data-tabs="tab">
            @foreach ($tabs as $key => $label)
                <button type="button" class="tab" role="tab" id="pay-tab-{{ $key }}" aria-controls="pay-panel-{{ $key }}" data-tab="{{ $key }}"
                    aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}">{{ $label }}</button>
            @endforeach
        </div>

        <div role="tabpanel" id="pay-panel-config" aria-labelledby="pay-tab-config" @if ($open !== 'config') hidden @endif>
            @include($configView)
        </div>

        <div role="tabpanel" id="pay-panel-availability" aria-labelledby="pay-tab-availability" @if ($open !== 'availability') hidden @endif>
            @include('admin.settings.payments.partials.availability')
        </div>
    </div>
</x-admin.page>
