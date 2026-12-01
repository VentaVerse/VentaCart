{{-- The order list: search, the status filter and the placed date range, the table with each
     row's menu, and the pager. Shows no email or telephone. Each row says where the order came
     from: the storefront, or the admin, where staff added it. Edit and Delete show only to an
     admin who may use them, and Delete asks first through the kit's confirm. --}}
@php
    $list = route('admin.orders.index');
    $status = (string) request('order_status_id', '');
    $filtered = request()->filled('search') || $status !== '' || $from !== null || $to !== null || request()->filled('store_id');
    $total = $orders->total();
    $firstUse = $total === 0 && ! $filtered;
    $mayCreate = \Illuminate\Support\Facades\Gate::allows('orders.create');
    $mayEdit = \Illuminate\Support\Facades\Gate::allows('orders.edit');
    $mayDelete = \Illuminate\Support\Facades\Gate::allows('orders.delete');
    $tones = \App\Support\OrderStatusTone::class;
@endphp
<x-admin.page title="Orders" :styles="['resources/css/pages/orders.css']">
    @if ($mayCreate)
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">New order</x-ui.button>
        </x-slot:actions>
    @endif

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
                <label class="lfilter lfilter--date">
                    <span class="lfilter__label">From</span>
                    <input class="input" type="date" name="from" value="{{ $from }}">
                </label>
                <label class="lfilter lfilter--date">
                    <span class="lfilter__label">To</span>
                    <input class="input" type="date" name="to" value="{{ $to }}">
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
            <x-ui.empty icon="receipt" title="No orders" :line="$filtered ? 'No order matches these filters.' : 'Orders placed on the storefront, or added here, are listed here.'">
                @if ($filtered)
                    <x-ui.button :href="$list">Clear filters</x-ui.button>
                @elseif ($mayCreate)
                    <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">New order</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Orders" class="table-orders">
            <x-slot:head>
                <tr>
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
                @endphp
                <tr data-order="{{ $id }}">
                    <td>
                        <a class="rowlink mono" href="{{ $view }}">#{{ $id }}</a>
                        <span class="osource">{{ $order->created_by !== null || $order->created_by_name !== null ? 'Admin' : 'Storefront' }}</span>
                    </td>
                    <td>{{ trim($order->first_name.' '.$order->last_name) }}</td>
                    <td class="hide-phone"><span class="mono">{{ $order->created_at?->format('Y-m-d H:i') }}</span></td>
                    <td class="num"><span class="mono">{{ store_money($order->total) }}</span></td>
                    <td class="col-status">
                        <x-ui.badge :state="$tones::state($statusName)">{{ $statusName ?? 'No status' }}</x-ui.badge>
                    </td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for order #'.$id" :id="'order-menu-'.$id">
                            <x-ui.menu-item icon="eye" :href="$view">View</x-ui.menu-item>
                            @if ($mayEdit)
                                <x-ui.menu-item icon="pencil" :href="route('admin.orders.edit', $order)">Edit</x-ui.menu-item>
                            @endif
                            @if ($mayDelete)
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.orders.destroy', $order) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete order #'.$id.'?'"
                                        data-confirm-text="This permanently removes the order and its history. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$orders" :default="20" param="per" />
    @endif
</x-admin.page>
