{{-- One payment method's page, under a link back to Payments, in two tabs (the open one is in
     the address, ?tab=): Configuration, the method extension's own form, and Availability, the
     method's one availability rule. Each tab's form has its own header Save, shown only while
     that form has changes. The header also carries the method's extension actions, the same
     main button and row menu as the Extensions list. --}}
@php
    $tabs = ['config' => 'Configuration', 'availability' => 'Availability'];
    $open = array_key_exists((string) request('tab'), $tabs) ? (string) request('tab') : 'config';
    $manager = app(\App\Services\ExtensionManager::class);
    $manifest = $manager->discovered()->get($extension);
    $module = $manifest ? \App\Support\ExtensionCard::for($manifest, $manager) : null;
@endphp
<x-admin.page :title="$name" :line="$description" :trail="[['Payments', route('admin.payment-settings.index')]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @if ($module)
            @include('admin.extensions.partials.row-actions')
        @endif
        <x-ui.button type="submit" variant="primary" form="pay-config-form" data-when-dirty hidden>Save</x-ui.button>
        <x-ui.button type="submit" variant="primary" form="pay-availability-form" data-when-dirty hidden>Save</x-ui.button>
    </x-slot:actions>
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
