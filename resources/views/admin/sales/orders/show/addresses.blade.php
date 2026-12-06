{{-- Where it goes and who it bills, side by side, each as the order holds it. An order with no
     billing address of its own bills the shipping address. --}}
@php
    $address = function (string $prefix) use ($order): array {
        $place = trim(implode(', ', array_filter([$order->{$prefix.'city'}, $order->{$prefix.'state'}])).' '.($order->{$prefix.'postcode'} ?? ''));
        $country = $order->{$prefix.'country_name'} ?? ($prefix === 'shipping_' ? $order->shippingCountry?->name : $order->billingCountry?->name);

        return [
            'name' => trim($order->{$prefix.'first_name'}.' '.$order->{$prefix.'last_name'}),
            'lines' => array_values(array_filter([
                $order->{$prefix.'address_1'},
                $order->{$prefix.'barangay'},
                $order->{$prefix.'district'},
                $place,
                $country,
            ], fn ($line) => filled($line))),
            'phone' => $order->{$prefix.'phone_display'},
        ];
    };
    $ship = $address('shipping_');
    $bill = $order->billing_first_name ? $address('billing_') : null;
    $hasShip = filled($ship['name']) || $ship['lines'] !== [] || filled($ship['phone']);
@endphp
<section class="sheet" aria-labelledby="order-addresses-title" data-panel="addresses">
    <div class="sheet__head"><h2 class="sheet__title" id="order-addresses-title">Addresses</h2></div>
    <div class="grid grid--2 oaddr">
        <div data-part="shipping-address">
            <p class="label">Ship to</p>
            @if ($hasShip)
                @if (filled($ship['name']))<p class="note note--ink">{{ $ship['name'] }}</p>@endif
                @foreach ($ship['lines'] as $line)<p class="note">{{ $line }}</p>@endforeach
                @if (filled($ship['phone']))<p class="note mono oaddr__phone">{{ $ship['phone'] }}</p>@endif
            @else
                <p class="note">No shipping address</p>
            @endif
        </div>
        <div data-part="billing">
            <p class="label">Bill to</p>
            @if ($bill)
                @if (filled($bill['name']))<p class="note note--ink">{{ $bill['name'] }}</p>@endif
                @foreach ($bill['lines'] as $line)<p class="note">{{ $line }}</p>@endforeach
                @if (filled($bill['phone']))<p class="note mono oaddr__phone">{{ $bill['phone'] }}</p>@endif
            @else
                <p class="note">Same as shipping</p>
            @endif
        </div>
    </div>
</section>
