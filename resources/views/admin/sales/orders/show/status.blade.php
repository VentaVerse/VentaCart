{{-- The order's status for every reader; the change form only for an admin who may edit orders.
     Every change writes a history entry, so the button says what it does and no page Save is
     involved. The courier and tracking number ride along with the change.

     The email box starts unticked: a person changing a status by hand decides whether to write.
     Each other way of telling the customer is an extension's own tick, drawn only while that
     extension is on, and each starts from that channel's own list, only while the status is
     actually changing. Emailing never implies another channel. --}}
@php
    $statusName = $order->order_status_name;
    $currentStatus = (int) $order->order_status_id;
@endphp
<section class="sheet card" aria-labelledby="order-status-title" data-panel="status" data-order-status>
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-status-title">Status</h2>
        @if ($statusName !== null)
            <x-ui.badge :state="\App\Support\OrderStatusTone::state($statusName)" data-status-now>{{ $statusName }}</x-ui.badge>
        @else
            <span class="note" data-status-now>-</span>
        @endif
    </div>
    @if ($mayEdit)
        <form method="POST" action="{{ route('admin.orders.history.store', $order) }}" class="stack" data-status-form
              x-data="{ statusId: {{ $currentStatus }}, current: {{ $currentStatus }}, channelWants: @js($channelWantsByStatus) }">
            @csrf
            <x-ui.field for="status-order-status" label="Status" required :error="$errors->first('order_status_id') ?: null" error-id="status-order-status-error">
                <select class="select" id="status-order-status" name="order_status_id" required x-model.number="statusId">
                    @if ($order->order_status_id === null)<option value="">Choose</option>@endif
                    @foreach ($statuses as $status)
                        <option value="{{ $status->id }}" @selected($currentStatus === (int) $status->id)>{{ $status->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.select name="shipping_courier_id" label="Courier" id="status-courier" placeholder="No courier"
                :options="$couriers->pluck('name', 'id')->all()" :value="(string) $order->shipping_courier_id" />
            <x-ui.input name="tracking_number" label="Tracking number" id="status-tracking" mono autocomplete="off" maxlength="255"
                :value="$order->tracking_number" />
            <x-ui.field for="status-comment" label="Note" :error="$errors->first('comment') ?: null" error-id="status-comment-error">
                <textarea class="input textarea" id="status-comment" name="comment" rows="2">{{ old('comment') }}</textarea>
            </x-ui.field>
            <div class="checks">
                <label class="checkline">
                    <input class="check" type="checkbox" name="notify_customer" value="1">
                    <span>Email the customer</span>
                </label>
                @foreach ($notifyChannels as $vChannel)
                    <label class="checkline">
                        <input class="check" type="checkbox" name="channels[]" value="{{ $vChannel->key() }}"
                               x-bind:checked="statusId !== current && (channelWants[@js($vChannel->key())]?.[statusId] ?? false)">
                        <span>{{ $vChannel->label() }}</span>
                    </label>
                @endforeach
            </div>
            <x-ui.button variant="primary" type="submit">Update status</x-ui.button>
        </form>
    @endif
</section>
