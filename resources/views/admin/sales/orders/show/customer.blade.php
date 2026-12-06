{{-- Who bought: the name with the customer group it was priced for, then how to reach them. A
     customer account that still exists, and that this admin may view, gets a View profile button. --}}
@php
    $customerUrl = $order->customer && \Illuminate\Support\Facades\Gate::allows('customers.view')
        ? route('admin.customers.edit', $order->customer) : null;
@endphp
<section class="sheet" aria-labelledby="order-customer-title" data-panel="customer">
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-customer-title">Customer</h2>
        @if ($customerUrl)
            <span class="sheet__tools"><x-ui.button size="row" :href="$customerUrl">View profile</x-ui.button></span>
        @endif
    </div>
    <div class="owho">
        <p class="owho__name">
            <strong>{{ trim($order->first_name.' '.$order->last_name) }}</strong>
            @if ($order->customer_group_name)<x-ui.badge data-customer-group>{{ $order->customer_group_name }}</x-ui.badge>@endif
        </p>
        @if ($order->email)<p class="note"><a class="ocard__link" href="mailto:{{ $order->email }}">{{ $order->email }}</a></p>@endif
        @if ($order->phone)<p class="note mono">{{ $order->phone }}</p>@endif
    </div>
</section>
