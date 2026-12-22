{{-- The order list: search, the status filter, the table with each row's menu, and the pager.
     Shows no email or telephone. Under each order number sits where the order came from: the
     storefront, or Manual for an order staff added here. New order, Edit and Delete show to every
     reader (a change without Read/Write is refused), and Delete asks first through the kit's
     confirm. Ticked rows get the kit's bulk bar: Change status opens a window whose fields ride
     on the bulk form with the ticks, and Delete asks first. --}}
@php
    $list = route('admin.orders.index');
    $status = (string) request('order_status_id', '');
    $filtered = request()->filled('search') || $status !== '' || request()->filled('store_id');
    $total = $orders->total();
    $firstUse = $total === 0 && ! $filtered;
    $line = $filtered || $total === 0 ? null : ($total === 1 ? '1 order.' : number_format($total).' orders.');
    $tones = \App\Support\OrderStatusTone::class;
    $bulkForm = 'orders-bulk';
@endphp
<x-admin.page title="Orders" :line="$line" :styles="['resources/css/pages/orders.css']">
    <x-slot:actions>
        <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">New order</x-ui.button>
    </x-slot:actions>

    @unless ($firstUse)
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Orders">
                <x-ui.page-size-kept :default="20" param="per" />
                @if (request()->filled('store_id'))
                    <input type="hidden" name="store_id" value="{{ request('store_id') }}">
                @endif
                <label class="lsearch">
                    <span class="sr-only">Search orders</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ request('search') }}" placeholder="Number, name, email or tracking" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Status</span>
                    <select class="select" name="order_status_id">
                        <option value="">Every status</option>
                        <option value="missing" @selected($status === 'missing')>No status</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->id }}" @selected($status === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            {{-- With no rows the empty state offers Clear filters instead. --}}
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>
    @endunless

    @if ($total === 0)
        <section class="sheet" aria-label="Orders">
            <x-ui.empty icon="receipt" title="No orders" :line="$filtered ? 'Nothing matches these filters.' : null">
                @if ($filtered)
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                @else
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">New order</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <form id="{{ $bulkForm }}" method="POST" action="{{ route('admin.orders.bulk-status') }}">@csrf</form>
        <x-ui.table caption="Orders" class="table-orders">
            <x-slot:bulk>
                <x-ui.bulk-bar>
                    <x-ui.button size="row" data-open="orders-bulk-status">Change status</x-ui.button>
                    <x-ui.button size="row" variant="danger" type="submit" :form="$bulkForm" :formaction="route('admin.orders.bulk-delete')" formnovalidate
                        data-confirm="Delete the selected orders?"
                        data-confirm-text="Their history goes with them. Stock and store credit come back as when you delete one order. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.button>
                </x-ui.bulk-bar>
            </x-slot:bulk>
            <x-slot:head>
                <tr>
                    <th class="col-check"><label class="checkcell"><x-ui.checkbox bare label="Select every order on this page" data-all-check /></label></th>
                    <th>Order</th>
                    <th>Customer</th>
                    <th class="hide-phone">Placed</th>
                    <th class="num">Total</th>
                    <th class="col-status">Status</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($orders as $order)
                @php
                    $id = (int) $order->id;
                    $view = route('admin.orders.show', $order);
                    $statusName = $order->order_status_name;
                    $customer = trim($order->first_name.' '.$order->last_name) ?: 'Guest';
                @endphp
                <tr data-order="{{ $id }}">
                    <td class="col-check"><label class="checkcell"><x-ui.checkbox bare name="ids[]" :value="$id" :label="'Select order #'.$id" :form="$bulkForm" data-row-check /></label></td>
                    <td>
                        <a class="rowlink mono" href="{{ $view }}">#{{ $id }}</a>
                        <span class="orow__sub">{{ $order->created_by !== null || $order->created_by_name !== null ? 'Manual' : 'Storefront' }}</span>
                    </td>
                    <td class="orow__who">{{ $customer }}</td>
                    <td class="hide-phone"><span class="mono">{{ $order->created_at?->format('Y-m-d H:i') }}</span></td>
                    <td class="num"><span class="mono">{{ $order->money($order->total) }}</span></td>
                    <td class="col-status">
                        <x-ui.badge :state="$tones::state($statusName)">{{ $statusName ?? 'No status' }}</x-ui.badge>
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for order #'.$id" :id="'order-menu-'.$id">
                            <x-ui.menu-item icon="eye" :href="$view">View</x-ui.menu-item>
                            <x-ui.menu-item icon="pencil" :href="route('admin.orders.edit', $order)">Edit</x-ui.menu-item>
                            <hr class="menu__sep">
                            <form method="POST" action="{{ route('admin.orders.destroy', $order) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.menu-item icon="trash" type="submit" danger
                                    :data-confirm="'Delete order #'.$id.'?'"
                                    data-confirm-text="Its history goes with it. This cannot be undone."
                                    data-confirm-label="Delete">Delete</x-ui.menu-item>
                            </form>
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$orders" :default="20" param="per" />

        <x-ui.modal id="orders-bulk-status" title="Change status">
            <div class="stack">
                <x-ui.field for="orders-bulk-status-select" label="Status" required>
                    <select class="select" id="orders-bulk-status-select" name="order_status_id" form="{{ $bulkForm }}" required>
                        <option value="">Choose</option>
                        @foreach ($statuses as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                </x-ui.field>
                <x-ui.field for="orders-bulk-status-note" label="Note">
                    <textarea class="input textarea" id="orders-bulk-status-note" name="comment" form="{{ $bulkForm }}" rows="2" maxlength="5000"></textarea>
                </x-ui.field>
                <div class="checks">
                    <label class="checkline">
                        <input class="check" type="checkbox" name="notify_customer" value="1" form="{{ $bulkForm }}">
                        <span>Email the customer</span>
                    </label>
                </div>
            </div>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button variant="primary" type="submit" :form="$bulkForm" :formaction="route('admin.orders.bulk-status')">Change status</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    @endif
</x-admin.page>
