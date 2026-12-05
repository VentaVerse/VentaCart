{{-- The fulfillment queue: the row of status tabs (eight placements, Returns at the far end),
     To Ship's own row of two steps under it (To Pack and To Handover), the search bar below the
     tabs, then one band per order (customer, order number, when it was placed, the store
     message) above one row per item, with the total, courier, status and the order's actions
     beside the items, and the pager. An order's actions come from the tab its own order status
     is placed under, so the All view shows each order with the actions of the tab it really
     belongs to. The drawer shows a booked parcel's tracking; the booking modal is the
     courier-first two-step booking. Every action that changes an order asks first through the
     kit's confirm. --}}
@php
    $queueUrl = route('admin.fulfillment.index');
    $styles = ['extensions/courier-fulfillment/resources/css/fulfillment.css'];
@endphp
@if ($paused)
    {{-- Paused on the settings page: an explanatory page, never a redirect. Bookings made
         through the ERP endpoint are a separate path and keep working. --}}
    <x-admin.page title="Fulfillment" :styles="$styles">
        <x-slot:actions>
            <x-ui.button :href="route('admin.fulfillment.settings')">Fulfillment settings</x-ui.button>
        </x-slot:actions>
        <section class="sheet" aria-label="Fulfillment">
            <x-ui.empty icon="truck" title="Fulfillment is paused" line="The booking queue is turned off, so Fulfillment is hidden from the main menu and this page lists nothing. Orders booked through the ERP integration are unaffected. Switch it back on in Fulfillment settings.">
                @if ($canConfigureCouriers)
                    <x-ui.button :href="route('admin.fulfillment.settings')">Go to Fulfillment settings</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    </x-admin.page>
@else
@php
    // Status labels a courier has given us, read from the cache the settings page's Refresh
    // fills, never a live call. Kept per courier, since one page of orders can span couriers.
    $statusLabelsByProvider = [];
    $humanizeStatus = function (string $status, ?string $provider) use (&$statusLabelsByProvider) {
        // The two states an asynchronous booking passes through are ours, not a courier's.
        if ($status === 'creating') {
            return 'Creating…';
        }
        if ($status === 'creation_failed') {
            return 'Booking failed';
        }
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

    // The queue's tone words (Support\PhaseTone) as the kit's badge states.
    $badgeTone = fn (string $tone) => [
        'neutral' => 'neutral', 'success' => 'good', 'warning' => 'warn',
        'danger' => 'bad', 'info' => 'info',
    ][$tone] ?? 'neutral';

    // The status tabs. Each is a group order statuses are placed into on the Status placement
    // page; All is a view over every order, and To Ship is a heading whose count is its two
    // steps added together. Returns is a page of its own, linked at the end of the tab row.
    $phaseTabs = [
        'all' => 'All',
        'unpaid' => 'Unpaid',
        'to_ship' => 'To Ship',
        'shipping' => 'Shipping',
        'failed' => 'Failed',
        'lost_damaged' => 'Lost & Damaged',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];
    $subTabs = [
        'to_pack' => 'To Pack',
        'to_handover' => 'To Handover',
    ];
    $tabUrl = fn (string $key, ?string $subKey = null) => route('admin.fulfillment.index', array_filter([
        'filter' => $key,
        'sub' => $key === 'to_ship' ? ($subKey ?? 'to_pack') : null,
        'q' => request('q'),
        'per_page' => request('per_page'),
    ], fn ($v) => $v !== null && $v !== ''));
    $searching = filled(request('q'));
    $clearSearchUrl = route('admin.fulfillment.index', array_filter([
        'filter' => $filter,
        'sub' => $filter === 'to_ship' ? $sub : null,
        'per_page' => request('per_page'),
    ], fn ($v) => $v !== null && $v !== ''));

    // The couriers the booking modal asks about coverage when it opens: configured ones only.
    $checkedCourierNames = [];
    foreach ($courierOptions ?? [] as $courierOption) {
        if (! empty($courierOption['configured'])) {
            $checkedCourierNames[] = $courierOption['name'];
        }
    }

    // Couriers with artwork of their own in fulfillment.css; any other takes the drawn mark.
    $markFor = fn (string $courierKey) => in_array($courierKey, ['quadx', 'spx'], true) ? $courierKey : null;

    $canShip = ! empty($courierOptions) || ! empty($manualCouriers);
    $media = app(\App\Support\Media\MediaCache::class);
    $rows = [];

    foreach ($orders as $order) {
        $meta = $order->courier_meta ? (json_decode($order->courier_meta, true) ?: []) : [];
        $orderCourier = $order->courier_provider ? \Extensions\CourierFulfillment\CourierManager::get($order->courier_provider) : null;

        // Phase and cancelability come from this row's own courier, never another row's: a
        // mixed-courier queue must not apply one courier's rules to another's order.
        $creating = (string) $order->courier_status === 'creating';
        $creationFailed = (string) $order->courier_status === 'creation_failed';
        $phase = ($order->courier_tracking_number || $creating || $creationFailed)
            ? ($orderCourier?->statusPhase($order->courier_status) ?? ['step' => 0, 'failed' => false])
            : ['step' => 0, 'failed' => false];

        // Courier data at all: an order that was never booked has no courier state to report,
        // so it shows its order status instead of a courier badge it never earned.
        $hasCourierData = (bool) ($order->courier_tracking_number || $order->courier_provider);

        // A parcel sent by a courier we do not integrate with. Not courier data in the sense
        // above: no provider, no courier status and no waybill, so the row keeps reporting its
        // order status, which is the only thing moving it.
        $manuallyShipped = \Extensions\CourierFulfillment\FulfillmentService::isManuallyShipped($order);
        // The order's own snapshot first, so a renamed or deleted courier never rewrites it.
        $manualCourierName = $manuallyShipped
            ? ($order->shipping_courier_name ?: ($order->shippingCourier?->name ?: 'Courier'))
            : null;
        $manualTrackingUrl = $manuallyShipped ? $order->tracking_link : null;

        // The shipment's phase and tone, shared by every courier (Support\PhaseTone).
        $spinePhase = \Extensions\CourierFulfillment\FulfillmentService::phaseFor($order);
        $spineTone = \Extensions\CourierFulfillment\Support\PhaseTone::toneFor($spinePhase);
        $spineLabel = \Extensions\CourierFulfillment\Support\PhaseTone::labelFor($spinePhase);

        $trackingUrl = null;
        if ($orderCourier) {
            foreach ($orderCourier->trackingLinks($order) as $link) {
                if (! empty($link['url'])) {
                    $trackingUrl = $link['url'];
                    break;
                }
            }
        }

        $estimatedDelivery = $meta['booked_response']['estimated_delivery_date'] ?? null;
        // Two figures never shown as one: the fee quoted at booking, and the fee the courier
        // charged, refreshed on every status poll.
        $estimatedFeeRaw = $meta['estimated_shipping_fee'] ?? null;
        $actualFeeRaw = $meta['actual_fee']['actual_shipping_fee'] ?? null;
        $creationError = $creationFailed ? ($meta['creation_error'] ?? null) : null;
        // A cancelled booking keeps its tracking number but can be booked again.
        $activelyBooked = \Extensions\CourierFulfillment\FulfillmentService::isActivelyBooked($order);
        $rebookable = (bool) $order->courier_tracking_number && ! $activelyBooked;
        // A fresh booking (no courier status yet) can always be cancelled; otherwise its status
        // must be one the courier still lets go of. A courier that is no longer registered
        // leaves the row uncancelable rather than erroring.
        $cancelable = $activelyBooked && $orderCourier
            && (! $order->courier_status || in_array($order->courier_status, $orderCourier->cancelableStatuses(), true));
        // A courier with no cancel endpoint: cancelling only resets the booking here.
        $localCancelNotice = $orderCourier instanceof \Extensions\CourierFulfillment\Contracts\CancelsLocallyOnly
            ? $orderCourier->localCancelNotice()
            : null;

        // The row's actions. The order actions follow the tab the row's order status is placed
        // under (Book: To Pack; Cancel order: Unpaid and To Pack; Cancel booking: To Handover).
        // The courier actions follow the row's courier data wherever it sits (Tracking: any
        // courier data; Print waybill: a live booking). Nothing renders that the server would
        // refuse.
        $rowBucket = \Extensions\CourierFulfillment\FulfillmentService::tabBucket($order);
        $canBook = \Extensions\CourierFulfillment\FulfillmentService::bookingBlockedReason($order) === null
            && ! $activelyBooked
            && ! $creating
            && ! $manuallyShipped
            && $canShip;
        // Clear shipment undoes a recorded manual shipment while the order is in either To Ship
        // step; past those, the order page's tracking fields are where it is corrected.
        $offersClearManual = $manuallyShipped && in_array($rowBucket, [
            \Extensions\CourierFulfillment\FulfillmentService::UNBOOKED_PLACEMENT,
            \Extensions\CourierFulfillment\FulfillmentService::BOOKED_PLACEMENT,
        ], true);
        $offersCancelOrder = in_array($rowBucket, ['unpaid', 'to_pack'], true) && ! $activelyBooked && ! $creating;
        $offersDrawer = $hasCourierData;
        // A cancelled booking has no printable waybill, and the couriers refuse it.
        $offersWaybill = $activelyBooked;
        $offersCancelBooking = $rowBucket === 'to_handover' && $cancelable;

        $timeline = [];
        foreach (is_array($meta['timeline'] ?? null) ? $meta['timeline'] : [] as $event) {
            if (! is_array($event) || ! isset($event['status'], $event['at']) || ! is_int($event['at'])) {
                continue;
            }
            $timeline[] = [
                'label' => $humanizeStatus((string) $event['status'], $order->courier_provider),
                'at' => \Carbon\Carbon::createFromTimestamp($event['at'])->timezone(config('app.timezone'))->format('M j, Y g:ia'),
                // The courier's own words for the event, where it gives them.
                'detail' => (isset($event['detail']) && is_string($event['detail']) && $event['detail'] !== '') ? $event['detail'] : null,
            ];
        }

        // The buyer's payment comes from the order, never from a choice, so a COD order is
        // never shipped as prepaid.
        $isCod = \Extensions\CourierFulfillment\FulfillmentService::isCodOrder($order);
        $customerName = trim(($order->shipping_first_name ?? '').' '.($order->shipping_last_name ?? '')) ?: '-';
        $customerUrl = isset($linkableCustomers[$order->customer_id]) ? route('admin.customers.edit', $order->customer_id) : null;

        $rowData = [
            'id' => $order->id,
            'date' => optional($order->created_at)->format('M d, Y g:ia'),
            'customerName' => $customerName,
            'customerUrl' => $customerUrl,
            'address' => trim(collect([$order->shipping_address_1, $order->shipping_city, $order->shipping_state])->filter()->implode(', ')) ?: '-',
            // Where a courier is asked about, in the customer's own words, named in the booking
            // modal's waiting line and in its refusals.
            'destination' => trim(collect([$order->shipping_barangay, $order->shipping_city, $order->shipping_state])->filter()->implode(', ')) ?: 'this address',
            'postcode' => $order->shipping_postcode,
            'statusName' => $order->status?->name ?? 'Missing',
            // The store note is packing context; the courier note is what a booking hands the rider.
            'storeNote' => $order->comment,
            'courierNote' => $order->courier_comment,
            'itemsCount' => $order->products_count ?? 0,
            'activelyBooked' => $activelyBooked,
            'rebookable' => $rebookable,
            'cancelable' => $cancelable,
            // The drawer offers exactly what the row offers, from the same flags.
            'canBook' => $canBook,
            'canPrintWaybill' => $offersWaybill,
            'canCancelBooking' => $offersCancelBooking,
            'trackingNumber' => $order->courier_tracking_number,
            'provider' => strtoupper((string) $order->courier_provider),
            'courierStatus' => $order->courier_status,
            'courierStatusLabel' => $order->courier_status ? $humanizeStatus((string) $order->courier_status, $order->courier_provider) : null,
            'trackingUrl' => $trackingUrl,
            'estimatedDelivery' => $estimatedDelivery,
            'creating' => $creating,
            'creationFailed' => $creationFailed,
            'creationError' => $creationError,
            'estimatedFee' => is_numeric($estimatedFeeRaw) ? ('₱'.number_format((float) $estimatedFeeRaw, 2)) : null,
            'actualFee' => is_numeric($actualFeeRaw) ? ('₱'.number_format((float) $actualFeeRaw, 2)) : null,
            'phaseStep' => $phase['step'],
            'phaseFailed' => $phase['failed'],
            'phase' => $spinePhase,
            'phaseTone' => $spineTone,
            'phaseLabel' => $spineLabel,
            'timeline' => $timeline,
            'buyerPaymentLabel' => $isCod ? 'COD: rider collects ₱'.number_format($order->total, 2) : 'Prepaid, no collection',
            // For a courier that insures every COD parcel at the order total.
            'isCod' => $isCod,
            'total' => (float) $order->total,
            // The booking form's weight, from the products' own weights; null asks instead.
            'weightKg' => \Extensions\CourierFulfillment\Support\OrderWeight::kg($order),
            'localCancelNotice' => $localCancelNotice,
            // Where this parcel left from, kept on the booking so it stays true after the
            // address is renamed or deleted.
            'shipsFrom' => isset($meta['pickup_address']['label'])
                ? trim($meta['pickup_address']['label'].' - '.($meta['pickup_address']['summary'] ?? ''), ' -')
                : null,
        ];

        $rows[] = compact(
            'order', 'orderCourier', 'creating', 'creationFailed', 'creationError', 'hasCourierData',
            'manuallyShipped', 'manualCourierName', 'manualTrackingUrl', 'spineTone', 'spineLabel',
            'trackingUrl', 'isCod', 'customerName', 'customerUrl', 'localCancelNotice', 'canBook',
            'offersClearManual', 'offersCancelOrder', 'offersDrawer', 'offersWaybill',
            'offersCancelBooking', 'rowData'
        );
    }

    $total = $orders->total();
@endphp
<x-admin.page title="Fulfillment" :styles="$styles">
    <x-slot:actions>
        <x-ui.button :href="route('admin.fulfillment.settings')">Fulfillment settings</x-ui.button>
        <form method="POST" action="{{ route('admin.fulfillment.poll') }}">
            @csrf
            <x-ui.button type="submit" variant="primary">Refresh from couriers</x-ui.button>
        </form>
    </x-slot:actions>

    @if (session('label_url') || (is_string(session('error')) && session('error') !== '') || empty($couriers))
        <x-slot:banners>
            @if (session('label_url'))
                {{-- A booking that came back with its tracking number opens the waybill in a new
                     tab. A popup blocker can swallow that, so the banner also carries a real
                     link. --}}
                <x-ui.banner state="good" data-label-opened>
                    <span hidden x-data x-init="window.open(@js(session('label_url')), '_blank')"></span>
                    <strong>Booked.</strong> The waybill should have opened in a new tab.
                    <x-slot:action>
                        <x-ui.button size="row" :href="session('label_url')" target="_blank" rel="noopener">Open waybill</x-ui.button>
                    </x-slot:action>
                </x-ui.banner>
            @endif
            @if (is_string(session('error')) && session('error') !== '')
                <x-ui.banner state="bad" data-refusal><strong>{{ session('error') }}</strong></x-ui.banner>
            @endif
            @if (empty($couriers))
                <x-ui.banner state="warn" data-no-courier>
                    <strong>No courier is enabled yet.</strong>
                    <x-slot:action>
                        <x-ui.button size="row" :href="route('admin.fulfillment.settings')">Configure a courier</x-ui.button>
                    </x-slot:action>
                </x-ui.banner>
            @endif
        </x-slot:banners>
    @endif

    <div x-data="fulfillment()">
        {{-- The eight tabs, each with its count, wrapping onto more lines on a narrow screen.
             Returns is a page of its own at the far end, not a ninth tab. To Ship always opens on
             To Pack; the row under it moves to To Handover. --}}
        <nav class="fq-tabs" aria-label="Fulfillment status">
            @foreach ($phaseTabs as $key => $label)
                <a class="fq-tab" href="{{ $tabUrl($key) }}" @if ($filter === $key) aria-current="page" @endif data-tab="{{ $key }}">{{ $label }}<span class="fq-tab__count" data-count-for="{{ $key }}">{{ number_format((int) ($phaseCounts[$key] ?? 0)) }}</span></a>
            @endforeach
            @if (Route::has('admin.fulfillment.returns'))
                <a class="fq-tabs__aside" href="{{ route('admin.fulfillment.returns') }}">Returns<x-ui.icon name="chevron-right" /></a>
            @endif
        </nav>

        {{-- To Ship's two steps, nested under it and quieter than the row above: shown only
             while To Ship is chosen. --}}
        @if ($filter === 'to_ship')
            <nav class="fq-tabs fq-tabs--sub" aria-label="To Ship step">
                @foreach ($subTabs as $key => $label)
                    <a class="fq-tab" href="{{ $tabUrl('to_ship', $key) }}" @if ($sub === $key) aria-current="page" @endif data-tab="{{ $key }}">{{ $label }}<span class="fq-tab__count" data-count-for="{{ $key }}">{{ number_format((int) ($phaseCounts[$key] ?? 0)) }}</span></a>
                @endforeach
            </nav>
        @endif

        <div @class(['fq-settle', 'fq-settle--sub' => $filter === 'to_ship'])>
            {{-- The parcels waiting per courier, counted before each pickup arrives. --}}
            @if ($filter === 'to_ship' && $sub === 'to_handover' && ! empty($handoverByCourier))
                <p class="fq-tally" data-handover-tally>
                    <span class="fq-tally__label">Parcels waiting for handover</span>
                    @foreach ($handoverByCourier as $courierName => $count)
                        <span class="fq-tally__item"><span class="fq-tally__count">{{ number_format($count) }}</span> {{ $courierName }}</span>
                    @endforeach
                </p>
            @endif

            <form method="GET" action="{{ $queueUrl }}" class="fq-filterbar" role="search" aria-label="Fulfillment">
                <input type="hidden" name="filter" value="{{ $filter }}">
                @if ($filter === 'to_ship')
                    <input type="hidden" name="sub" value="{{ $sub }}">
                @endif
                <input class="input fq-filterbar__grow" type="search" name="q" value="{{ request('q') }}" placeholder="Order #, tracking, customer…" aria-label="Search orders" maxlength="200">
                <select class="select fq-filterbar__size" name="per_page" aria-label="Orders per page" @change="$el.form.requestSubmit()">
                    @foreach ([10, 25, 50] as $size)
                        <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }} per page</option>
                    @endforeach
                </select>
                <x-ui.button type="submit">Search</x-ui.button>
                @if ($searching)
                    <a class="link" href="{{ $clearSearchUrl }}">Reset</a>
                @endif
            </form>

            {{-- One band per order (the customer, the order number and when it was placed, then
                 the store message) above one row per item; the total, courier, status and actions
                 sit beside the items. A packer checks the picture against the parcel, so the rows
                 are dense with what identifies each item. --}}
            <section class="sheet sheet--table fq-sheet" aria-label="Orders">
                <div class="fq-tablewrap">
                    <table class="fq-table">
                        <thead>
                            <tr>
                                <th class="fq-col-product">Products</th>
                                <th class="fq-num">Qty</th>
                                <th class="fq-num">Total</th>
                                <th class="fq-col-courier">Courier</th>
                                <th class="fq-col-status">Status</th>
                                <th class="fq-col-act"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        @forelse ($rows as $row)
                            @php
                                $order = $row['order'];
                                $id = (int) $order->id;
                                $items = $order->products;
                                $span = max(1, $items->count());
                                $itemCount = (int) ($order->products_count ?? 0);
                                $rowJs = \Illuminate\Support\Js::from($row['rowData']);
                            @endphp
                            <tbody class="fq-order" data-order="{{ $id }}">
                                <tr class="fq-tier">
                                    <td colspan="6">
                                        <div class="fq-tierrow">
                                            <span class="fq-tierrow__side">
                                                <span class="fq-tierlabel">Customer</span>
                                                @if ($row['customerUrl'])
                                                    <a class="fq-rowlink" href="{{ $row['customerUrl'] }}">{{ $row['customerName'] }}</a>
                                                @else
                                                    <span>{{ $row['customerName'] }}</span>
                                                @endif
                                                <span class="fq-tierlabel">Order</span>
                                                <a class="fq-rowlink mono" href="{{ route('admin.orders.show', $order) }}">#{{ $id }}</a>
                                                <span class="fq-quiet">({{ $itemCount }} {{ $itemCount === 1 ? 'item' : 'items' }})</span>
                                            </span>
                                            <span class="fq-tierrow__side">
                                                <span class="fq-tierlabel">Created</span>
                                                <span class="mono">{{ optional($order->created_at)->format('M d, Y g:ia') }}</span>
                                            </span>
                                            {{-- The customer's own words on the row, where a packer reads them
                                                 before the parcel is sealed. One line; the drawer holds the rest. --}}
                                            @if (trim((string) $order->comment) !== '')
                                                <span class="fq-tierrow__note" title="{{ $order->comment }}" data-store-message>
                                                    <span class="fq-tierlabel fq-tierlabel--note">Message to Store</span>
                                                    <span class="fq-tierrow__notetext">{{ $order->comment }}</span>
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                @foreach ($items->isEmpty() ? [null] : $items as $item)
                                    <tr class="fq-line">
                                        <td class="fq-col-product">
                                            @if ($item === null)
                                                <span class="fq-quiet">No items recorded</span>
                                            @else
                                                @php
                                                    $itemImage = $item->image ?? $item->product?->image;
                                                    $itemName = $item->name ?: 'Unnamed product';
                                                    // The line's SKU is already the Variation's own when one was picked.
                                                    $itemSku = trim((string) $item->sku);
                                                    $itemVariant = trim((string) $item->variant_label);
                                                    $itemThumb = $itemImage ? $media->url($itemImage, 'thumb', true) : null;
                                                    // The zoom's larger copy: the library's preview size when it has
                                                    // made one, else the original. Looked up, never made here, so a
                                                    // page of rows does not wait on copies nobody may open.
                                                    $itemZoom = $itemThumb ? ($media->existing($itemImage, 'preview') ?? \App\Support\Media\MediaUrl::for($itemImage)) : null;
                                                @endphp
                                                <span class="fq-item">
                                                    @if ($itemThumb)
                                                        <button type="button" class="thumb-zoom fq-pic" aria-label="Show a larger picture of {{ $itemName }}" data-zoom-name="{{ $itemName }}"@if ($itemZoom && $itemZoom !== $itemThumb) data-zoom-src="{{ $itemZoom }}"@endif><img src="{{ $itemThumb }}" alt="" class="fq-thumb" loading="lazy" decoding="async" width="56" height="56"></button>
                                                    @else
                                                        <span class="fq-thumb fq-thumb--blank"><x-ui.icon name="box" /></span>
                                                    @endif
                                                    <span class="fq-item__text">
                                                        {{ $itemName }}
                                                        {{-- The identifier, then the Variation, each named rather than left
                                                             to be told apart by its typeface. The rule between them shows
                                                             only when there are two facts to separate. --}}
                                                        @if ($itemSku !== '' || $itemVariant !== '')
                                                            <span class="fq-item__meta">
                                                                @if ($itemSku !== '')
                                                                    <span class="fq-metafact"><span class="fq-metakey">SKU:</span> <span class="mono fq-quiet">{{ $itemSku }}</span></span>
                                                                @endif
                                                                @if ($itemSku !== '' && $itemVariant !== '')
                                                                    <span class="fq-metasep" aria-hidden="true">|</span>
                                                                @endif
                                                                @if ($itemVariant !== '')
                                                                    <span class="fq-metafact"><span class="fq-metakey">Variant:</span> <span class="fq-variant">{{ $itemVariant }}</span></span>
                                                                @endif
                                                            </span>
                                                        @endif
                                                    </span>
                                                </span>
                                            @endif
                                        </td>
                                        <td class="fq-num mono fq-col-qty">
                                            @if ($item === null)
                                                <span class="fq-quiet">-</span>
                                            @else
                                                &times;{{ max(1, (int) $item->quantity) }}
                                            @endif
                                        </td>
                                        @if ($loop->first)
                                            <td class="fq-num fq-col-total fq-span" rowspan="{{ $span }}" data-label="Total">
                                                <span class="mono">{{ store_money($order->total) }}</span>
                                                <span class="fq-quiet fq-block">{{ $row['isCod'] ? 'COD' : ucwords(str_replace('_', ' ', (string) $order->payment_method)) }}</span>
                                            </td>
                                            <td class="fq-col-courier fq-span" rowspan="{{ $span }}" data-label="Courier">
                                                @if ($order->courier_tracking_number)
                                                    <span class="fq-lead">{{ $row['orderCourier']?->getName() ?? strtoupper((string) $order->courier_provider) }}</span>
                                                    @if ($row['trackingUrl'])
                                                        <a class="link mono" href="{{ $row['trackingUrl'] }}" target="_blank" rel="noopener">{{ $order->courier_tracking_number }}</a>
                                                    @else
                                                        <span class="fq-quiet mono">{{ $order->courier_tracking_number }}</span>
                                                    @endif
                                                @elseif ($row['manuallyShipped'])
                                                    {{-- A parcel arranged by hand: the courier named as plainly as an
                                                         integrated one, marked Manual so nobody looks for a waybill.
                                                         The tracking number is optional here. --}}
                                                    <span class="fq-lead">{{ $row['manualCourierName'] }}</span>
                                                    <span class="fq-factchip" data-manual-chip>Manual</span>
                                                    @if ($order->tracking_number)
                                                        @if ($row['manualTrackingUrl'])
                                                            <a class="link mono fq-block" href="{{ $row['manualTrackingUrl'] }}" target="_blank" rel="noopener">{{ $order->tracking_number }}</a>
                                                        @else
                                                            <span class="fq-quiet mono fq-block">{{ $order->tracking_number }}</span>
                                                        @endif
                                                    @endif
                                                @else
                                                    <span class="fq-quiet">-</span>
                                                @endif
                                            </td>
                                            <td class="fq-col-status fq-span" rowspan="{{ $span }}" data-label="Status">
                                                <span class="fq-cellstack">
                                                    @if ($row['hasCourierData'])
                                                        {{-- A booked order reports its shipment's phase. --}}
                                                        <x-ui.badge :state="$badgeTone($row['spineTone'])">{{ $row['spineLabel'] }}</x-ui.badge>
                                                    @else
                                                        {{-- Never booked: the order status is the honest answer. --}}
                                                        <x-ui.badge state="neutral">{{ $order->status?->name ?? 'Missing' }}</x-ui.badge>
                                                    @endif
                                                    @if ($order->courier_status)
                                                        <span class="fq-cellstack__note">{{ $humanizeStatus((string) $order->courier_status, $order->courier_provider) }}</span>
                                                    @endif
                                                    @if ($row['creationError'])
                                                        <span class="fq-cellstack__error" title="{{ $row['creationError'] }}">{{ \Illuminate\Support\Str::limit($row['creationError'], 90) }}</span>
                                                    @endif
                                                </span>
                                            </td>
                                            <td class="fq-col-act fq-span" rowspan="{{ $span }}">
                                                {{-- Every action the row offers, stacked: the order actions from the
                                                     tab its status is placed under, the courier actions from its
                                                     courier data. Each one that changes the order asks first. --}}
                                                <div class="fq-actstack">
                                                    @if ($row['canBook'])
                                                        <button type="button" class="btn btn--primary btn--row" data-row-main="book" @click="openBooking({{ $rowJs }})">Book</button>
                                                    @endif
                                                    @if ($row['offersWaybill'])
                                                        <a href="{{ route('admin.fulfillment.label', $order) }}" class="btn btn--secondary btn--row" data-waybill="{{ $id }}" target="_blank" rel="noopener">Print waybill</a>
                                                    @endif
                                                    @if ($row['offersDrawer'])
                                                        @php
                                                            // A booking still on its way says so, a failed one opens on its
                                                            // error, anything with a tracking number opens on its history.
                                                            $drawerLabel = $row['creating'] ? 'Creating…' : (($row['creationFailed'] && ! $order->courier_tracking_number) ? 'Details' : 'Tracking');
                                                        @endphp
                                                        <button type="button" class="btn btn--secondary btn--row" @click="openDrawer({{ $rowJs }})">{{ $drawerLabel }}</button>
                                                    @endif
                                                    @if ($row['offersCancelBooking'])
                                                        <form method="POST" action="{{ route('admin.fulfillment.cancel', $order) }}">
                                                            @csrf
                                                            <button type="submit" class="btn btn--danger btn--row" data-action="cancel-fulfillment-{{ $id }}"
                                                                data-confirm="Cancel the booking for order #{{ $id }}?"
                                                                data-confirm-text="{{ $row['localCancelNotice']
                                                                    ? 'This cancels the booking in this store only. '.$row['localCancelNotice'].' The tracking number stays used, and the order returns to To Pack for rebooking.'
                                                                    : 'This cancels the courier booking. The order returns to To Pack for rebooking.' }}"
                                                                data-confirm-label="Cancel booking">Cancel booking</button>
                                                        </form>
                                                    @endif
                                                    @if ($row['offersCancelOrder'])
                                                        <form method="POST" action="{{ route('admin.fulfillment.cancel-order', $order) }}">
                                                            @csrf
                                                            <button type="submit" class="btn btn--danger btn--row" data-action="cancel-order-{{ $id }}"
                                                                data-confirm="Cancel order #{{ $id }}?"
                                                                data-confirm-text="This sets the order status to your cancel status, returning any reserved stock, and moves it to the Cancelled tab. No courier is contacted."
                                                                data-confirm-label="Cancel order">Cancel order</button>
                                                        </form>
                                                    @endif
                                                    @if ($row['offersClearManual'])
                                                        <form method="POST" action="{{ route('admin.fulfillment.clear-manual', $order) }}">
                                                            @csrf
                                                            <button type="submit" class="btn btn--danger btn--row" data-action="clear-manual-{{ $id }}"
                                                                data-confirm="Clear the recorded shipment for order #{{ $id }}?"
                                                                data-confirm-text="This forgets the courier, tracking number and tracking link, and returns the order to To Pack. No courier is contacted."
                                                                data-confirm-label="Clear shipment">Clear shipment</button>
                                                        </form>
                                                    @endif
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        @empty
                            <tbody>
                                <tr>
                                    <td colspan="6">
                                        <div class="fq-empty">
                                            <p class="fq-empty__title">No orders in this view</p>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        @endforelse
                    </table>
                </div>
            </section>

            {{-- The range shown, the pages around this one with both ends always reachable, then
                 Previous and Next. Each address is echoed once, the one escape a browser undoes. --}}
            @if ($total > 0)
                @php
                    $lastPage = $orders->lastPage();
                    $thisPage = $orders->currentPage();
                    $pageWindow = collect(range(max(1, $thisPage - 1), min($lastPage, $thisPage + 1)))
                        ->prepend(1)->push($lastPage)->unique()->sort()->values();
                    $previousPage = 0;
                @endphp
                <nav class="fq-pager" aria-label="Pages">
                    <span class="mono">{{ number_format($orders->firstItem() ?? 0) }} to {{ number_format($orders->lastItem() ?? 0) }} of {{ number_format($total) }}</span>
                    <span class="fq-pager__steps">
                        @if ($lastPage > 1)
                            <span class="fq-pager__pages">
                                @foreach ($pageWindow as $pageNumber)
                                    @if ($previousPage && $pageNumber > $previousPage + 1)
                                        <span class="fq-pager__gap" aria-hidden="true">&hellip;</span>
                                    @endif
                                    @if ($pageNumber === $thisPage)
                                        <span class="fq-pager__n is-on" aria-current="page">{{ $pageNumber }}</span>
                                    @else
                                        <a href="{{ $orders->url($pageNumber) }}" class="fq-pager__n" aria-label="Page {{ $pageNumber }}">{{ $pageNumber }}</a>
                                    @endif
                                    @php $previousPage = $pageNumber; @endphp
                                @endforeach
                            </span>
                        @endif
                        @if ($orders->previousPageUrl())
                            <a href="{{ $orders->previousPageUrl() }}" class="btn btn--secondary btn--row" rel="prev">Previous</a>
                        @else
                            <span class="btn btn--secondary btn--row" aria-disabled="true">Previous</span>
                        @endif
                        @if ($orders->nextPageUrl())
                            <a href="{{ $orders->nextPageUrl() }}" class="btn btn--secondary btn--row" rel="next">Next</a>
                        @else
                            <span class="btn btn--secondary btn--row" aria-disabled="true">Next</span>
                        @endif
                    </span>
                </nav>
            @endif
        </div>

        {{-- The tracking drawer: the stepper, the tracking history, the order's facts and the
             booked parcel's actions. A viewing surface; booking happens in the modal below. --}}
        <div class="overlay overlay--drawer" x-show="drawerOpen" x-cloak @click.self="closeDrawer()" @keydown.escape.window="closeDrawer()" data-fq-drawer>
            <aside class="drawer fq-drawer" role="dialog" aria-modal="true" aria-labelledby="fq-drawer-title">
                <div class="drawer__head">
                    <h2 class="drawer__title" id="fq-drawer-title">Order <span class="mono" x-text="active ? '#' + active.id : ''"></span></h2>
                    <button type="button" class="btn btn--ghost btn--icon" aria-label="Close" @click="closeDrawer()"><x-ui.icon name="x" /></button>
                </div>
                <template x-if="active">
                    <div class="drawer__body">
                        <section>
                            <p class="rowsub" x-text="active.date"></p>
                            {{-- The happy path; failed, cancelled and returning are a badge under
                                 it, not steps of their own. --}}
                            <ol class="fq-steps">
                                @foreach (['Pending', 'Booked', 'Shipped', 'Delivered'] as $i => $label)
                                    <li class="fq-steps__stop" :class="{{ $i }} <= active.phaseStep ? (active.phaseFailed && {{ $i }} === active.phaseStep ? 'is-bad' : 'is-on') : ''">
                                        <span class="fq-steps__dot mono">{{ $i + 1 }}</span>
                                        <span class="fq-steps__name">{{ $label }}</span>
                                    </li>
                                @endforeach
                            </ol>
                            <template x-if="['failed', 'cancelled', 'returning'].includes(active.phase)">
                                <p class="fq-phase"><span :class="toneClasses[active.phaseTone] || toneClasses.neutral" x-text="active.phaseLabel"></span></p>
                            </template>
                        </section>

                        {{-- Kept for a cancelled booking too, so its history stays readable. --}}
                        <template x-if="active.trackingNumber && active.timeline && active.timeline.length">
                            <section>
                                <h3 class="fq-sec">Tracking history</h3>
                                <ul class="fq-events">
                                    <template x-for="(event, idx) in active.timeline" :key="idx">
                                        <li>
                                            <span>
                                                <span x-text="event.label"></span>
                                                <template x-if="event.detail">
                                                    <span class="fq-events__detail" x-text="event.detail"></span>
                                                </template>
                                            </span>
                                            <span class="mono fq-events__at" x-text="event.at"></span>
                                        </li>
                                    </template>
                                </ul>
                            </section>
                        </template>

                        <section>
                            <div class="kvs">
                                <div class="kv"><span>Customer</span>
                                    <span>
                                        <a x-show="active.customerUrl" :href="active.customerUrl" class="link" x-text="active.customerName"></a>
                                        <span x-show="!active.customerUrl" x-text="active.customerName"></span>
                                    </span>
                                </div>
                                <div class="kv"><span>Order status</span><span x-text="active.statusName"></span></div>
                                <div class="kv"><span>Items</span><span x-text="active.itemsCount === 1 ? '1 item' : active.itemsCount + ' items'"></span></div>
                                <div class="kv"><span>Ship to</span><span x-text="active.address"></span></div>
                                <template x-if="active.storeNote">
                                    <div class="kv"><span>Message to Store</span><span x-text="active.storeNote"></span></div>
                                </template>
                                <template x-if="active.courierNote">
                                    <div class="kv"><span>Message to Courier</span><span x-text="active.courierNote"></span></div>
                                </template>
                                {{-- A fact about the shipment, recorded when it was booked. --}}
                                <template x-if="active.shipsFrom">
                                    <div class="kv"><span>Ships from</span><span x-text="active.shipsFrom"></span></div>
                                </template>
                            </div>
                        </section>

                        <section>
                            {{-- An asynchronous booking still on its way: a status, not an action. --}}
                            <template x-if="active.creating">
                                <p class="fq-well">Creating shipment with <strong x-text="active.provider"></strong>&hellip;</p>
                            </template>
                            @if ($canShip)
                                <template x-if="!active.activelyBooked && !active.creating">
                                    <div class="stack">
                                        <template x-if="active.creationFailed">
                                            <div class="banner banner--bad" role="alert">
                                                <x-ui.icon name="alert" />
                                                <div class="banner__body"><strong>Booking failed:</strong> <span x-text="active.creationError || 'the courier could not create this shipment.'"></span></div>
                                            </div>
                                        </template>
                                        <template x-if="active.rebookable && active.canBook">
                                            <p class="fq-well">Previous booking <span class="mono" x-text="active.trackingNumber"></span> was cancelled. Booking again creates a new shipment.</p>
                                        </template>
                                        <template x-if="active.canBook">
                                            <div class="btns">
                                                <button type="button" class="btn btn--primary" @click="closeDrawer(); openBooking(active)">Book shipment</button>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            @else
                                <template x-if="!active.activelyBooked">
                                    <p class="fq-well">No courier is enabled yet. <a href="{{ route('admin.fulfillment.settings') }}" class="link">Configure a courier</a></p>
                                </template>
                            @endif

                            <template x-if="active.activelyBooked">
                                <div class="stack">
                                    <div class="kvs">
                                        <div class="kv">
                                            <span>Tracking number</span>
                                            <template x-if="active.trackingUrl">
                                                <a :href="active.trackingUrl" target="_blank" rel="noopener" class="link mono" x-text="active.trackingNumber"></a>
                                            </template>
                                            <template x-if="!active.trackingUrl">
                                                <span class="mono" x-text="active.trackingNumber"></span>
                                            </template>
                                        </div>
                                        <div class="kv"><span>Courier</span><span x-text="active.provider"></span></div>
                                        <div class="kv"><span>Status</span><span x-text="active.courierStatusLabel || active.courierStatus || '-'"></span></div>
                                        <template x-if="active.estimatedDelivery">
                                            <div class="kv"><span>Estimated delivery</span><span x-text="active.estimatedDelivery"></span></div>
                                        </template>
                                        {{-- The fee quoted at booking and the fee charged, each under its own name. --}}
                                        <template x-if="active.estimatedFee">
                                            <div class="kv"><span>Estimated shipping fee</span><span class="mono" x-text="active.estimatedFee"></span></div>
                                        </template>
                                        <template x-if="active.actualFee">
                                            <div class="kv"><span>Actual shipping fee</span><span class="mono" x-text="active.actualFee"></span></div>
                                        </template>
                                    </div>
                                    <div class="btns">
                                        <template x-if="active.canPrintWaybill">
                                            <a :href="labelUrl" target="_blank" rel="noopener" class="btn btn--secondary">Print waybill</a>
                                        </template>
                                        <template x-if="active.trackingUrl">
                                            <a :href="active.trackingUrl" target="_blank" rel="noopener" class="btn btn--secondary">Track shipment</a>
                                        </template>
                                        <form :action="trackAction" method="POST">
                                            @csrf
                                            <button type="submit" class="btn btn--secondary">Refresh status</button>
                                        </form>
                                        <template x-if="active.canCancelBooking">
                                            <button type="button" class="btn btn--danger" @click="cancelBookingFromDrawer(active.id)">Cancel booking</button>
                                        </template>
                                    </div>
                                    {{-- Beside the cancel it is about: this courier is not told. --}}
                                    <template x-if="active.canCancelBooking && active.localCancelNotice">
                                        <p class="note note--warn" x-text="active.localCancelNotice"></p>
                                    </template>
                                </div>
                            </template>
                        </section>
                    </div>
                </template>
            </aside>
        </div>

        {{-- The booking modal: choose the courier, then that courier's own form. It opens with
             any flagged courier, configured or not, so an unconfigured courier's card can say
             what it is missing; and with the store's own couriers alone, since a store with no
             integration still ships parcels. --}}
        @if ($canShip)
            <div class="overlay" x-show="bookOpen" x-cloak @click.self="closeBooking()" @keydown.escape.window="closeBooking()" data-fq-book>
                {{-- Two widths: the courier step lays its cards out side by side, the chosen
                     courier's form is a column of fields. The sheet opens at the narrow width
                     while the couriers are asked, and widens when the cards arrive. --}}
                <div class="modal fq-book" :class="step === 1 && !checking ? 'fq-book--couriers' : ''"
                     role="dialog" aria-modal="true" aria-labelledby="fq-book-title">
                    <div class="modal__head">
                        <h2 class="modal__title" id="fq-book-title">Book order <span class="mono" x-text="active ? '#' + active.id : ''"></span></h2>
                        <button type="button" class="btn btn--ghost btn--icon" aria-label="Close" @click="closeBooking()"><x-ui.icon name="x" /></button>
                    </div>
                    <div class="modal__body">
                        <template x-if="active">
                            <div>
                                {{-- Step 1: one card per flagged courier, drawn on the server so the
                                     markup is the list of choices. An unconfigured courier's card is
                                     a plain block with no handler, so it cannot move to step 2. --}}
                                <div x-show="step === 1">
                                    <p class="note fq-ask">How will this order ship?</p>

                                    {{-- The wait is a real call to every configured courier, so it
                                         names who is asked and about where. The cards are drawn
                                         once every courier has answered. --}}
                                    <div x-show="checking" class="fq-wait">
                                        <span class="fq-wait__mark" aria-hidden="true"></span>
                                        <span x-text="waitLine"></span>
                                    </div>

                                    <div x-show="!checking">
                                        {{-- Every courier asked said no: one line, the refused cards
                                             still readable below with their reasons. --}}
                                        <p class="note note--warn fq-refused" x-show="allRefused" x-text="refusedLine"></p>
                                        <div class="fq-choices">
                                            @foreach ($courierOptions as $key => $opt)
                                                @php($optMark = $markFor($key))
                                                @if ($opt['configured'])
                                                    {{-- Three cards, one per answer, exactly one shown: a
                                                         refusal is a block with no handler; could not check
                                                         stays a button, because not knowing is not a no. --}}
                                                    <button type="button" class="fq-choice" data-courier-card="{{ $key }}" data-courier-state="serviceable" x-show="verdict('{{ $key }}') === 'serviceable'" @click="chooseCourier('{{ $key }}')">
                                                        @if ($optMark)
                                                            <span class="fq-choice__mark fq-choice__mark--{{ $optMark }}" aria-hidden="true"></span>
                                                        @else
                                                            <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="truck" /></span>
                                                        @endif
                                                        <span class="fq-choice__name">{{ $opt['name'] }}</span>
                                                        @if (! empty($opt['modeLabel']))
                                                            <span class="fq-choice__tags"><span class="fq-chip">{{ $opt['modeLabel'] }}</span></span>
                                                        @elseif (! empty($opt['mode']) && $opt['mode'] !== 'production')
                                                            <span class="fq-choice__tags"><span class="fq-chip">{{ ucfirst($opt['mode']) }}</span></span>
                                                        @endif
                                                        {{-- The cheapest parcel quoted for this address; which parcel
                                                             goes in the box is step 2's question. --}}
                                                        <span class="fq-choice__fee mono" x-text="fromPrice('{{ $key }}')"></span>
                                                    </button>

                                                    <button type="button" class="fq-choice fq-choice--caution" data-courier-card="{{ $key }}" data-courier-state="unknown" x-show="verdict('{{ $key }}') === 'unknown'" @click="chooseCourier('{{ $key }}')">
                                                        @if ($optMark)
                                                            <span class="fq-choice__mark fq-choice__mark--{{ $optMark }}" aria-hidden="true"></span>
                                                        @else
                                                            <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="truck" /></span>
                                                        @endif
                                                        <span class="fq-choice__name">{{ $opt['name'] }}</span>
                                                        <span class="fq-choice__tags"><span class="fq-chip">Could not check</span></span>
                                                        <span class="fq-choice__msg">
                                                            <span x-show="sentenceFor('{{ $key }}')" x-text="sentenceFor('{{ $key }}')"></span>
                                                            <template x-if="!sentenceFor('{{ $key }}') && reason('{{ $key }}')">
                                                                <span>{{ $opt['name'] }} said: <span x-text="reason('{{ $key }}')"></span></span>
                                                            </template>
                                                        </span>
                                                    </button>

                                                    {{-- Not serviceable: our own sentence naming what was refused;
                                                         the courier's words only when we did not recognise them. --}}
                                                    <div class="fq-choice fq-choice--off"
                                                        data-courier-card="{{ $key }}" data-courier-state="not_serviceable"
                                                        x-show="verdict('{{ $key }}') === 'not_serviceable'">
                                                        @if ($optMark)
                                                            <span class="fq-choice__mark fq-choice__mark--{{ $optMark }}" aria-hidden="true"></span>
                                                        @else
                                                            <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="truck" /></span>
                                                        @endif
                                                        <span class="fq-choice__name">{{ $opt['name'] }}</span>
                                                        <span class="fq-choice__tags"><span class="fq-chip">Not serviceable</span></span>
                                                        <span class="fq-choice__msg">
                                                            <span x-show="sentenceFor('{{ $key }}')" x-text="sentenceFor('{{ $key }}')"></span>
                                                            <template x-if="!sentenceFor('{{ $key }}') && reason('{{ $key }}')">
                                                                <span>{{ $opt['name'] }} said: <span x-text="reason('{{ $key }}')"></span></span>
                                                            </template>
                                                        </span>
                                                    </div>
                                                @else
                                                    <div class="fq-choice fq-choice--off"
                                                        data-courier-card="{{ $key }}" data-courier-configured="false">
                                                        @if ($optMark)
                                                            <span class="fq-choice__mark fq-choice__mark--{{ $optMark }}" aria-hidden="true"></span>
                                                        @else
                                                            <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="truck" /></span>
                                                        @endif
                                                        <span class="fq-choice__name">{{ $opt['name'] }}</span>
                                                        <span class="fq-choice__tags"><span class="fq-chip">Not configured</span></span>
                                                        <span class="fq-choice__msg">@if (! empty($opt['configIssues']))Missing {{ implode(' / ', $opt['configIssues']) }}. @endif Configure in <a class="link" href="{{ $opt['settingsUrl'] }}">Extensions &rarr; Fulfillment &rarr; {{ $opt['name'] }}</a>.</span>
                                                    </div>
                                                @endif
                                            @endforeach
                                            {{-- The third way a parcel leaves, beside the integrations:
                                                 a courier arranged by hand. Nothing is sent and nothing
                                                 comes back, which is what Manual says. --}}
                                            @if (! empty($manualCouriers))
                                                <button type="button" class="fq-choice" data-courier-card="__manual" @click="chooseManual()">
                                                    <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="box" /></span>
                                                    <span class="fq-choice__name">Another courier</span>
                                                    <span class="fq-choice__tags"><span class="fq-chip">Manual</span></span>
                                                </button>
                                            @else
                                                {{-- Missing because the store keeps no couriers of its own. --}}
                                                <div class="fq-choice fq-choice--off" data-courier-card="__manual" data-courier-configured="false">
                                                    <span class="fq-choice__mark fq-choice__mark--drawn" aria-hidden="true"><x-ui.icon name="box" /></span>
                                                    <span class="fq-choice__name">Another courier</span>
                                                    <span class="fq-choice__tags"><span class="fq-chip">No couriers yet</span></span>
                                                    <span class="fq-choice__msg">Add one under <a class="link" href="{{ route('admin.shipping-couriers.index') }}">Sales &rarr; Couriers</a> to record a shipment by hand.</span>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- Step 2: the chosen courier's form, from its option methods,
                                     posting the same fields to the same route. @submit guards the
                                     one send: a second click while the first is on its way would book
                                     twice, and a courier with no cancel cannot undo that. --}}
                                <div x-show="step === 2 && !manual">
                                    <form :action="bookAction" method="POST" class="stack" x-ref="bookForm" @change="onBookFormChange($event)"
                                          @submit="if (submitting) { $event.preventDefault(); return; } submitting = true">
                                        @csrf
                                        <input type="hidden" name="courier" :value="courier">
                                        <div class="stack" x-show="!confirming">
                                            <p class="note">Shipping with <strong x-text="current.name"></strong></p>
                                            <template x-if="active.rebookable">
                                                <p class="fq-well">Previous booking <span class="mono" x-text="active.trackingNumber"></span> was cancelled. Booking again creates a new shipment.</p>
                                            </template>

                                            {{-- Where the parcel leaves from comes first: every service and
                                                 fee is measured from it. Always asked, even with one
                                                 address, so the collection point is seen, not assumed. --}}
                                            @if (count($pickupAddresses ?? []) > 0)
                                                <div class="field">
                                                    <span class="label"><label for="fq-pickup">Ships from</label><span class="req" aria-hidden="true">*</span></span>
                                                    <select id="fq-pickup" name="pickup_address_id" x-model="pickupId" class="select">
                                                        @foreach ($pickupAddresses as $pickup)
                                                            <option value="{{ $pickup['id'] }}">{{ $pickup['label'] }}</option>
                                                        @endforeach
                                                    </select>
                                                    <p class="note note--under" x-text="pickupSummary"></p>
                                                </div>
                                            @else
                                                {{-- Nothing to collect from: the courier would refuse it, so
                                                     it is said here where it can be fixed. --}}
                                                <p class="fq-well">No pickup address on file. <a class="link" href="{{ route('admin.fulfillment.pickup-addresses.index') }}">Add one</a> so couriers know where to collect.</p>
                                            @endif

                                            <div class="grid grid--2">
                                                <div class="field">
                                                    <span class="label"><label for="fq-service">Schedule</label><span class="req" aria-hidden="true">*</span></span>
                                                    <select name="service" x-model="service" id="fq-service" class="select">
                                                        <option value="">Choose one</option>
                                                        <template x-for="o in current.services" :key="o.value"><option :value="o.value" x-text="o.label" :disabled="!!o.disabled"></option></template>
                                                    </select>
                                                </div>
                                                {{-- Each parcel carries the fee this courier quoted for it,
                                                     so choosing the parcel is choosing the price. --}}
                                                <div class="field">
                                                    <span class="label"><label for="fq-parcel">Parcel</label><span class="req" aria-hidden="true">*</span></span>
                                                    <select name="parcel" x-model="parcel" id="fq-parcel" class="select">
                                                        <option value="">Choose one</option>
                                                        <template x-for="o in current.parcels" :key="o.value"><option :value="o.value" x-text="parcelLabel(o)"></option></template>
                                                    </select>
                                                </div>
                                            </div>
                                            {{-- Locked on for a COD order with a courier that always insures
                                                 COD: a disabled box posts nothing, so the hidden twin carries
                                                 the value, and the server forces it anyway. --}}
                                            <div class="fq-insure">
                                                <label class="switch" :class="insureLocked && 'fq-locked'">
                                                    <input type="checkbox" role="switch" name="insure" value="1" x-model="insure" :disabled="insureLocked">
                                                    <span class="switch__track" aria-hidden="true"></span>
                                                    <span>Insure shipment (declared at order total)</span>
                                                </label>
                                                <span class="fq-chip" x-show="insureLocked" x-cloak>Required for COD</span>
                                                <template x-if="current.insureLockedForCod">
                                                    <button type="button" class="help" data-tip="A COD parcel is always insured, at the order total including shipping. An insured parcel is declared at no less than ₱{{ number_format(\Extensions\CourierFulfillment\Couriers\Lbc\LbcParcel::MIN_INSURED_DECLARED_VALUE) }}; an uninsured one at 0." aria-label="About insurance">?</button>
                                                </template>
                                            </div>
                                            <template x-if="insureLocked">
                                                <input type="hidden" name="insure" value="1">
                                            </template>
                                            <div class="fq-well kvs">
                                                <div class="kv"><span>Buyer pays for goods</span><span x-text="active.buyerPaymentLabel"></span></div>
                                            </div>
                                            <div class="field">
                                                <span class="label"><label for="fq-payment">You pay shipping</label><span class="req" aria-hidden="true">*</span></span>
                                                <select name="shipping_payment" x-model="shippingPayment" id="fq-payment" class="select">
                                                    <template x-for="o in current.payments" :key="o.value"><option :value="o.value" x-text="o.label"></option></template>
                                                </select>
                                            </div>

                                            {{-- What this shipment costs the store, beside the control that
                                                 decides how it is paid: handed to the rider, or deducted.
                                                 Every figure is the courier's own quote for the choices on
                                                 screen, never a local rate table. Only for couriers that quote
                                                 on every change; SPX's estimate is a button. --}}
                                            <div class="fq-well fq-total" x-show="autoQuoteCouriers.includes(courier)" x-cloak>
                                                <div class="fq-total__head">
                                                    <span x-text="riderTotalLabel"></span>
                                                    <span>
                                                        <span class="mono fq-total__sum" x-show="riderQuote && !riderLoading" x-text="riderQuote ? peso(riderQuote.total) : ''"></span>
                                                        <span class="rowsub" x-show="riderLoading" x-cloak>Checking&hellip;</span>
                                                        <span class="rowsub" x-show="!riderLoading && !riderQuote && !riderError" x-cloak>Choose a parcel</span>
                                                    </span>
                                                </div>
                                                {{-- The parts, so the total can be checked. Insurance shows only
                                                     when it was charged. --}}
                                                <div class="fq-total__parts" x-show="riderQuote && !riderLoading" x-cloak>
                                                    <div>
                                                        <span x-text="'Shipping' + (parcelName ? ' (' + parcelName + ')' : '')"></span>
                                                        <span class="mono" x-text="riderQuote ? peso(riderQuote.shipping) : ''"></span>
                                                    </div>
                                                    <div x-show="riderQuote && riderQuote.insurance > 0">
                                                        <span>Insurance</span>
                                                        <span class="mono" x-text="riderQuote ? peso(riderQuote.insurance) : ''"></span>
                                                    </div>
                                                </div>
                                                <p class="fq-bad" x-show="riderError" x-cloak x-text="riderError"></p>
                                            </div>

                                            {{-- A courier's own fields use x-if, never x-show: a hidden block
                                                 stays in the form and its inputs still post, which would put
                                                 one courier's fields into another courier's booking. --}}
                                            @if (! empty($courierOptions['lbc']['booking']))
                                                <template x-if="courier === 'lbc'">
                                                    <div class="stack">
                                                        <div class="grid grid--2">
                                                            <div class="field">
                                                                <span class="label"><label for="fq-lbc-weight">Weight (kg)</label><span class="req" aria-hidden="true">*</span><button type="button" class="help" data-tip="Prefilled from the products' own weights. Weigh the packed parcel and correct it." aria-label="About Weight">?</button></span>
                                                                <input id="fq-lbc-weight" name="weight_kg" type="number" step="0.01" min="0.01" inputmode="decimal" class="input mono" x-model="lbc.weight">
                                                            </div>
                                                            <div class="field">
                                                                <span class="label"><label for="fq-lbc-date">Pickup date</label><span class="req" aria-hidden="true">*</span><button type="button" class="help" data-tip="The day an LBC rider collects, Monday to Saturday. The earliest is the next business day." aria-label="About Pickup date">?</button></span>
                                                                <input id="fq-lbc-date" name="pickup_slot" type="date" class="input mono" x-model="lbc.pickupDate"
                                                                       :min="current.booking.pickupDateMin" :max="current.booking.pickupDateMax">
                                                            </div>
                                                        </div>
                                                        <p class="fq-bad" x-show="lbcSunday" x-cloak>LBC does not collect on Sundays. Choose another date.</p>

                                                        <div class="field" role="group" aria-labelledby="lbc-size-label">
                                                            <span class="label" id="lbc-size-label">
                                                                Size (cm)
                                                                <span class="req" x-show="lbcDimsRequired" x-cloak aria-hidden="true">*</span>
                                                                <button type="button" class="help" data-tip="Length, width and height of the packed parcel. Required for your own box. LBC publishes no standard sizes for its own packaging, so they can be left empty there." aria-label="About Size">?</button>
                                                            </span>
                                                            <div class="fq-dims">
                                                                <input name="length_cm" type="number" step="0.1" min="0.1" inputmode="decimal" class="input mono" placeholder="Length" aria-label="Length (cm)" x-model="lbc.length">
                                                                <input name="width_cm" type="number" step="0.1" min="0.1" inputmode="decimal" class="input mono" placeholder="Width" aria-label="Width (cm)" x-model="lbc.width">
                                                                <input name="height_cm" type="number" step="0.1" min="0.1" inputmode="decimal" class="input mono" placeholder="Height" aria-label="Height (cm)" x-model="lbc.height">
                                                            </div>
                                                        </div>

                                                        {{-- LBC's rate for the delivery barangay, from its coverage
                                                             check: an estimate only, since LBC bills the store. --}}
                                                        <div class="fq-well kvs">
                                                            <div class="kv">
                                                                <span>
                                                                    Rate estimate
                                                                    <button type="button" class="help" data-tip="LBC's rate for this barangay, from its coverage check. An estimate only: LBC bills your account, and the final charge can differ by parcel and weight." aria-label="About Rate estimate">?</button>
                                                                </span>
                                                                <span>
                                                                    <span class="mono" x-show="lbc.estimate" x-text="lbc.estimate"></span>
                                                                    <span class="rowsub" x-show="lbc.estimateLoading" x-cloak>Checking&hellip;</span>
                                                                    <span class="rowsub" x-show="!lbc.estimate && !lbc.estimateLoading" x-cloak x-text="lbc.estimateError || 'Not available'"></span>
                                                                </span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </template>
                                            @endif

                                            @if (isset($courierOptions['spx']))
                                                <template x-if="courier === 'spx'">
                                                    <div class="stack">
                                                        <div class="grid grid--2">
                                                            <div class="field">
                                                                <span class="label"><label for="fq-spx-weight">Weight (kg)</label><span class="req" aria-hidden="true">*</span><button type="button" class="help" data-tip="Prefilled from the products' own weights. Weigh the packed parcel and correct it. A pouch's weight is only its upper limit." aria-label="About Weight">?</button></span>
                                                                <input id="fq-spx-weight" name="weight_kg" type="number" step="0.01" min="0.01" inputmode="decimal" class="input mono" x-model="spx.weight">
                                                            </div>
                                                            <div class="field">
                                                                <span class="label"><label for="fq-spx-method">Handover</label><span class="req" aria-hidden="true">*</span></span>
                                                                <select id="fq-spx-method" name="method" class="select" x-model="spx.method">
                                                                    <option value="dropoff">Drop off myself</option>
                                                                    <option value="pickup">SPX picks up</option>
                                                                </select>
                                                            </div>
                                                        </div>

                                                        <template x-if="parcel === 'custom'">
                                                            <div class="grid grid--3">
                                                                <div class="field">
                                                                    <span class="label"><label for="fq-spx-length">Length (cm)</label></span>
                                                                    <input id="fq-spx-length" name="length_cm" type="number" step="0.1" min="0.1" class="input mono">
                                                                </div>
                                                                <div class="field">
                                                                    <span class="label"><label for="fq-spx-width">Width (cm)</label></span>
                                                                    <input id="fq-spx-width" name="width_cm" type="number" step="0.1" min="0.1" class="input mono">
                                                                </div>
                                                                <div class="field">
                                                                    <span class="label"><label for="fq-spx-height">Height (cm)</label></span>
                                                                    <input id="fq-spx-height" name="height_cm" type="number" step="0.1" min="0.1" class="input mono">
                                                                </div>
                                                            </div>
                                                        </template>

                                                        <template x-if="spx.method === 'pickup'">
                                                            <div class="field">
                                                                <span class="label"><label for="fq-spx-slot">Pickup time</label><button type="button" class="help" data-tip="SPX decides which times are offered. Earliest available books the first one SPX offers when you book." aria-label="About Pickup time">?</button></span>
                                                                <select id="fq-spx-slot" name="pickup_slot" class="select">
                                                                    <option value="">Earliest available</option>
                                                                    <template x-for="o in spxPickupSlots" :key="o.value"><option :value="o.value" x-text="o.label"></option></template>
                                                                </select>
                                                                <p x-show="spxPickupSlotsLoading" x-cloak class="note note--under">Loading pickup times&hellip;</p>
                                                            </div>
                                                        </template>

                                                        <div class="fq-well fq-estimate">
                                                            <div>
                                                                <span class="label">Estimated shipping fee</span>
                                                                <div class="mono" x-show="spxEstimate" x-text="spxEstimate ? spxEstimate.label : ''"></div>
                                                                <div class="fq-bad" x-show="spxEstimateError" x-text="spxEstimateError"></div>
                                                                <div class="rowsub" x-show="!spxEstimate && !spxEstimateError">Not checked yet.</div>
                                                            </div>
                                                            <button type="button" class="btn btn--secondary btn--row" @click="getSpxEstimate()" :disabled="spxEstimateLoading">
                                                                <span x-show="!spxEstimateLoading">Get estimate</span><span x-show="spxEstimateLoading" x-cloak>Checking&hellip;</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                </template>
                                            @endif

                                            <div class="fq-modal-acts">
                                                <button type="button" class="btn btn--secondary" @click="backToCouriers()">Back</button>
                                                {{-- A courier that asks for a confirm step (every LBC request is
                                                     live and cannot be cancelled) gets one instead of the send. --}}
                                                <button type="submit" class="btn btn--primary"
                                                        :disabled="!bookReady"
                                                        :title="bookReady ? '' : 'Answer every choice above first'"
                                                        @click="if (needsConfirm && !confirming) { $event.preventDefault(); confirming = true; }">Book shipment</button>
                                            </div>
                                        </div>

                                        {{-- The confirm step: what is about to be sent, and that it is live.
                                             Inside the same form, so Send posts exactly the fields just
                                             checked. --}}
                                        <template x-if="confirming">
                                            <div class="stack" data-booking-confirm>
                                                <div class="banner banner--bad" role="alert">
                                                    <x-ui.icon name="alert" />
                                                    <div class="banner__body"><strong>Live booking.</strong> <span x-text="current.booking ? current.booking.confirmNotice : ''"></span></div>
                                                </div>
                                                <div class="kvs">
                                                    <div class="kv"><span>Courier</span><span x-text="current.name"></span></div>
                                                    <div class="kv"><span>Tracking number</span><span class="mono" x-text="(current.booking && current.booking.nextTrackingNumber) || 'None left in the series'"></span></div>
                                                    <div class="kv"><span>Ships from</span><span x-text="pickupLabel"></span></div>
                                                    <div class="kv"><span>Handover</span><span x-text="optionLabel(current.services, service)"></span></div>
                                                    <div class="kv"><span>Pickup date</span><span x-text="lbcPickupDateLabel"></span></div>
                                                    <div class="kv"><span>Parcel</span><span x-text="parcelName"></span></div>
                                                    <div class="kv"><span>Weight</span><span class="mono" x-text="lbc.weight ? lbc.weight + ' kg' : ''"></span></div>
                                                    <div class="kv"><span>Size</span><span class="mono" x-text="lbcSizeLabel"></span></div>
                                                    <div class="kv"><span>Declared value</span><span class="mono" x-text="lbcDeclared > 0 ? peso(lbcDeclared) : 'None, uninsured'"></span></div>
                                                    <div class="kv"><span>Buyer pays for goods</span><span x-text="active.buyerPaymentLabel"></span></div>
                                                </div>
                                                <div class="fq-modal-acts">
                                                    <button type="button" class="btn btn--secondary" @click="confirming = false">Back</button>
                                                    <button type="submit" class="btn btn--primary" :disabled="submitting" data-booking-send>
                                                        <span x-show="!submitting">Send to <span x-text="current.name"></span></span>
                                                        <span x-show="submitting" x-cloak>Sending&hellip;</span>
                                                    </button>
                                                </div>
                                            </div>
                                        </template>
                                    </form>
                                </div>

                                {{-- Step 2, by hand: a sibling form, never extra fields in the courier
                                     form above, whose hidden blocks would still post. --}}
                                @if (! empty($manualCouriers))
                                    <div x-show="step === 2 && manual">
                                        <form :action="manualAction" method="POST" class="stack">
                                            @csrf
                                            <p class="note">Recording a shipment for order <span class="mono" x-text="'#' + active.id"></span></p>

                                            {{-- Nothing is sent to a carrier, so the packer names the status
                                                 the order is now in: the order page's statuses, set to the
                                                 one this module would have applied on its own. --}}
                                            @if (! empty($orderStatuses) && count($orderStatuses) > 0)
                                                <div class="field">
                                                    <span class="label"><label for="fq-manual-status">Status</label><span class="req" aria-hidden="true">*</span></span>
                                                    <select id="fq-manual-status" name="order_status_id" required class="select"
                                                            @change="notifyCustomer = !!notifyByStatus[$event.target.value]; syncChannels($event.target.value)">
                                                        @foreach ($orderStatuses as $orderStatus)
                                                            <option value="{{ $orderStatus->id }}" @selected($orderStatus->id === $manualDefaultStatusId)>{{ $orderStatus->name }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                            @endif

                                            <div class="field">
                                                <span class="label"><label for="fq-manual-courier">Courier</label></span>
                                                <select id="fq-manual-courier" name="shipping_courier_id" class="select">
                                                    <option value="">Select courier&hellip;</option>
                                                    @foreach ($manualCouriers as $manualCourier)
                                                        <option value="{{ $manualCourier['id'] }}">{{ $manualCourier['name'] }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="field">
                                                <span class="label"><label for="fq-manual-tracking">Tracking number</label></span>
                                                <input id="fq-manual-tracking" name="tracking_number" autocomplete="off" maxlength="190" class="input mono">
                                            </div>
                                            <div class="field">
                                                <span class="label"><label for="fq-manual-comment">Comment</label></span>
                                                <input id="fq-manual-comment" type="text" name="comment" maxlength="500" class="input">
                                            </div>

                                            {{-- The hidden 0: an unticked box sends nothing, which the
                                                 service reads as "not said" and answers from the store's
                                                 policy. Untick has to mean no. The channels work the same
                                                 way, one per registered channel, ticked from each
                                                 channel's own list for the chosen status. --}}
                                            <div class="fq-notify">
                                                <label class="checkline">
                                                    <input type="hidden" name="notify_customer" value="0">
                                                    <input type="checkbox" class="check" name="notify_customer" value="1" x-model="notifyCustomer">
                                                    <span>Notify customer</span>
                                                </label>
                                                <input type="hidden" name="channels[]" value="">
                                                @foreach (\App\Services\OrderNotificationService::channels() as $notifyChannel)
                                                    <label class="checkline">
                                                        <input type="checkbox" class="check" name="channels[]" value="{{ $notifyChannel->key() }}" x-model="channelsOn">
                                                        <span>{{ $notifyChannel->label() }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <p class="note note--under">VentaCart contacts no courier and prints no waybill. The order moves to the status chosen above and advances by status from there.</p>
                                            <div class="fq-modal-acts">
                                                <button type="button" class="btn btn--secondary" @click="backToCouriers()">Back</button>
                                                <button type="submit" class="btn btn--primary">Update</button>
                                            </div>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        @endif
    </div>

    @push('scripts')
    <script>
        function fulfillment() {
            return {
                drawerOpen: false,
                bookOpen: false,
                step: 1,
                active: null,
                courier: '',
                service: '',
                parcel: '',
                // Step 2 has two shapes now: an integrated courier's own form,
                // or the manual record. One flag decides which, and it is
                // cleared everywhere `courier` is, so the two can never both
                // be showing.
                manual: false,
                // The store's policy, keyed by order status id, and the tick
                // it produces. The packer records the parcel; which statuses
                // are worth telling a customer about was settled once under
                // Status Mapping rather than twenty times an afternoon here.
                notifyByStatus: @js($notifyByStatus ?? []),
                notifyCustomer: @js((bool) ($notifyByStatus[$manualDefaultStatusId] ?? false)),
                // {channelKey: {statusId: true}} and the keys currently ticked.
                channelByStatus: @js($channelByStatus ?? []),
                channelsOn: @js(collect($channelByStatus ?? [])
                    ->filter(fn ($byStatus) => (bool) ($byStatus[$manualDefaultStatusId] ?? false))
                    ->keys()->values()->all()),
                syncChannels(statusId) {
                    this.channelsOn = Object.keys(this.channelByStatus)
                        .filter((key) => !!this.channelByStatus[key][statusId]);
                },
                // SPX's own step-2 state. Fetched only when SPX is chosen, so
                // a queue page visit never costs an outbound SPX call.
                spx: { weight: '', method: 'dropoff' },
                spxPickupSlots: [],
                spxPickupSlotsLoading: false,
                spxEstimate: null,
                spxEstimateError: null,
                spxEstimateLoading: false,
                // The Insure tickbox, held in state so a courier that always
                // insures COD can lock it on (insureLocked).
                insure: false,
                // The confirm step a courier can ask for (needsConfirm), and
                // the one-send guard the form's @submit sets.
                confirming: false,
                submitting: false,
                // LBC's own step-2 fields. The estimate is LBC's rate for the
                // delivery barangay, asked once when LBC is chosen.
                lbc: { weight: '', pickupDate: '', length: '', width: '', height: '', estimate: null, estimateError: null, estimateLoading: false },
                // What this shipment costs the store, quoted live for the
                // choices currently on screen.
                // riderSeq is the staleness guard: the quote is debounced and
                // re-fired on every change, so several can be in flight at
                // once and only the newest may write its answer.
                riderQuote: null,
                riderError: null,
                riderLoading: false,
                riderTimer: null,
                riderSeq: 0,
                // Held in state (not read off the DOM) because the total's
                // heading changes with it: net-off is deducted, never handed
                // to anybody.
                shippingPayment: '',
                // Couriers whose rate call CREATES NOTHING and is cheap enough
                // to repeat on every change. SPX is deliberately absent: its
                // estimate is a button by design (see getSpxEstimate), and
                // auto-firing it would undo that.
                autoQuoteCouriers: ['quadx'],
                // Serviceability: every
                // configured courier's answer to "do you deliver here",
                // asked once when the modal opens and held for this
                // session only. The map is keyed by courier and each
                // entry is {status, reason, fees, currency, from}:
                // status is one of serviceable / not_serviceable /
                // unknown, and an ABSENT courier reads as unknown, which
                // is the safe direction: unknown is still bookable.
                serviceability: {},
                checking: false,
                // Who gets asked. Configured couriers only; a courier
                // with no credentials cannot answer and its card already
                // says why.
                checkedCouriers: @js($checkedCourierNames),
                options: @js($courierOptions),
                // The store's collection points, and which one the server
                // would choose unaided. Held here so step 2 can confirm the
                // chosen address's street lines beneath the name.
                pickups: @js($pickupAddresses),
                defaultPickupId: @js($defaultPickupId),
                pickupId: @js($defaultPickupId),
                // Same tone -> badge map the rows render server-side, for
                // the drawer's Alpine-driven terminal phase badge.
                toneClasses: {
                    neutral: 'badge badge--neutral',
                    success: 'badge badge--good',
                    warning: 'badge badge--warn',
                    danger: 'badge badge--bad',
                    info: 'badge badge--info',
                },
                // The module's own home, from the route rather than a written
                // path: a moved page answers a GET with a redirect, but a POST
                // to the old path fails with a 405, so the route name is what
                // keeps every action URL right.
                urlBase: '{{ route('admin.fulfillment.index') }}',
                get current() { return this.options[this.courier] ?? {name:'',services:[],parcels:[],payments:[]}; },
                // The chosen origin's street lines. Compared as strings:
                // a select's value is always one, the ids are integers.
                get pickupSummary() {
                    const p = this.pickups.find(x => String(x.id) === String(this.pickupId));
                    return p ? p.summary : '';
                },
                get bookAction() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/book'; },
                get manualAction() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/book-manual'; },
                get trackAction() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/track'; },
                get labelUrl() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/label'; },
                get estimateAction() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/estimate'; },
                get pickupSlotsUrl() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/pickup-slots'; },
                get serviceabilityUrl() { return this.urlBase + '/' + (this.active ? this.active.id : '') + '/serviceability'; },
                // What is happening and why it is taking a moment. Named,
                // because it is a real call to somebody else's network.
                get waitLine() {
                    const who = this.checkedCouriers.length > 1
                        ? this.checkedCouriers.slice(0, -1).join(', ') + ' and ' + this.checkedCouriers[this.checkedCouriers.length - 1]
                        : (this.checkedCouriers[0] || '');
                    return 'Asking ' + who + ' whether they deliver to ' + (this.active ? this.active.destination : '');
                },
                // Every courier that answered, refused. Never true when
                // there was nobody to ask: no courier means no refusal.
                get allRefused() {
                    const keys = Object.keys(this.serviceability);
                    return keys.length > 0 && keys.every(k => this.serviceability[k].status === 'not_serviceable');
                },
                // "Will carry this order", not "delivers here": a refusal can
                // be about COD or the pickup origin rather than the
                // destination, and this one line has to be true of all of
                // them.
                get refusedLine() {
                    return 'No integrated courier will carry this order to ' + (this.active ? this.active.destination : '') + '.';
                },
                verdict(key) {
                    const v = this.serviceability[key];
                    return v ? v.status : 'unknown';
                },
                // The courier's own words, verbatim. Shown ONLY when
                // sentenceFor() below has nothing of its own to say, i.e.
                // when we did not recognise what the courier refused.
                reason(key) {
                    const v = this.serviceability[key];
                    return (v && v.reason) ? v.reason : '';
                },
                courierName(key) {
                    return (this.options[key] && this.options[key].name) ? this.options[key].name : key;
                },
                // OUR sentence for a failure we recognise: what was actually
                // refused, named, and reading the same whichever courier said
                // it. Returns '' when we did not recognise the failure, which
                // is what makes the card print the courier's own words
                // instead.
                sentenceFor(key) {
                    const v = this.serviceability[key];
                    if (!v) return '';
                    const c = this.courierName(key);
                    const place = this.active ? this.active.destination : '';
                    switch (v.kind) {
                        case 'destination':
                            return c + ' does not deliver to ' + place + '.';
                        case 'origin':
                            return c + ' will not collect from your pickup address.';
                        // Deliverable, just not with cash collected at the
                        // door. Saying "does not deliver" here would be
                        // wrong, and this store sells heavily on COD.
                        case 'cod':
                            return c + ' will not collect cash on delivery at ' + place + '.';
                        case 'postcode':
                            return c + ' does not accept the postcode' + (this.active && this.active.postcode ? ' ' + this.active.postcode : '') + ' on this address.';
                        // About the parcel we guessed, not about the address:
                        // the real parcel is chosen in step 2, where Get
                        // estimate quotes it exactly.
                        case 'parcel':
                            return c + ' refused the parcel this check quoted, so its coverage here is unconfirmed. Choose a parcel and check the fee.';
                        case 'slot':
                            return c + ' would not accept the pickup arrangement this check used, so its coverage here is unconfirmed.';
                        case 'their_side':
                            return c + ' had a failure on its own side, so its coverage here is unconfirmed.';
                        case 'unreachable':
                            return c + ' did not answer, so its coverage here is unconfirmed.';
                    }
                    // Unrecognised, and the courier said something: its words
                    // are the only useful description we have.
                    if (v.reason) return '';
                    return v.status === 'unknown' ? (c + ' did not answer, so its coverage here is unconfirmed.') : '';
                },
                // The cheapest parcel this courier quoted, as a from-price.
                fromPrice(key) {
                    const v = this.serviceability[key];
                    return (v && v.from !== null && v.from !== undefined) ? ('from ' + this.peso(v.from)) : '';
                },
                // The exact fee for one parcel option, appended to its own
                // label in step 2. A parcel with no quote keeps its plain
                // label rather than gaining a zero.
                parcelLabel(option) {
                    const v = this.serviceability[this.courier];
                    const fee = (v && v.fees) ? v.fees[option.value] : null;
                    return (fee === null || fee === undefined) ? option.label : (option.label + ' (' + this.peso(fee) + ')');
                },
                peso(amount) {
                    return '₱' + Number(amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },
                // Cash and GCash are handed over at pickup; net-off never is.
                // The courier is named from its own registry entry rather than
                // written into the sentence, so a second net-off courier needs
                // no change here.
                get riderTotalLabel() {
                    return this.shippingPayment === 'net_off'
                        ? 'Total ' + (this.current.name || 'the courier') + ' will deduct'
                        : 'Total to pay rider';
                },
                // The chosen parcel's human label, so the breakdown reads
                // "Shipping (Box)" rather than "Shipping (box)".
                get parcelName() {
                    const found = (this.current.parcels || []).find(o => o.value === this.parcel);
                    return found ? found.label : '';
                },
                openDrawer(order) {
                    this.active = order;
                    this.drawerOpen = true;
                },
                closeDrawer() {
                    this.drawerOpen = false;
                },
                // The drawer's Cancel booking is the row's own: the drawer closes and the
                // row menu's item asks through the page's one confirm.
                cancelBookingFromDrawer(id) {
                    this.closeDrawer();
                    const item = document.querySelector('[data-action="cancel-fulfillment-' + id + '"]');
                    if (item) item.click();
                },
                // Courier-first: the modal always opens on step 1 with no
                // courier chosen: choosing one is what reveals its form.
                /**
                 * Every choice answered deliberately.
                 *
                 * Deliberately NOT the HTML `required` attribute: these
                 * selects live inside a modal held by x-show, which is
                 * display:none while closed, and the browser refuses to
                 * submit a form whose invalid control cannot be focused
                 * without reporting anything (the same trap as the product
                 * page's Live toggle). A disabled button says the same thing
                 * where the operator can see it, and the controller still
                 * validates service, parcel and shipping_payment as required
                 * because nothing arriving from a browser is trusted.
                 */
                get bookReady() {
                    if (!this.courier) return false;
                    // Only the choices that open unanswered gate the button.
                    // shipping_payment carries the courier's own default.
                    if (this.service === '' || this.parcel === '') return false;
                    // SPX books the parcel's real weight.
                    if (this.courier === 'spx' && !(Number(this.spx.weight) > 0)) return false;
                    // A courier with fields of its own (LBC) also needs a
                    // weight, a pickup date it collects on, and either no
                    // size or a whole one (required for the store's own box).
                    if (this.current.booking) {
                        if (!(Number(this.lbc.weight) > 0)) return false;
                        if (!this.lbc.pickupDate || this.lbcSunday) return false;
                        const given = this.lbcDimsGiven;
                        if (given !== 0 && given !== 3) return false;
                        if (this.lbcDimsRequired && given !== 3) return false;
                    }
                    return true;
                },
                get insureLocked() {
                    return !!(this.current.insureLockedForCod && this.active && this.active.isCod);
                },
                get needsConfirm() {
                    return !!(this.current.booking && this.current.booking.confirm);
                },
                get lbcSunday() {
                    if (!this.lbc.pickupDate) return false;
                    return new Date(this.lbc.pickupDate + 'T00:00:00').getDay() === 0;
                },
                get lbcDimsRequired() {
                    const b = this.current.booking;
                    return !!(b && (b.dimensionsRequiredFor || []).includes(this.parcel));
                },
                get lbcDimsGiven() {
                    return [this.lbc.length, this.lbc.width, this.lbc.height].filter(v => Number(v) > 0).length;
                },
                // What the server will declare, shown on the confirm step: the
                // order total when insured (never below the courier's floor),
                // otherwise nothing. The server computes its own and wins.
                get lbcDeclared() {
                    if (!this.active || !(this.insureLocked || this.insure)) return 0;
                    const floor = Number((this.current.booking || {}).insureFloor) || 0;
                    return Math.max(Number(this.active.total) || 0, floor);
                },
                get lbcPickupDateLabel() {
                    if (!this.lbc.pickupDate) return '';
                    return new Date(this.lbc.pickupDate + 'T00:00:00')
                        .toLocaleDateString('en-PH', { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' });
                },
                get lbcSizeLabel() {
                    return this.lbcDimsGiven === 3
                        ? this.lbc.length + ' x ' + this.lbc.width + ' x ' + this.lbc.height + ' cm'
                        : 'Not given';
                },
                get pickupLabel() {
                    const p = this.pickups.find(x => String(x.id) === String(this.pickupId));
                    return p ? p.label : '';
                },
                optionLabel(list, value) {
                    const found = (list || []).find(o => o.value === value);
                    return found ? found.label : '';
                },
                openBooking(order) {
                    this.active = order;
                    this.courier = '';
                    this.manual = false;
                    this.confirming = false;
                    this.submitting = false;
                    this.step = 1;
                    this.bookOpen = true;
                    // Each booking starts from the store's default origin,
                    // never from whatever the previous order was sent from.
                    this.pickupId = this.defaultPickupId;
                    this.resetSpxState();
                    this.resetRiderQuote();
                    this.loadServiceability();
                },
                // Asked when the modal opens, and the cards wait for it.
                // The server holds every courier to a 5s
                // budget, so this pause is bounded even when a courier is
                // unreachable, and an unreachable courier comes back as
                // `unknown`, which still renders a card the operator can
                // click.
                loadServiceability() {
                    this.serviceability = {};
                    if (!this.active || this.checkedCouriers.length === 0) {
                        this.checking = false;
                        return;
                    }
                    this.checking = true;
                    // The modal serves every row, so an answer that lands
                    // after the operator has moved to another order belongs
                    // to nobody: it is dropped rather than shown against the
                    // wrong address.
                    const askedFor = this.active.id;
                    fetch(this.serviceabilityUrl, { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(d => {
                            if (!this.active || this.active.id !== askedFor) return;
                            this.serviceability = (d && d.couriers) ? d.couriers : {};
                            this.checking = false;
                        })
                        .catch(() => {
                            if (!this.active || this.active.id !== askedFor) return;
                            // We could not even ask our own server. Every
                            // courier reads as unknown, which is honest and
                            // leaves every card clickable.
                            this.serviceability = {};
                            this.checking = false;
                        });
                },
                // The third choice: no courier key, because no integration owns
                // this shipment. That is the same distinction the server keeps
                // by leaving courier_provider null.
                chooseManual() {
                    this.courier = '';
                    this.manual = true;
                    this.step = 2;
                    this.resetSpxState();
                    // Nothing is quoted for a shipment no integration owns.
                    this.resetRiderQuote();
                },
                // The configured default when it is still one of the options
                // the courier offers, otherwise the first option. A default
                // that no longer exists must not leave the control blank.
                pickDefault(options, configured) {
                    const list = options || [];
                    if (configured && list.some(o => o.value === configured)) return configured;
                    return (list[0] || {}).value || '';
                },
                chooseCourier(key) {
                    this.courier = key;
                    this.manual = false;
                    this.step = 2;
                    this.resetSpxState();
                    // Agree with the selects the browser is already showing.
                    // x-model cannot do this itself: the options arrive from
                    // x-for AFTER x-model has run, so the state would stay ''
                    // while the control displays (and submits) its first
                    // option.
                    //
                    // Seed from the courier's CONFIGURED default where there
                    // is one. Seeding from the first option regardless is what
                    // made "Default service: Same Day Pickup" book Next Day
                    // every time: next_day simply sits first in QuadX's list,
                    // and the setting was never consulted by the form.
                    // Nothing is chosen for the
                    // operator. An admin moving quickly through the queue can
                    // pass over a select that already holds a plausible value
                    // and book the wrong service or parcel without ever having
                    // read it. Every select opens on "Choose one" and Book
                    // stays disabled until each has been answered deliberately.
                    //
                    // This is why the seeding that used to happen here is gone.
                    // The courier's configured default service and parcel are
                    // no longer preselected; they are still what the courier
                    // settings page records, but the booking form no longer
                    // acts on them.
                    this.service = '';
                    this.parcel = '';
                    this.confirming = false;
                    this.submitting = false;
                    // Unticked unless this courier always insures a COD
                    // parcel and this is one.
                    this.insure = this.insureLocked;
                    this.resetLbcState();
                    const opts = this.options[key] || {};
                    // Who pays shipping keeps a real
                    // default (the courier's first option, cash on pickup) and
                    // offers no "Choose one". It is the store's own standing
                    // arrangement with the courier rather than a per-parcel
                    // decision, so making it a deliberate choice every time
                    // was friction without a matching risk. Schedule and
                    // parcel stay unanswered: those DO change per parcel.
                    this.shippingPayment = ((opts.payments || [{}])[0] || {}).value || '';
                    this.seedRiderQuote();
                    // SPX's pickup slots are fetched here, the moment the admin
                    // picks SPX, never during the queue's own page load.
                    if (key === 'spx') {
                        this.spx = { weight: (this.active && this.active.weightKg) ? String(this.active.weightKg) : '', method: 'dropoff' };
                        this.loadSpxPickupSlots();
                    }
                    if (opts.booking) {
                        this.seedLbcState();
                    }
                },
                resetLbcState() {
                    this.lbc = { weight: '', pickupDate: '', length: '', width: '', height: '', estimate: null, estimateError: null, estimateLoading: false };
                },
                // Weight from the products' own weights, the first pickup day,
                // no size (it is the packer's to measure), and LBC's rate for
                // this barangay asked once.
                seedLbcState() {
                    const b = this.current.booking || {};
                    this.lbc.weight = (this.active && this.active.weightKg) ? String(this.active.weightKg) : '';
                    this.lbc.pickupDate = b.pickupDateDefault || '';
                    this.loadLbcEstimate();
                },
                loadLbcEstimate() {
                    if (!this.active) return;
                    const askedFor = this.active.id;
                    const body = new FormData();
                    body.append('courier', this.courier);
                    if (this.pickupId) body.append('pickup_address_id', this.pickupId);
                    this.lbc.estimateLoading = true;
                    this.lbc.estimateError = null;
                    fetch(this.estimateAction, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body,
                    })
                        .then(r => r.json())
                        .then(d => {
                            if (!this.active || this.active.id !== askedFor) return;
                            // The field is already named an estimate; the amount is enough.
                            this.lbc.estimate = (d && d.ok) ? this.peso(d.amount) : null;
                            this.lbc.estimateError = (d && d.ok) ? null : 'Not available';
                        })
                        .catch(() => { this.lbc.estimateError = 'Not available'; })
                        .finally(() => { this.lbc.estimateLoading = false; });
                },
                backToCouriers() {
                    this.step = 1;
                    this.manual = false;
                    this.confirming = false;
                    this.resetRiderQuote();
                },
                closeBooking() {
                    this.bookOpen = false;
                    this.step = 1;
                    this.manual = false;
                    this.confirming = false;
                    this.resetRiderQuote();
                },
                resetSpxState() {
                    this.spxPickupSlots = [];
                    this.spxPickupSlotsLoading = false;
                    this.spxEstimate = null;
                    this.spxEstimateError = null;
                    this.spxEstimateLoading = false;
                },
                loadSpxPickupSlots() {
                    if (!this.active) return;
                    this.spxPickupSlotsLoading = true;
                    fetch(this.pickupSlotsUrl + '?courier=spx', { headers: { 'Accept': 'application/json' } })
                        .then(r => r.json())
                        .then(d => { this.spxPickupSlots = (d && d.slots) ? d.slots : []; })
                        .catch(() => { this.spxPickupSlots = []; })
                        .finally(() => { this.spxPickupSlotsLoading = false; });
                },
                // SPX's fee estimate, on request. Reads the form's OWN current
                // values (via x-ref="bookForm") so the estimate always
                // reflects whatever parcel/payment/insure choice is
                // currently selected, without duplicating that state here.
                getSpxEstimate() {
                    if (!this.active || !this.$refs.bookForm) return;
                    this.spxEstimateLoading = true;
                    this.spxEstimateError = null;
                    this.spxEstimate = null;
                    fetch(this.estimateAction, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body: new FormData(this.$refs.bookForm),
                    })
                        .then(r => r.json())
                        .then(d => {
                            if (d && d.ok) {
                                this.spxEstimate = d;
                            } else {
                                this.spxEstimateError = (d && d.message) ? d.message : 'Estimate unavailable.';
                            }
                        })
                        .catch(() => { this.spxEstimateError = 'Estimate request failed.'; })
                        .finally(() => { this.spxEstimateLoading = false; });
                },
                // Any control in the booking form may change the price, so the
                // form itself is the listener and change events bubble to it.
                // shipping_payment is the one exception: it decides how the
                // money leaves, not how much, so it only relabels the total.
                onBookFormChange(event) {
                    if (event.target && event.target.name === 'shipping_payment') return;
                    this.scheduleRiderQuote();
                },
                // Debounced: an operator stepping through parcel sizes with the
                // keyboard would otherwise fire a courier call per keystroke.
                scheduleRiderQuote() {
                    clearTimeout(this.riderTimer);
                    this.riderTimer = setTimeout(() => this.refreshRiderQuote(), 350);
                },
                // The opening total, taken from the quote the modal ALREADY
                // holds rather than asked for again: step 1 priced every parcel
                // for this address, the pickup address is still the default it
                // was quoted from, and nothing is insured yet, so that figure
                // describes this shipment exactly. Any change from here re-asks
                // the courier.
                seedRiderQuote() {
                    const verdict = this.serviceability[this.courier];
                    const fee = (verdict && verdict.fees) ? verdict.fees[this.parcel] : null;
                    if (fee === null || fee === undefined) {
                        this.resetRiderQuote();
                        return;
                    }
                    this.riderSeq++;
                    this.riderQuote = { total: fee, shipping: fee, insurance: 0 };
                    this.riderError = null;
                    this.riderLoading = false;
                },
                resetRiderQuote() {
                    clearTimeout(this.riderTimer);
                    this.riderSeq++;
                    this.riderQuote = null;
                    this.riderError = null;
                    this.riderLoading = false;
                },
                // Reads the form's OWN values (via x-ref="bookForm"), the same
                // way getSpxEstimate does, so the quote always describes the
                // shipment the Book button would create right now: including
                // the pickup address chosen in this modal rather than the
                // store's default.
                refreshRiderQuote() {
                    if (!this.active || !this.$refs.bookForm) return;
                    if (!this.autoQuoteCouriers.includes(this.courier) || !this.parcel) {
                        this.resetRiderQuote();
                        return;
                    }
                    const seq = ++this.riderSeq;
                    this.riderLoading = true;
                    this.riderError = null;
                    fetch(this.estimateAction, {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body: new FormData(this.$refs.bookForm),
                    })
                        .then(r => r.json())
                        .then(d => {
                            // A later change has already been asked for: this
                            // answer describes a shipment nobody is looking at.
                            if (seq !== this.riderSeq) return;
                            if (d && d.ok) {
                                this.riderQuote = d;
                                this.riderError = null;
                            } else {
                                this.riderQuote = null;
                                this.riderError = (d && d.message) ? d.message : 'No quote available for this choice.';
                            }
                            this.riderLoading = false;
                            // The quote just priced every parcel for the origin
                            // actually selected, so the dropdown's own labels
                            // follow it. Without this a store with more than one
                            // pickup address shows a parcel priced from the
                            // default origin beside a total priced from another.
                            if (d && d.ok && d.fees && this.serviceability[this.courier]) {
                                this.serviceability[this.courier].fees = d.fees;
                            }
                        })
                        .catch(() => {
                            if (seq !== this.riderSeq) return;
                            this.riderQuote = null;
                            this.riderError = 'Could not reach the courier for a price.';
                            this.riderLoading = false;
                        });
                },
            };
        }
    </script>
    @endpush
</x-admin.page>
@endif
