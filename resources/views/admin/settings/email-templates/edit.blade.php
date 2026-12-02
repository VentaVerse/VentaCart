{{-- One email template, in the settings pane: its subject and body (in the rich text editor),
     saved from the header or the save bar; a test send of it to your own address, with sample
     order and customer data so every placeholder reads as something; what the template is; and
     the placeholders it understands, each copied with a click. --}}
@php
    $formId = 'template-form';
    $list = route('admin.email-templates.index');
    $isCustomer = $emailTemplate->type === 'customer';
    $bodyError = $errors->first('body') ?: null;
@endphp
<x-admin.settings-shell :title="$emailTemplate->name" active="email-templates" :heading="$emailTemplate->name" line="" :back="['Email templates', $list]">
    <x-slot:actions>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" />
    </x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" mode="page" method="PUT" :action="route('admin.email-templates.update', $emailTemplate)" autocomplete="off">
        <x-ui.settings-sheet title="Content" id="template-content-title">
            <x-ui.input name="subject" id="template-subject" label="Subject" :value="$emailTemplate->subject" maxlength="255" required />
            <div class="set-sheet__pad">
                <x-ui.field for="template-body" label="Body" required :error="$bodyError" error-id="template-body-error">
                    <textarea class="input textarea set-editor" id="template-body" name="body" rows="14" data-template-editor
                        @if ($bodyError) aria-invalid="true" aria-describedby="template-body-error" @endif>{{ old('body', $emailTemplate->body) }}</textarea>
                </x-ui.field>
            </div>
        </x-ui.settings-sheet>
    </x-ui.form>

    <x-ui.settings-sheet title="Send a test" id="template-test-title" line="Sample order and customer data, so every placeholder resolves to something readable.">
        <div class="set-sheet__row" x-data="{ sending: false }">
            <span class="set-test__to">To <span class="mono">{{ auth()->user()->email }}</span></span>
            <button type="button" class="btn btn--secondary btn--row" x-bind:disabled="sending"
                x-on:click="sending = true; vPost(@js(route('admin.email-templates.send-test', $emailTemplate))).finally(() => sending = false)">
                <span x-text="sending ? 'Sending…' : 'Send a test'">Send a test</span>
            </button>
        </div>
    </x-ui.settings-sheet>

    <x-ui.settings-sheet title="Template" id="template-about-title">
        <div class="set-sheet__row"><span>Slug</span><span class="mono">{{ $emailTemplate->slug }}</span></div>
        <div class="set-sheet__row"><span>Sent to</span><x-ui.badge :state="$isCustomer ? 'good' : 'neutral'">{{ $isCustomer ? 'Customer' : 'Admin' }}</x-ui.badge></div>
        <div class="set-sheet__row"><span>Status</span><x-ui.badge :state="$emailTemplate->is_active ? 'good' : 'neutral'">{{ $emailTemplate->is_active ? 'Active' : 'Disabled' }}</x-ui.badge></div>
    </x-ui.settings-sheet>

    @if (count($placeholders) > 0)
        <x-ui.settings-sheet title="Placeholders" id="template-placeholders-title" line="Click one to copy it, then paste it into the subject or body.">
            <div class="set-sheet__pad set-chips">
                @foreach ($placeholders as $placeholder)
                    <button type="button" class="btn btn--secondary btn--row mono" data-placeholder
                        x-data x-on:click="vCopy(@js('{'.$placeholder.'}')).then(ok => { if (!ok) return; const t = $el.textContent; $el.textContent = 'Copied'; setTimeout(() => $el.textContent = t, 1500); })">{{ '{'.$placeholder.'}' }}</button>
                @endforeach
            </div>
        </x-ui.settings-sheet>
    @endif

    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
        <script>
            tinymce.init({
                selector: '#template-body',
                height: 450,
                menubar: false,
                plugins: 'lists link autolink code table',
                toolbar: 'undo redo | blocks | bold italic underline strikethrough | forecolor backcolor | bullist numlist | link table | removeformat code',
                content_style: 'body { font-family: Arial, Helvetica, sans-serif; font-size: 14px; background-color: #1a1a1a; color: #e8e8e8; } a { color: #F5A623; }',
                branding: false,
                promotion: false,
                license_key: 'gpl',
                convert_urls: false,
                setup: function (editor) {
                    var form = document.getElementById(@js($formId));
                    // The editor tidies the body as it loads; that tidied body counts as loaded,
                    // so opening the page does not raise the save bar.
                    editor.on('init', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: 'body' } }));
                    });
                    // The editor lives outside the form's input events; it syncs back to the
                    // textarea and tells the form on every edit, so the save bar and the leave
                    // guard see its changes.
                    editor.on('input change undo redo', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new Event('input'));
                    });
                },
            });
        </script>
    @endpush
</x-admin.settings-shell>
