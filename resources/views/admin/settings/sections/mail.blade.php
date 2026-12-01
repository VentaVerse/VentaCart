{{-- Email: the mail server every order email and alert is sent through, and a test send. The
     settings group is "mail". Emails are sent from the store email and name set under General. --}}
@php
    $formId = 'mail-form';
    $mail = $settings['mail'] ?? [];
@endphp
<x-admin.settings-shell active="mail">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.settings.update')" autocomplete="off">
        <input type="hidden" name="_redirect" value="{{ route('admin.settings.section', 'mail') }}">

        <x-ui.settings-sheet title="Mail server" line="The server the store sends its email through.">
            <x-ui.select name="groups[mail][driver]" label="Send through" :options="['smtp' => 'SMTP server', 'mail' => 'PHP Mail / Sendmail']" :value="$mail['driver'] ?? 'smtp'" />
            <x-ui.select name="groups[mail][encryption]" label="Encryption" :options="['' => 'None', 'tls' => 'TLS', 'ssl' => 'SSL']" :value="$mail['encryption'] ?? 'tls'" />
            <x-ui.input name="groups[mail][host]" label="Host" mono :value="$mail['host'] ?? ''" autocomplete="off" />
            <x-ui.input name="groups[mail][port]" type="number" label="Port" mono :value="$mail['port'] ?? '587'" autocomplete="off" />
            <x-ui.input name="groups[mail][username]" label="Username" :value="$mail['username'] ?? ''" autocomplete="off" />
            {{-- The saved password is never sent to the page: the box shows a mask, and only a
                 new value typed after Change is posted. --}}
            <div class="field">
                <span class="label">Password</span>
                <x-admin.secret name="groups[mail][password]" label="SMTP password"
                    :masked="! empty($mail['password']) ? str_repeat('•', 12) : null"
                    placeholder="SMTP password" />
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Sender" line="Who email comes from.">
            <div class="set-sheet__row">
                <span>
                    {{ \App\Support\StoreIdentity::name() }}
                    @if (filled(\App\Support\StoreIdentity::email()))
                        <span class="mono">&lt;{{ \App\Support\StoreIdentity::email() }}&gt;</span>
                    @endif
                </span>
                <a class="btn btn--ghost btn--row" href="{{ route('admin.settings.section', 'general') }}">Change in General</a>
            </div>
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Send a test" line="Sends one email with the server values above, saved or not.">
            {{-- Enter runs the test, never the page save: the test sits inside the page's one
                 form, and a test must not submit it. --}}
            <div class="field set-test" x-data="{ to: @js(auth()->user()->email), sending: false }">
                <span class="label"><label for="f-test-to">Send to</label></span>
                <span class="set-test__line">
                    <input type="email" id="f-test-to" class="input" x-model="to"
                           @keydown.enter.prevent="$el.closest('.set-test').querySelector('button').click()">
                    <button type="button" class="btn btn--secondary" :disabled="sending || !to"
                            @click="
                                sending = true;
                                const f = new FormData(document.getElementById(@js($formId)));
                                vPost(@js(route('admin.settings.test-mail')), {
                                    to,
                                    override: {
                                        driver: f.get('groups[mail][driver]'),
                                        host: f.get('groups[mail][host]'),
                                        port: f.get('groups[mail][port]'),
                                        username: f.get('groups[mail][username]'),
                                        password: f.get('groups[mail][password]') || '',
                                        encryption: f.get('groups[mail][encryption]'),
                                    },
                                }).finally(() => sending = false);
                            ">
                        <span x-text="sending ? 'Sending…' : 'Send test'">Send test</span>
                    </button>
                </span>
            </div>
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
