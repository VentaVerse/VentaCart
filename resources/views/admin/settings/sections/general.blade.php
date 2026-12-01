{{-- General: the store's name and contact details, its time zone and the search defaults. One
     form, saved through the store identity endpoint, which also keeps the general settings group.
     Also the settings list's own page ($landing), where it shows beside the list. --}}
@php
    $formId = 'general-form';
    $currentTz = old('groups.general.timezone', $settings['general']['timezone'] ?? config('app.timezone', 'Asia/Manila'));
    $timezones = array_combine(timezone_identifiers_list(), timezone_identifiers_list());
@endphp
<x-admin.settings-shell active="general" :landing="$landing ?? false">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.settings.identity.update')" autocomplete="off">
        <x-ui.settings-sheet title="Store" line="The name shoppers see, and how they reach you.">
            <x-ui.input name="site_name" label="Store name" :value="$settings['identity']['site_name'] ?? ''" required maxlength="120" />
            <x-ui.input name="email" type="email" label="Email" :value="\App\Support\StoreIdentity::email()" maxlength="255" autocomplete="email"
                help="Shoppers see it, and store emails are sent from it." />
            <x-ui.input name="phone" type="tel" label="Phone" :value="\App\Support\StoreIdentity::phone()" maxlength="40" autocomplete="tel"
                help="Shown to shoppers where your theme displays contact details." />
            @php $addressError = $errors->first('address') ?: null; @endphp
            <x-ui.field for="f-address" label="Address" help="Shown to shoppers where your theme displays contact details." :error="$addressError" error-id="f-address-error">
                <textarea class="input textarea textarea--short" id="f-address" name="address" rows="3" maxlength="500" autocomplete="street-address"
                    @if ($addressError) aria-invalid="true" aria-describedby="f-address-error" @endif>{{ old('address', \App\Support\StoreIdentity::address()) }}</textarea>
            </x-ui.field>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Time zone" line="Order times, reports and scheduled tasks follow it.">
            <x-ui.select name="groups[general][timezone]" label="Time zone" :options="$timezones" :value="$currentTz" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Search defaults" line="What search results show for pages that set none of their own.">
            <x-ui.input name="groups[general][default_meta_title]" label="Default meta title" :value="$settings['general']['default_meta_title'] ?? ''"
                :placeholder="$settings['identity']['site_name'] ?? 'My Store'" help="The homepage title and the fallback for pages without their own." />
            @php $descError = $errors->first('groups.general.default_meta_description') ?: null; @endphp
            <x-ui.field for="f-meta-description" label="Default meta description" help="Shown in search results for the homepage. Keep it under 155 characters." :error="$descError" error-id="f-meta-description-error">
                <textarea class="input textarea textarea--short" id="f-meta-description" name="groups[general][default_meta_description]" rows="2"
                    @if ($descError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('groups.general.default_meta_description', $settings['general']['default_meta_description'] ?? '') }}</textarea>
            </x-ui.field>
            <x-ui.input name="groups[general][default_meta_keywords]" label="Meta keywords" :value="$settings['general']['default_meta_keywords'] ?? ''"
                help="Comma separated. Low impact on modern search." />
            <x-ui.input name="groups[general][google_site_verification]" label="Google site verification" mono :value="$settings['general']['google_site_verification'] ?? ''"
                help="The content value from the Search Console verification meta tag." />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
