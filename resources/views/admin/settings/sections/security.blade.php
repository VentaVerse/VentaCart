{{-- Security: the admin's address, and the challenge in front of the public forms. --}}
@php
    $formId = 'security-form';
    $security = $settings['security'] ?? [];
@endphp
<x-admin.settings-shell active="security">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.settings.update')" autocomplete="off">
        <input type="hidden" name="_redirect" value="{{ route('admin.settings.section', 'security') }}">

        <x-ui.settings-sheet title="Admin address" line="Saving a new path moves the whole admin there.">
            <x-ui.input name="groups[security][admin_prefix]" label="Admin path" mono prefix="/" required pattern="[a-z][a-z0-9\-]*"
                :value="$security['admin_prefix'] ?? 'admin'"
                help="Lowercase letters, numbers and hyphens, starting with a letter." />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Turnstile" line="Challenges the sign-in, registration, contact and stock alert forms. Keys come from your Cloudflare dashboard.">
            <x-ui.switch name="groups[security][turnstile_enabled]" label="Use Turnstile" :checked="($security['turnstile_enabled'] ?? '0') === '1'" />
            <x-ui.input name="groups[security][turnstile_site_key]" label="Site key" mono :value="$security['turnstile_site_key'] ?? ''"
                placeholder="0x4AAAAAAA..." autocomplete="off" />
            <div class="field">
                <span class="label">Secret key</span>
                <x-admin.secret name="groups[security][turnstile_secret_key]" label="Turnstile secret key"
                    :masked="$maskedKeys['turnstile_secret_key'] ?? null"
                    :reveal-url="route('admin.settings.reveal-secret', ['group' => 'security', 'key' => 'turnstile_secret_key'])"
                    placeholder="Enter secret key" />
            </div>
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
