{{-- The store's own side cards, after the payment method: the courier and tracking number the
     order carries (set with the status change), and the messages the customer wrote at
     checkout, when there are any. --}}
<section class="sheet card" aria-labelledby="order-tracking-title" data-panel="tracking">
    <div class="sheet__head"><h2 class="sheet__title" id="order-tracking-title">Tracking</h2></div>
    @if ($order->tracking_number)
        @if ($order->shipping_courier_name)<p class="note note--ink">{{ $order->shipping_courier_name }}</p>@endif
        <p class="note">
            @if ($order->tracking_link)
                <a class="ocard__link mono" href="{{ $order->tracking_link }}" target="_blank" rel="noopener">{{ $order->tracking_number }}</a>
            @else
                <span class="mono">{{ $order->tracking_number }}</span>
            @endif
        </p>
    @else
        <p class="note">No tracking yet.</p>
    @endif
</section>
@if ($order->comment || $order->courier_comment)
    <section class="sheet card" aria-labelledby="order-messages-title" data-panel="messages">
        <div class="sheet__head"><h2 class="sheet__title" id="order-messages-title">Messages</h2></div>
        <div class="stack">
            @if ($order->comment)
                <div><p class="label">To the store</p><p class="note prewrap">{{ $order->comment }}</p></div>
            @endif
            @if ($order->courier_comment)
                <div><p class="label">To the courier</p><p class="note prewrap">{{ $order->courier_comment }}</p></div>
            @endif
        </div>
    </section>
@endif
