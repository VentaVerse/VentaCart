{{-- A message body in the rich text editor, with the placeholders above it: each inserts its
     token where the cursor is. The editor writes its HTML back into the textarea and tells the
     form on every edit, so the dirty check and the leave guard see it; the body it tidies on load
     counts as loaded. Expects $formId, $value and $tokens; $locked shows the body read only. --}}
@php
    $locked = $locked ?? false;
    $bodyError = $errors->first('body') ?: null;
@endphp
<div class="set-sheet__pad">
    <x-ui.field for="ec-body" label="Body" :error="$bodyError" error-id="ec-body-error">
        @unless ($locked)
            <div class="ec-tokens" role="toolbar" aria-label="Insert a placeholder">
                @foreach ($tokens as $key => $label)
                    <button type="button" class="ec-token" data-token="{{ $key }}">
                        <span>{{ $label }}</span>
                        <span class="ec-token__key mono">{{ '{'.$key.'}' }}</span>
                    </button>
                @endforeach
            </div>
        @endunless
        <textarea class="input textarea set-editor" id="ec-body" name="body" rows="16"
            @if ($bodyError) aria-invalid="true" aria-describedby="ec-body-error" @endif>{{ $value }}</textarea>
    </x-ui.field>
</div>

@push('scripts')
    <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    <script>
        (function () {
            var form = document.getElementById(@js($formId));
            tinymce.init({
                selector: '#ec-body',
                height: 420,
                menubar: 'file edit view insert format table',
                plugins: 'lists link autolink code table image fullscreen',
                toolbar: 'undo redo | blocks | bold italic underline strikethrough | bullist numlist | alignleft aligncenter alignright | link image table | removeformat code fullscreen',
                content_style: 'body { font-family: Archivo, ui-sans-serif, system-ui, sans-serif; font-size: 14px; } img { max-width: 100%; height: auto; }',
                branding: false,
                promotion: false,
                license_key: 'gpl',
                relative_urls: false,
                remove_script_host: true,
                image_advtab: true,
                image_dimensions: true,
                readonly: @js($locked),
                setup: function (editor) {
                    editor.on('init', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new CustomEvent('ui:rebase', { detail: { name: 'body' } }));
                    });
                    editor.on('input change undo redo', function () {
                        editor.save();
                        if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
                    });
                },
            });

            // A placeholder goes in where the cursor is.
            document.addEventListener('click', function (ev) {
                var button = ev.target.closest('.ec-token');
                if (!button) return;
                var editor = tinymce.get('ec-body');
                if (!editor || editor.mode.isReadOnly()) return;
                editor.insertContent('{' + button.dataset.token + '}');
                editor.focus();
                editor.save();
                if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
            });

            // A form posts what its textarea holds; the editor's last keystroke may not have synced yet.
            document.addEventListener('submit', function () { if (window.tinymce) tinymce.triggerSave(); }, true);
        })();
    </script>
@endpush
