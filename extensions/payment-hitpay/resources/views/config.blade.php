{{-- HitPay's configuration: the checkout label, the mode, that mode's API key and salt, and the
     order status a paid checkout takes. A saved key is never sent back to the page: its field
     stays blank with a hint naming the last four, and a blank field keeps it. Saved from the
     page's save bar. --}}
@php
    $mode = $settings['payment']['hitpay_mode'] ?? 'sandbox';
    // A masked value is asterisks plus the last four; a value that no longer decrypts is fully
    // masked and gets neutral wording.
    $tailHint = function (?string $masked, string $noun) {
        if (empty($masked)) {
            return null;
        }
        $tail = ltrim($masked, '*');

        return $tail !== '' ? "The current {$noun} ends in {$tail}. Blank keeps it." : "A {$noun} is saved. Blank keeps it.";
    };
@endphp
<form id="pay-config-form" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page" x-data="{ mode: @js($mode) }">
    @csrf
    <input type="hidden" name="group" value="payment">
    <input type="hidden" name="_redirect" value="{{ route('admin.payment-settings.show', 'hitpay') }}">

    <x-ui.settings-sheet title="HitPay" line="Card and e-wallet payments through HitPay.">
        <x-ui.input name="settings[hitpay_display_name]" label="Checkout label" :placeholder="$defaultName"
            :value="$settings['payment']['hitpay_display_name'] ?? ''" help="Shown at checkout. Blank uses the default." />
        <x-ui.select name="settings[hitpay_mode]" label="Mode" :options="['sandbox' => 'Sandbox', 'production' => 'Production']" :value="$mode" x-model="mode" />
        <x-ui.select name="settings[hitpay_success_status_id]" label="Order status on success"
            :options="$orderStatuses->pluck('name', 'id')->all()" :value="$settings['payment']['hitpay_success_status_id'] ?? ''" />
    </x-ui.settings-sheet>

    @foreach (['sandbox' => 'Sandbox credentials', 'production' => 'Production credentials'] as $key => $sheetTitle)
        <div x-show="mode === '{{ $key }}'" @if ($mode !== $key) x-cloak @endif class="pay-mode">
            <x-ui.settings-sheet :title="$sheetTitle" :id="'sheet-hitpay-'.$key">
                <x-ui.input :name="'settings[hitpay_'.$key.'_api_key]'" type="password" label="API key" mono autocomplete="off"
                    :help="$tailHint($maskedKeys['hitpay_'.$key.'_api_key'] ?? null, 'key')" />
                <x-ui.input :name="'settings[hitpay_'.$key.'_salt]'" type="password" label="Salt" mono autocomplete="off"
                    :help="$tailHint($maskedKeys['hitpay_'.$key.'_salt'] ?? null, 'salt')" />
            </x-ui.settings-sheet>
        </div>
    @endforeach
</form>
