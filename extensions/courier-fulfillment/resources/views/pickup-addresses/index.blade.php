{{-- Pickup addresses: where couriers collect parcels. Each address with its lines and its contact,
     the default marked, and a row menu with Edit, Make default and Delete (behind the kit's
     confirm, and only while another address is left). A booking leaves from the default unless
     another is picked in the booking window. --}}
@php
    $count = $addresses->count();
    $line = match ($count) { 0 => 'Where couriers collect parcels.', 1 => '1 address. Bookings leave from the default unless another is picked.', default => $count.' addresses. Bookings leave from the default unless another is picked.' };
@endphp
<x-courier-fulfillment::space title="Pickup addresses" active="pickup-addresses" :line="$line">
    @if ($count > 0)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.fulfillment.pickup-addresses.create')">New pickup address</x-ui.button>
        </x-slot:actions>
    @endif

    {{-- Without the country row nothing can be saved at all; this names the page that fixes it. --}}
    @if ($countryMissing)
        <x-ui.banner state="warn" data-country-missing>
            <strong>Nothing can be saved.</strong> {{ $countryMissingMessage }}
            <x-slot:action>
                <x-ui.button size="row" :href="route('admin.localization.index')">Localization</x-ui.button>
            </x-slot:action>
        </x-ui.banner>
    @endif

    @if ($count === 0)
        <section class="sheet" aria-label="Pickup addresses">
            <x-ui.empty icon="pin" title="No pickup address yet" line="Bookings are refused until parcels have somewhere to leave from.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.fulfillment.pickup-addresses.create')">New pickup address</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Pickup addresses">
            <x-slot:head>
                <tr>
                    <th>Address</th>
                    <th class="hide-phone">Contact</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($addresses as $address)
                @php $edit = route('admin.fulfillment.pickup-addresses.edit', $address); @endphp
                <tr data-pickup="{{ $address->id }}">
                    <td>
                        <a class="rowlink" href="{{ $edit }}">{{ $address->label }}</a>
                        @if ($address->is_default)
                            <x-ui.badge state="good" class="fq-default">Default</x-ui.badge>
                        @endif
                        <span class="rowsub">{{ $address->summary() }}</span>
                        <span class="rowsub phone-only">{{ $address->contact_name }}, <span class="mono">{{ $address->contact_phone }}</span></span>
                    </td>
                    <td class="hide-phone">
                        {{ $address->contact_name }}
                        <span class="rowsub mono">{{ $address->contact_phone }}</span>
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$address->label" :id="'pickup-menu-'.$address->id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            @unless ($address->is_default)
                                <form method="POST" action="{{ route('admin.fulfillment.pickup-addresses.default', $address) }}">
                                    @csrf
                                    <x-ui.menu-item icon="check" type="submit">Make default</x-ui.menu-item>
                                </form>
                            @endunless
                            @if ($count > 1)
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.fulfillment.pickup-addresses.destroy', $address) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$address->label.'?'"
                                        :data-confirm-text="$address->is_default ? 'The oldest remaining address becomes the default.' : 'Bookings already made keep the address they left from.'"
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-courier-fulfillment::space>
