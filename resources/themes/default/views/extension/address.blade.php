{{-- One of the customer's addresses, printed as text. --}}
<address class="ext-address">
    <b>{{ trim(($address->first_name ?? '') . ' ' . ($address->last_name ?? '')) }}</b>
    @if ($address->company)<span>{{ $address->company }}</span>@endif
    <span>{{ collect([$address->address_1, $address->address_2])->filter()->implode(', ') }}</span>
    <span>{{ collect([$address->barangay, $address->district, $address->city])->filter()->implode(', ') }}</span>
    <span>{{ collect([$address->state, $address->postcode])->filter()->implode(' ') }}</span>
    @if ($address->country)<span>{{ $address->country }}</span>@endif
    @if ($address->telephone_display ?? $address->telephone)<span>{{ $address->telephone_display ?? $address->telephone }}</span>@endif
</address>
