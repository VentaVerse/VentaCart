{{-- The store's couriers: who carries orders, and the page a tracking number links to. Used by
     the order form, the fulfillment queue's manual shipments and the shopper's tracking link.
     Each courier with its tracking link template, its place in the order and whether it is
     active, and a row menu with Edit and Delete behind the kit's confirm. --}}
@php
    $total = $couriers->count();
    $line = match ($total) { 0 => null, 1 => '1 courier.', default => $total.' couriers.' };
@endphp
<x-admin.page title="Couriers" :line="$line" :styles="['resources/css/pages/orders.css']">
    @if ($total > 0)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.shipping-couriers.create')">New courier</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Couriers">
            <x-ui.empty icon="truck" title="No couriers yet" line="Orders cannot carry a tracking link until a courier exists.">
                <x-ui.button variant="primary" icon="plus" :href="route('admin.shipping-couriers.create')">New courier</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Couriers" class="table-couriers">
            <x-slot:head>
                <tr>
                    <th>Courier</th>
                    <th class="hide-phone">Tracking link</th>
                    <th class="num hide-phone">Order</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($couriers as $courier)
                @php $edit = route('admin.shipping-couriers.edit', $courier); @endphp
                <tr data-courier="{{ $courier->id }}" @class(['is-off' => ! $courier->is_active])>
                    <td>
                        <a class="rowlink" href="{{ $edit }}">{{ $courier->name }}</a>
                        @if ($courier->tracking_url)
                            <span class="rowsub mono phone-only courier-url">{{ $courier->tracking_url }}</span>
                        @endif
                    </td>
                    <td class="hide-phone">
                        @if ($courier->tracking_url)
                            <span class="mono courier-url" title="{{ $courier->tracking_url }}">{{ $courier->tracking_url }}</span>
                        @else
                            <span class="rowsub">None</span>
                        @endif
                    </td>
                    <td class="num hide-phone"><span class="mono">{{ $courier->sort_order }}</span></td>
                    <td class="col-status"><x-ui.badge :state="$courier->is_active ? 'good' : 'neutral'">{{ $courier->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$courier->name" :id="'courier-menu-'.$courier->id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.shipping-couriers.destroy', $courier) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete '.$courier->name.'?'"
                                    data-confirm-text="This cannot be undone. Orders that already carry its tracking links keep them."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
