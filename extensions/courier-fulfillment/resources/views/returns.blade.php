{{-- Returns: the parcels coming back, or stuck in a failed courier state. A monitoring list
     only; booking, cancelling and the tracking drawer stay on the queue. Each row is its order,
     the courier and tracking number, the shipment's status, the courier's last event and when
     the order was created. The column headings show even when nothing is coming back, with the
     empty box inside the table, and the pager is the queue's own. --}}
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
@endphp
<x-admin.page title="Returns" line="On their way back, or stuck in a failed courier state" :trail="[['Sales', route('admin.orders.index')], ['Fulfillment', route('admin.fulfillment.index')]]" :styles="['extensions/courier-fulfillment/resources/css/fulfillment.css']">
    <x-slot:actions>
        <x-ui.button :href="route('admin.fulfillment.index')">All shipments</x-ui.button>
    </x-slot:actions>

    <div class="fq-settle">
        <section class="sheet sheet--table fq-sheet" aria-label="Returns">
            <div class="fq-tablewrap">
                <table class="fq-table fq-returns">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th class="fq-col-courier">Courier</th>
                            <th class="fq-col-status">Status</th>
                            <th>Last event</th>
                            <th>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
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
                            <tr class="fq-line" data-order="{{ $order->id }}">
                                <td class="fq-ret-order">
                                    <a class="fq-rowlink mono" href="{{ route('admin.orders.show', $order) }}">#{{ $order->id }}</a>
                                </td>
                                <td class="fq-col-courier" data-label="Courier">
                                    <span class="fq-lead">{{ $orderCourier?->getName() ?? (strtoupper((string) $order->courier_provider) ?: '-') }}</span>
                                    @if ($order->courier_tracking_number)
                                        <span class="fq-quiet mono fq-block">{{ $order->courier_tracking_number }}</span>
                                    @endif
                                </td>
                                <td class="fq-col-status" data-label="Status">
                                    <span class="fq-cellstack">
                                        <x-ui.badge :state="$badgeTone($spineTone)">{{ $spineLabel }}</x-ui.badge>
                                        @if ($order->courier_status)
                                            <span class="fq-cellstack__note">{{ $humanizeStatus((string) $order->courier_status, $order->courier_provider) }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="fq-ret-event" data-label="Last event">
                                    @if ($lastEvent)
                                        <span class="fq-ret-value">{{ $humanizeStatus((string) $lastEvent['status'], $order->courier_provider) }}
                                            <span class="fq-quiet fq-block">{{ $lastAt }}</span></span>
                                    @else
                                        <span class="fq-quiet">-</span>
                                    @endif
                                </td>
                                <td class="fq-quiet fq-ret-created">{{ optional($order->created_at)->format('M d, Y g:ia') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="fq-empty">
                                        <p class="fq-empty__title">Nothing coming back</p>
                                        <p class="fq-empty__line">No orders are currently returning to you or stuck in a failed courier state.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @include('courier-fulfillment::partials.pager', ['paginator' => $orders])
    </div>
</x-admin.page>
