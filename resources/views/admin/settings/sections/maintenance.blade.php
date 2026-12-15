{{-- Maintenance: close the store to shoppers, and the words they read while it is closed. --}}
@php
    $formId = 'maintenance-form';
    $maintenance = $settings['maintenance'] ?? [];
    $messageError = $errors->first('message') ?: null;
@endphp
<x-admin.settings-shell active="maintenance">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>

    <x-ui.form :id="$formId" :action="route('admin.settings.maintenance.update')" autocomplete="off">
        <x-ui.settings-sheet title="Store">
            <x-ui.switch name="enabled" label="Close the store to shoppers" :checked="($maintenance['enabled'] ?? '0') === '1'" />
            <x-ui.input name="heading" label="Heading" :maxlength="\App\Support\Maintenance::HEADING_MAX"
                :value="old('heading', $maintenance['heading'] ?? \App\Support\Maintenance::DEFAULT_HEADING)" />
            <x-ui.field for="f-message" label="Message" :error="$messageError" error-id="f-message-error">
                <textarea class="input textarea textarea--short" id="f-message" name="message" rows="3" maxlength="{{ \App\Support\Maintenance::MESSAGE_MAX }}"
                    @if ($messageError) aria-invalid="true" aria-describedby="f-message-error" @endif>{{ old('message', $maintenance['message'] ?? \App\Support\Maintenance::DEFAULT_MESSAGE) }}</textarea>
            </x-ui.field>
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
