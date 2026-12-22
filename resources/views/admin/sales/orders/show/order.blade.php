{{-- The order at a glance: what the customer paid, how they paid it, with the payment
     provider's reference, and the shipping method. --}}
<section class="sheet" aria-labelledby="order-facts-title" data-panel="order">
    <div class="sheet__head"><h2 class="sheet__title" id="order-facts-title">Order</h2></div>
    <dl class="figs ofacts">
        <div class="ofacts__total"><dt>Total</dt><dd class="mono">{{ $order->money($order->total) }}</dd></div>
        @if ($order->payment_method_label !== '' || $order->payment_reference)
            <div data-part="payment">
                <dt>Payment method</dt>
                <dd>{{ $order->payment_method_label !== '' ? $order->payment_method_label : 'Not recorded' }}</dd>
                @if ($order->payment_reference)<dd class="mono ofacts__sub">{{ $order->payment_reference }}</dd>@endif
            </div>
        @endif
        @if ($order->courier_label)
            <div><dt>Shipping</dt><dd>{{ $order->courier_label }}</dd></div>
        @endif
    </dl>
</section>
