{{-- Cash on Delivery's configuration: the checkout label, the order status a COD checkout
     takes, and its place among the methods. Saved from the page's save bar. --}}
<form id="pay-config-form" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
    @csrf
    <input type="hidden" name="group" value="payment">
    <input type="hidden" name="_redirect" value="{{ route('admin.payment-settings.show', 'cod') }}">

    <x-ui.settings-sheet title="Cash on Delivery" line="The rider collects the order total.">
        <x-ui.input name="settings[cod_display_name]" label="Checkout label" :placeholder="$defaultName"
            :value="$settings['payment']['cod_display_name'] ?? ''" help="Shown at checkout. Blank uses the default." />
        <x-ui.select name="settings[cod_success_status_id]" label="Order status on checkout"
            :options="$orderStatuses->pluck('name', 'id')->all()" :value="$settings['payment']['cod_success_status_id'] ?? ''" />
        <x-ui.input name="settings[cod_sort_order]" type="number" label="Sort order" min="0" mono
            :value="$settings['payment']['cod_sort_order'] ?? '0'" />
    </x-ui.settings-sheet>
</form>
