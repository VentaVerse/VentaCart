{{-- Fulfillment settings: the queue's switch, the three order statuses the queue applies, the
     payment methods that book as COD, and the courier status poll. One form, saved from the
     header or the save bar; the poll's schedule saves with it. Disable sits in the header's
     overflow menu: disabling removes these pages, so it leaves for the extensions list. --}}
@php
    $formId = 'fulfillment-settings-form';
    $statusOptions = collect($orderStatuses)->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all();
@endphp
<x-courier-fulfillment::space title="Fulfillment Settings" active="settings" heading="Fulfillment" line="The booking queue, the order statuses it applies, and which payments book as COD.">
    <x-slot:actions>
        @if (app(\App\Services\ExtensionManager::class)->state('courier-fulfillment') === 'enabled')
            <x-ui.row-menu label="More for Fulfillment" id="fulfillment-settings-more">
                <form method="POST" action="{{ route('admin.extensions.disable', 'courier-fulfillment') }}">
                    @csrf
                    <input type="hidden" name="_redirect" value="{{ route('admin.extensions.index') }}">
                    <x-ui.menu-item icon="x" type="submit" danger
                        data-confirm="Disable Fulfillment?"
                        data-confirm-text="The queue and these settings close until it is enabled again from Extensions. Orders and bookings stay as they are."
                        data-confirm-label="Disable">Disable extension</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endif
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar><x-ui.savebar :form="$formId" /></x-slot:savebar>

    {{-- The module places no status on its own, so until a status is placed under To Handover
         and chosen below there is nowhere to move a booked order, and booking is refused. --}}
    @if (empty($handoverStatuses))
        <x-ui.banner state="warn" data-booking-refused>
            <strong>Booking is refused.</strong> No order status is placed under To Handover.
            <x-slot:action>
                <x-ui.button size="row" :href="route('admin.fulfillment.settings.placement')">Status Mapping</x-ui.button>
            </x-slot:action>
        </x-ui.banner>
    @elseif ($bookedOrderStatusId === null)
        <x-ui.banner state="warn" data-booking-refused>
            <strong>Booking is refused.</strong> No booked order status is selected.
        </x-ui.banner>
    @endif

    <x-ui.form :id="$formId" :action="route('admin.fulfillment.settings.update')" autocomplete="off">
        <x-ui.settings-sheet title="Queue" line="Turning the queue off hides Fulfillment from the main menu. Bookings made through the ERP API keep working.">
            <x-ui.switch name="settings[fulfillment_enabled]" label="Fulfillment queue active, shown in the main menu"
                :checked="($settings['fulfillment_enabled'] ?? '1') !== '0'" />
        </x-ui.settings-sheet>

        {{-- The statuses that carry an order across the queue's lines. Each is applied as if the
             status were changed on the order page, history and stock included. --}}
        <x-ui.settings-sheet title="Order statuses" line="Applied by the queue as if changed on the order page: history and stock follow.">
            <x-ui.select name="settings[cancel_order_status_id]" label="Cancel order status" placeholder="Not selected"
                :options="$statusOptions" :value="$cancelOrderStatusId"
                help="Applied by a Cancel order action in the queue. The customer is not notified." />
            <x-ui.select name="settings[booked_order_status_id]" label="Booked order status"
                :placeholder="empty($handoverStatuses) ? 'No status is placed under To Handover' : 'Not selected'"
                :options="collect($handoverStatuses)->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()" :value="$bookedOrderStatusId"
                help="Applied when a booking succeeds, moving the order from To Pack to To Handover. The customer is not notified." />
            <x-ui.select name="settings[unbooked_order_status_id]" label="Unbooked order status"
                :placeholder="empty($packStatuses) ? 'No status is placed under To Pack' : 'Not selected'"
                :options="collect($packStatuses)->mapWithKeys(fn ($name, $id) => [(string) $id => $name])->all()" :value="$unbookedOrderStatusId"
                help="The fallback when a courier booking is cancelled. The status the order held before it was booked wins whenever it is still placed under To Pack." />
        </x-ui.settings-sheet>

        {{-- The hidden marker keeps "none checked" a real answer rather than nothing sent. --}}
        <x-ui.settings-sheet title="COD payment methods" line="An order paid with a checked method books as COD, so the rider collects the order total. Everything else books as prepaid.">
            <input type="hidden" name="settings[cod_payment_methods][]" value="__none__">
            <div class="set-sheet__pad">
                <div class="fq-checks">
                    @foreach ($paymentMethodOptions as $slug => $method)
                        <x-ui.checkbox name="settings[cod_payment_methods][]" :value="$slug" :label="$method['label']" :checked="in_array($slug, $codMethods, true)" />
                    @endforeach
                </div>
            </div>
        </x-ui.settings-sheet>

        {{-- The courier status poll, set where the feature lives: the same row Settings,
             Scheduled tasks lists, never a copy. --}}
        <x-admin.scheduled-task key="courier_poll_status" title="Status updates"
            note="Fetches each booked order's latest courier status and moves it through Status Mapping. Runs on the store's schedule:run heartbeat." />
    </x-ui.form>
</x-courier-fulfillment::space>
