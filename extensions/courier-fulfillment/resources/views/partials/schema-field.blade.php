{{-- One field of a courier's settingsSchema(), as a row of the courier page's settings sheet.
     Included with plain variables, since only the courier page uses it:
       $field        the schema field (key, label, type, options, encrypted, help, hint)
       $value        the stored value of a plain field
       $masked       the mask of a stored secret, or null
       $unreadable   true when a stored secret no longer decrypts
       $courierKey   the courier's key, for the reveal endpoint
       $isModeField  true for the field that drives the page's Alpine `mode`
     Every encrypted field, whatever its declared type, is the shared stored-secret control: the
     page carries only the mask, and View asks the reveal endpoint. help and hint both go into
     the field's help mark. --}}
@php
    $name = 'settings['.$field['key'].']';
    $id = 'cf-'.$field['key'];
    $errorKey = 'settings.'.$field['key'];
    $helpText = trim(implode(' ', array_filter([$field['help'] ?? null, $field['hint'] ?? null])));
    $helpText = $helpText !== '' ? $helpText : null;
@endphp
@if ($field['type'] === 'toggle')
    <label class="switch" for="{{ $id }}">
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @checked(($value ?? '0') === '1')>
        <span class="switch__track" aria-hidden="true"></span>
        <span>{{ $field['label'] }}@if ($helpText) <button type="button" class="help" data-tip="{{ $helpText }}" aria-label="About {{ $field['label'] }}: {{ $helpText }}">?</button>@endif</span>
    </label>
@elseif ($field['type'] === 'select')
    <x-ui.field :for="$id" :label="$field['label']" :help="$helpText" :error="$errors->first($errorKey) ?: null" :error-id="$id.'-error'">
        <select id="{{ $id }}" name="{{ $name }}" class="select" @if ($isModeField) x-model="mode" @endif>
            @foreach ($field['options'] ?? [] as $opt)
                <option value="{{ $opt['value'] }}" @selected((string) $value === (string) $opt['value'])>{{ $opt['label'] }}</option>
            @endforeach
        </select>
    </x-ui.field>
@elseif (! empty($field['encrypted']) || in_array($field['type'], ['secret', 'password'], true))
    {{-- A group, not a label: a label around buttons sends a click on its text to the first. --}}
    <div class="field" role="group" aria-labelledby="{{ $id }}-label">
        <span class="label" id="{{ $id }}-label">
            {{ $field['label'] }}
            @if ($helpText)<button type="button" class="help" data-tip="{{ $helpText }}" aria-label="About {{ $field['label'] }}: {{ $helpText }}">?</button>@endif
        </span>
        <x-admin.secret :name="$name" type="text"
            :masked="$masked"
            :unreadable="! empty($unreadable)"
            :label="$field['label']"
            :maxlength="\Extensions\CourierFulfillment\Support\CourierSecrets::MAX_LENGTH"
            :editing="$errors->has($errorKey)"
            :reveal-url="route('admin.fulfillment.settings.reveal-secret', ['courier' => $courierKey, 'key' => $field['key']])"
            remove-name="remove_secrets[]"
            :remove-value="$field['key']"
            :placeholder="$field['placeholder'] ?? 'Paste the key'" />
        @error($errorKey)
            <p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>
        @enderror
    </div>
@else
    <x-ui.field :for="$id" :label="$field['label']" :help="$helpText" :error="$errors->first($errorKey) ?: null" :error-id="$id.'-error'">
        <input type="text" id="{{ $id }}" name="{{ $name }}" value="{{ $value }}" class="input" placeholder="{{ $field['placeholder'] ?? '' }}">
    </x-ui.field>
@endif
