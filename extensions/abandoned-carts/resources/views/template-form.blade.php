{{-- One reminder template, for adding one ($emailTemplate null) and for one on file: a record in
     the pane, under a link back to the templates. Its name, slug (set once, on create), subject and
     body (in the rich text editor), saved from the header or the save bar, then the placeholders
     it understands, each copied with a click. Delete sits in the overflow menu behind the kit's
     confirm. --}}
@php
    $creating = $emailTemplate === null;
    $formId = 'template-form';
    $list = route('admin.abandoned-carts.templates');
    $heading = $creating ? 'New template' : $emailTemplate->name;
    $saveLabel = $creating ? 'Create template' : 'Save';
    $failed = $errors->any();
    $bodyError = $errors->first('body') ?: null;
@endphp
<x-abandoned-carts::space :title="$heading" active="templates" :heading="$heading" :back="['Templates', $list]">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$emailTemplate->name" id="template-more">
                <form method="POST" action="{{ route('admin.abandoned-carts.templates.destroy', $emailTemplate) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$emailTemplate->name.'?'"
                        data-confirm-text="This cannot be undone. A template a rule still uses is kept."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.abandoned-carts.templates.store') : route('admin.abandoned-carts.templates.update', $emailTemplate) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Content">
            <x-ui.input name="name" label="Name" required maxlength="255" :value="$emailTemplate?->name" />
            @if ($creating)
                <x-ui.input name="slug" label="Slug" required mono maxlength="255" value="abandoned_cart_"
                    help="Starts with abandoned_cart_, in lowercase with underscores. It cannot change later." />
            @else
                <div class="set-sheet__row"><span>Slug</span><span class="mono">{{ $emailTemplate->slug }}</span></div>
            @endif
            <x-ui.input name="subject" label="Subject" required maxlength="500" :value="$emailTemplate?->subject" />
            <div class="set-sheet__pad">
                <x-ui.field for="template-body" label="Body" required :error="$bodyError" error-id="template-body-error">
                    <textarea class="input textarea set-editor" id="template-body" name="body" rows="14"
                        @if ($bodyError) aria-invalid="true" aria-describedby="template-body-error" @endif>{{ old('body', $emailTemplate?->body) }}</textarea>
                </x-ui.field>
            </div>
        </x-ui.settings-sheet>
    </form>

    @if (! empty($placeholders))
        <x-ui.settings-sheet title="Placeholders" line="Click one to copy it, then paste it into the subject or body.">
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
</x-abandoned-carts::space>
