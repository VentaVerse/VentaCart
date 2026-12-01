{{-- The store's own customer fields on the customer page: Newsletter and Password. Read only, the
     newsletter choice only. A new customer needs a password. On a saved customer the password
     field is not drawn until Change password is pressed: an email beside a password reads as a
     sign-in form to a browser, which would fill in the admin's own saved details and leave the
     page with unsaved changes nobody made. Left blank, the password stays as it is. --}}
@if ($readonly)
    <div class="kv"><span>Newsletter</span><span>{{ $customer->newsletter ? 'Yes' : 'No' }}</span></div>
@else
    <x-ui.switch name="newsletter" label="Newsletter" :checked="(bool) ($customer?->newsletter ?? false)" />
    @if ($customer === null)
        <x-ui.input name="password" id="customer-password" label="Password" type="password" autocomplete="new-password" minlength="8" maxlength="255" required
            help="At least 8 characters. The customer can change it from their account." />
    @else
        @php $passwordError = $errors->first('password') ?: null; @endphp
        <x-ui.field for="customer-password" label="Password" :error="$passwordError" error-id="customer-password-error">
            <div x-data="{ changing: {{ $passwordError ? 'true' : 'false' }} }">
                <x-ui.button x-show="!changing" x-on:click="changing = true">Change password</x-ui.button>
                <template x-if="changing">
                    <input class="input" type="password" id="customer-password" name="password" autocomplete="new-password" minlength="8" maxlength="255"
                        placeholder="New password" x-init="$nextTick(() => $el.focus())"
                        @if ($passwordError) aria-invalid="true" aria-describedby="customer-password-error" @endif>
                </template>
            </div>
        </x-ui.field>
    @endif
@endif
