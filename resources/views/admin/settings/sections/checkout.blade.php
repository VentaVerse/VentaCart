{{-- Checkout and stock: who may check out, the two messages a shopper may leave with an order,
     and the low stock alert. --}}
@php
    $formId = 'checkout-form';
    $checkout = $settings['checkout'] ?? [];
    $stock = $settings['stock'] ?? [];
@endphp
<x-admin.settings-shell active="checkout">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    <x-ui.form :id="$formId" :action="route('admin.settings.update')" autocomplete="off">
        <input type="hidden" name="_redirect" value="{{ route('admin.settings.section', 'checkout') }}">

        <x-ui.settings-sheet title="Checkout" line="Who may check out, and with what in the cart.">
            <x-ui.switch name="groups[checkout][guest_allowed]" label="Allow guest checkout" :checked="($checkout['guest_allowed'] ?? '0') === '1'" />
            <x-ui.switch name="groups[checkout][block_out_of_stock]" label="Block checkout for out-of-stock items" :checked="($checkout['block_out_of_stock'] ?? '1') === '1'" />
            <div class="set-sheet__pad"><p class="note">A cart that went out of stock after the item was added is blocked too.</p></div>
        </x-ui.settings-sheet>

        {{-- Two messages, each for its reader. The message to the store is the order comment;
             the message to the courier is what fulfillment hands the rider when booking. A blank
             label uses the default. --}}
        <x-ui.settings-sheet title="Order messages" line="Boxes the shopper may fill in at checkout. A blank label uses the default.">
            <x-ui.switch name="groups[checkout][comment_store_enabled]" label="Message to Store" :checked="($checkout['comment_store_enabled'] ?? '1') === '1'" />
            <x-ui.input name="groups[checkout][comment_store_label]" label="Its label" :value="$checkout['comment_store_label'] ?? ''" placeholder="Message to Store"
                help="A note for whoever packs the order. Stored on the order and shown in the admin and the order emails." />
            <x-ui.switch name="groups[checkout][comment_courier_enabled]" label="Message to Courier" :checked="($checkout['comment_courier_enabled'] ?? '0') === '1'" />
            <x-ui.input name="groups[checkout][comment_courier_label]" label="Its label" :value="$checkout['comment_courier_label'] ?? ''" placeholder="Message to Courier"
                help="A note for the rider. Stored on the order; a fulfillment module passes it to the courier when booking." />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Low stock alerts" line="An email when a product's stock runs low.">
            <x-ui.switch name="groups[stock][low_stock_alert_enabled]" label="Email an alert when stock runs low" :checked="($stock['low_stock_alert_enabled'] ?? '0') === '1'" />
            <x-ui.input name="groups[stock][low_stock_threshold]" type="number" label="Stock threshold" mono min="1" max="100" :value="$stock['low_stock_threshold'] ?? 5"
                help="Alert when a product's stock drops to or below this number." />
            <x-ui.input name="groups[stock][low_stock_alert_email]" type="email" label="Send alerts to" :value="$stock['low_stock_alert_email'] ?? ''"
                :placeholder="auth()->user()->email" help="Blank sends to the admin email." />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
