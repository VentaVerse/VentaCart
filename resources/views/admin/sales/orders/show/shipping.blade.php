{{-- How the order travels: the courier and the tracking number it carries (set with the status
     change). A tracking number with a link opens the courier's tracking page. --}}
@php
    $courier = $order->shipping_courier_name ?: $order->courier_label;
@endphp
<section class="sheet" aria-labelledby="order-shipping-title" data-panel="shipping">
    <div class="sheet__head"><h2 class="sheet__title" id="order-shipping-title">Shipping and Tracking</h2></div>
    <div class="kvs">
        @if ($courier)
            <div class="kv"><span>Courier</span><span>{{ $courier }}</span></div>
        @endif
        <div class="kv" data-part="tracking">
            <span>Tracking number</span>
            @if ($order->tracking_number)
                @if ($order->tracking_link)
                    <span class="mono"><a class="ocard__link" href="{{ $order->tracking_link }}" target="_blank" rel="noopener">{{ $order->tracking_number }}</a></span>
                @else
                    <span class="mono">{{ $order->tracking_number }}</span>
                @endif
            @else
                <span class="note">No tracking yet.</span>
            @endif
        </div>
    </div>
</section>
