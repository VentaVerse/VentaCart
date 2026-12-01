{{-- Who bought and where it goes: the customer, the billing and shipping addresses, the shipping
     method and the payment method, each as the order holds it. A customer account that still
     exists is a link to it. An order with no billing address of its own bills the shipping
     address. --}}
@php
    $address = function (string $prefix) use ($order): array {
        $place = trim(implode(', ', array_filter([$order->{$prefix.'city'}, $order->{$prefix.'state'}])).' '.($order->{$prefix.'postcode'} ?? ''));
        $country = $order->{$prefix.'country_name'} ?? ($prefix === 'shipping_' ? $order->shippingCountry?->name : $order->billingCountry?->name);

        return array_values(array_filter([
            trim($order->{$prefix.'first_name'}.' '.$order->{$prefix.'last_name'}),
            $order->{$prefix.'address_1'},
            $order->{$prefix.'barangay'},
            $order->{$prefix.'district'},
            $place,
            $country,
            $order->{$prefix.'phone_display'},
        ], fn ($line) => filled($line)));
    };
    $shippingLines = $address('shipping_');
    $billingLines = $order->billing_first_name ? $address('billing_') : [];
    $customerUrl = $order->customer && \Illuminate\Support\Facades\Gate::allows('customers.view')
        ? route('admin.customers.edit', $order->customer) : null;
    $shippingMethod = $order->courier_label;
@endphp
<section class="sheet card" aria-labelledby="order-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-customer-title">Customer</h2></div>
    <p class="note note--ink">@if ($customerUrl)<a href="{{ $customerUrl }}">{{ trim($order->first_name.' '.$order->last_name) }}</a>@else{{ trim($order->first_name.' '.$order->last_name) }}@endif</p>
    @if ($order->customer_group_name)<p class="note" data-customer-group>Customer group <span class="ocard__v">{{ $order->customer_group_name }}</span></p>@endif
    @if ($order->email)<p class="note"><a class="ocard__link" href="mailto:{{ $order->email }}">{{ $order->email }}</a></p>@endif
    @if ($order->phone)<p class="note mono">{{ $order->phone }}</p>@endif
</section>
<section class="sheet card" aria-labelledby="order-billing-title" data-panel="billing">
    <div class="sheet__head"><h2 class="sheet__title" id="order-billing-title">Billing</h2></div>
    @forelse ($billingLines as $line)
        <p class="note">{{ $line }}</p>
    @empty
        <p class="note">Same as shipping</p>
    @endforelse
</section>
<section class="sheet card" aria-labelledby="order-shipping-title" data-panel="shipping">
    <div class="sheet__head"><h2 class="sheet__title" id="order-shipping-title">Shipping</h2></div>
    @forelse ($shippingLines as $line)
        <p class="note">{{ $line }}</p>
    @empty
        <p class="note">No shipping address</p>
    @endforelse
    @if ($shippingMethod)
        <div class="kvs kvs--after"><div class="kv"><span>Method</span><span>{{ $shippingMethod }}</span></div></div>
    @endif
</section>
@if ($order->payment_method_label !== '' || $order->payment_reference)
    <section class="sheet card" aria-labelledby="order-payment-title" data-panel="payment">
        <div class="sheet__head"><h2 class="sheet__title" id="order-payment-title">Payment method</h2></div>
        @if ($order->payment_method_label !== '')<p class="note">{{ $order->payment_method_label }}</p>@endif
        @if ($order->payment_reference)
            <div class="kvs kvs--after"><div class="kv"><span>Reference</span><span class="mono">{{ $order->payment_reference }}</span></div></div>
        @endif
    </section>
@endif
