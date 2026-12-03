{{-- The abandoned carts: carts with items left quiet for over an hour. Two figures (how many, and
     the value sitting in them), a search by customer name or email with the guest or registered
     filter, then each cart with its customer, item count, total and how long it has been quiet,
     its row menu (View, Delete behind the kit's confirm), and the pager. Deleting every guest cart
     or every cart sits in the header's overflow menu, behind a confirm. On a phone each cart is a
     card. --}}
@php
    $list = route('admin.abandoned-carts.index');
    $search = is_string(request('search')) ? request('search') : '';
    $type = in_array(request('type'), ['registered', 'guest'], true) ? request('type') : '';
    $filtered = $search !== '' || $type !== '';
    $total = $carts->total();
@endphp
<x-abandoned-carts::space title="Abandoned carts" active="carts" line="Carts with items in them, quiet for over an hour.">
    @if ($totalAbandoned > 0)
        <x-slot:actions>
            <x-ui.row-menu label="More for abandoned carts" id="carts-more">
                <form method="POST" action="{{ route('admin.abandoned-carts.mass-delete') }}">
                    @csrf
                    <input type="hidden" name="type" value="guest">
                    <x-ui.menu-item icon="trash" type="submit" danger
                        data-confirm="Delete every guest cart?"
                        data-confirm-text="Every abandoned guest cart is deleted. This cannot be undone."
                        data-confirm-label="Delete guest carts">Delete all guest carts</x-ui.menu-item>
                </form>
                <form method="POST" action="{{ route('admin.abandoned-carts.mass-delete') }}">
                    @csrf
                    <input type="hidden" name="type" value="all">
                    <x-ui.menu-item icon="trash" type="submit" danger
                        data-confirm="Delete every abandoned cart?"
                        data-confirm-text="Every abandoned cart, guest or registered, is deleted. This cannot be undone."
                        data-confirm-label="Delete all">Delete all carts</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        </x-slot:actions>
    @endif

    <div class="set-wide">
        <div class="stats">
            <x-ui.stat-tile label="Abandoned carts" :value="number_format($totalAbandoned)" />
            <x-ui.stat-tile label="Value in them" :value="store_money($totalValue)" />
        </div>

        <div class="ltools mk-gap">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Abandoned carts">
                <x-ui.page-size-kept :default="25" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search carts</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Customer name or email" maxlength="200">
                </label>
                <label class="lfilter">
                    <span class="sr-only">Customer</span>
                    <select class="select" name="type" data-list-filter="type">
                        <option value="">Guests and customers</option>
                        <option value="registered" @selected($type === 'registered')>Registered customers</option>
                        <option value="guest" @selected($type === 'guest')>Guests</option>
                    </select>
                </label>
                <x-ui.button type="submit">Filter</x-ui.button>
            </form>
            @if ($filtered && $total > 0)
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear filters</x-ui.button>
            @endif
        </div>

        @if ($total === 0)
            <section class="sheet" aria-label="Abandoned carts">
                @if ($filtered)
                    <x-ui.empty icon="search" title="No carts match" line="Try another name, email or customer type.">
                        <x-ui.button :href="$list">Clear filters</x-ui.button>
                    </x-ui.empty>
                @else
                    <x-ui.empty icon="cart" title="No abandoned carts" line="A cart shows up here once it has sat with items in it for an hour." />
                @endif
            </section>
        @else
            <x-ui.table caption="Abandoned carts" phone="cards" class="table-marketing table-carts">
                <x-slot:head>
                    <tr>
                        <th>Customer</th>
                        <th class="num">Items</th>
                        <th class="num">Total</th>
                        <th class="col-date">Quiet for</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </x-slot:head>
                @foreach ($carts as $cart)
                    @php
                        $cid = (int) $cart->id;
                        $show = route('admin.abandoned-carts.show', $cart);
                        $who = $cart->customer ? trim($cart->customer->first_name.' '.$cart->customer->last_name) : 'Guest';
                    @endphp
                    <tr data-cart="{{ $cid }}">
                        <td class="is-wide" data-label="Customer">
                            <a class="rowlink" href="{{ $show }}">{{ $who }}</a>
                            @if ($cart->customer)<span class="rowsub mk-wrap">{{ $cart->customer->email }}</span>@else<span class="rowsub">Cart <span class="mono">{{ $cid }}</span></span>@endif
                        </td>
                        <td class="num" data-label="Items"><span class="mono">{{ number_format($cart->items->count()) }}</span></td>
                        <td class="num" data-label="Total"><span class="mono">{{ store_money($cart->total) }}</span></td>
                        <td class="col-date" data-label="Quiet for"><span title="{{ $cart->updated_at->format('Y-m-d H:i') }}">{{ $cart->updated_at->diffForHumans(null, true) }}</span></td>
                        <td class="col-menu" data-label="">
                            <x-ui.row-menu :label="'Actions for the cart of '.$who" :id="'cart-menu-'.$cid">
                                <x-ui.menu-item icon="eye" :href="$show">View</x-ui.menu-item>
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.abandoned-carts.destroy', $cart) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        data-confirm="Delete this cart?"
                                        data-confirm-text="The cart and its items are deleted. This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            </x-ui.row-menu>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pager :paginator="$carts" :default="25" param="per" />
        @endif
    </div>
</x-abandoned-carts::space>
