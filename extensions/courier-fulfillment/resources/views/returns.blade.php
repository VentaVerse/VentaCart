{{-- Returns: the parcels coming back, or stuck in a failed courier state. A monitoring list
     only; booking, cancelling and the tracking drawer stay on the queue. Each row is its order,
     the courier and tracking number, the shipment's status, the courier's last event and when
     the order was placed. --}}
@php
    // The same cached status labels the queue reads, never a live call.
    $statusLabelsByProvider = [];
    $humanizeStatus = function (string $status, ?string $provider) use (&$statusLabelsByProvider) {
        if ($provider === null) {
            return ucwords(str_replace('_', ' ', $status));
        }
        if (! array_key_exists($provider, $statusLabelsByProvider)) {
            $raw = \App\Models\Setting::where('group', 'courier')->where('key', $provider.'_status_labels')->value('value');
            $decoded = $raw ? (json_decode($raw, true) ?: []) : [];
            $labels = is_array($decoded) ? $decoded : [];
            // A courier with a fixed vocabulary reads right before anyone presses Refresh; the
            // cached labels still win for any code they cover.
            $courierInstance = \Extensions\CourierFulfillment\CourierManager::get($provider);
            if ($courierInstance && method_exists($courierInstance, 'statusLabels')) {
                $labels += $courierInstance->statusLabels();
            }
            $statusLabelsByProvider[$provider] = $labels;
        }

        return $statusLabelsByProvider[$provider][$status] ?? ucwords(str_replace('_', ' ', $status));
    };
    $badgeTone = fn (string $tone) => [
        'neutral' => 'neutral', 'success' => 'good', 'warning' => 'warn',
        'danger' => 'bad', 'info' => 'info',
    ][$tone] ?? 'neutral';
    $total = $orders->total();
    $line = match ($total) { 0 => null, 1 => '1 parcel coming back or failed.', default => number_format($total).' parcels coming back or failed.' };
@endphp
<x-admin.page title="Returns" :line="$line" :trail="[['Fulfillment', route('admin.fulfillment.index')]]" :styles="['extensions/courier-fulfillment/resources/css/fulfillment.css']">
    @if ($total === 0)
        <section class="sheet" aria-label="Returns">
            <x-ui.empty icon="truck" title="Nothing coming back" line="No parcel is on its way back to you or stuck in a failed courier state." />
        </section>
    @else
        <x-ui.table caption="Returns" class="fq-returns">
            <x-slot:head>
                <tr>
                    <th>Order</th>
                    <th>Courier</th>
                    <th>Status</th>
                    <th class="hide-phone">Last event</th>
                    <th class="hide-phone">Placed</th>
                </tr>
            </x-slot:head>
            @foreach ($orders as $order)
                @php
                    $orderCourier = $order->courier_provider ? \Extensions\CourierFulfillment\CourierManager::get($order->courier_provider) : null;
                    // The queue's own words for the phase, so a shipment never reads two ways.
                    $spinePhase = \Extensions\CourierFulfillment\FulfillmentService::phaseFor($order);
                    $spineTone = \Extensions\CourierFulfillment\Support\PhaseTone::toneFor($spinePhase);
                    $spineLabel = \Extensions\CourierFulfillment\Support\PhaseTone::labelFor($spinePhase);
                    // The newest event the courier reported, checked as the drawer checks it.
                    $meta = $order->courier_meta ? (json_decode($order->courier_meta, true) ?: []) : [];
                    $lastEvent = null;
                    foreach (is_array($meta['timeline'] ?? null) ? $meta['timeline'] : [] as $event) {
                        if (! is_array($event) || ! isset($event['status'], $event['at']) || ! is_int($event['at'])) {
                            continue;
                        }
                        if ($lastEvent === null || $event['at'] > $lastEvent['at']) {
                            $lastEvent = $event;
                        }
                    }
                    $lastAt = $lastEvent ? \Carbon\Carbon::createFromTimestamp($lastEvent['at'])->timezone(config('app.timezone'))->format('M j, Y g:ia') : null;
                @endphp
                <tr data-order="{{ $order->id }}">
                    <td>
                        <a class="rowlink mono" href="{{ route('admin.orders.show', $order) }}">#{{ $order->id }}</a>
                        <span class="rowsub mono phone-only">{{ optional($order->created_at)->format('M d, Y') }}</span>
                    </td>
                    <td>
                        <span class="fq-courier">{{ $orderCourier?->getName() ?? (strtoupper((string) $order->courier_provider) ?: '-') }}</span>
                        @if ($order->courier_tracking_number)
                            <span class="rowsub mono">{{ $order->courier_tracking_number }}</span>
                        @endif
                    </td>
                    <td>
                        <x-ui.badge :state="$badgeTone($spineTone)">{{ $spineLabel }}</x-ui.badge>
                        @if ($order->courier_status)
                            <span class="rowsub">{{ $humanizeStatus((string) $order->courier_status, $order->courier_provider) }}</span>
                        @endif
                    </td>
                    <td class="hide-phone">
                        @if ($lastEvent)
                            {{ $humanizeStatus((string) $lastEvent['status'], $order->courier_provider) }}
                            <span class="rowsub mono">{{ $lastAt }}</span>
                        @else
                            <span class="rowsub">None yet</span>
                        @endif
                    </td>
                    <td class="hide-phone"><span class="mono">{{ optional($order->created_at)->format('M d, Y g:ia') }}</span></td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$orders" :default="25" param="per_page" :choices="[50, 100]" />
    @endif
</x-admin.page>
