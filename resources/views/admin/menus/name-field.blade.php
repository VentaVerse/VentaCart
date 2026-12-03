{{-- A menu's name, as the Add a menu and Rename forms ask for it. Each form has its own error bag,
     so the value and the error are passed in rather than read from the last request. --}}
<x-ui.field :for="$fieldId" label="Menu name" required :error="$error" :error-id="$fieldId.'-error'">
    <input class="input" type="text" id="{{ $fieldId }}" name="name" value="{{ $value }}" required maxlength="120" autocomplete="off"
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $fieldId }}-error" @endif>
</x-ui.field>
@if ($help)
    <p class="note note--under">{{ $help }}</p>
@endif
