{{-- One abandoned cart, under a link back to the carts: its items with their prices and the total,
     then who it belongs to (a customer, or a guest's session) and when it was made and last
     touched. Delete sits in the header's overflow menu, behind the kit's confirm. --}}
@php
    $heading = 'Cart '.$cart->id;
    $who = $cart->customer ? trim($cart->customer->first_name.' '.$cart->customer->last_name) : null;
@endphp
<x-abandoned-carts::space :title="$heading" active="carts" :heading="$heading"
    :line="'Quiet for '.$cart->updated_at->diffForHumans(null, true).'.'" :back="['Carts', route('admin.abandoned-carts.index')]">
    <x-slot:actions>
        <x-ui.row-menu label="More actions for this cart" id="cart-more">
            <form method="POST" action="{{ route('admin.abandoned-carts.destroy', $cart) }}">
                @csrf
                @method('DELETE')
                <x-ui.menu-item icon="trash" type="submit" danger
                    data-confirm="Delete this cart?"
                    data-confirm-text="The cart and its items are deleted. This cannot be undone."
                    data-confirm-label="Delete">Delete</x-ui.menu-item>
            </form>
        </x-ui.row-menu>
    </x-slot:actions>

    <div class="set-wide">
        <x-ui.table caption="Items" phone="cards" class="table-marketing table-cart-items">
            <x-slot:head>
                <tr>
                    <th>Product</th>
                    <th>Variant</th>
                    <th class="num">Price</th>
                    <th class="num">Qty</th>
                    <th class="num">Line total</th>
                </tr>
            </x-slot:head>
            @foreach ($cart->items as $item)
                <tr>
                    <td class="is-wide" data-label="Product">
                        {{ $item->name }}
                        @if ($item->sku)<span class="rowsub mono">{{ $item->sku }}</span>@endif
                    </td>
                    <td data-label="Variant">@if (filled($item->variant_label)){{ $item->variant_label }}@else<span class="mk-quiet">None</span>@endif</td>
                    <td class="num" data-label="Price"><span class="mono">{{ number_format((float) $item->price, 2) }}</span></td>
                    <td class="num" data-label="Qty"><span class="mono">{{ $item->quantity }}</span></td>
                    <td class="num" data-label="Line total"><span class="mono">{{ number_format((float) $item->line_total, 2) }}</span></td>
                </tr>
            @endforeach
        </x-ui.table>
        <p class="mk-total"><span>Total</span><span class="mono">{{ store_money($cart->total) }}</span></p>

        <div class="mk-pair mk-gap">
            <section class="sheet card" aria-labelledby="cart-who-title">
                <div class="sheet__head"><h2 class="sheet__title" id="cart-who-title">Customer</h2></div>
                <div class="kvs">
                    @if ($cart->customer)
                        <div class="kv"><span>Name</span><span>{{ $who }}</span></div>
                        <div class="kv"><span>Email</span><span class="mk-wrap">{{ $cart->customer->email }}</span></div>
                        @if ($cart->customer->telephone)
                            <div class="kv"><span>Phone</span><span class="mono">{{ $cart->customer->telephone }}</span></div>
                        @endif
                    @else
                        <div class="kv"><span>Who</span><span>A guest</span></div>
                        <div class="kv"><span>Session</span><span class="mono">{{ \Illuminate\Support\Str::limit((string) $cart->session_id, 18) }}</span></div>
                    @endif
                </div>
            </section>
            <section class="sheet card" aria-labelledby="cart-when-title">
                <div class="sheet__head"><h2 class="sheet__title" id="cart-when-title">Timeline</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Made</span><span class="mono">{{ $cart->created_at->format('Y-m-d H:i') }}</span></div>
                    <div class="kv"><span>Last touched</span><span class="mono">{{ $cart->updated_at->format('Y-m-d H:i') }}</span></div>
                    <div class="kv"><span>Quiet for</span><span>{{ $cart->updated_at->diffForHumans(null, true) }}</span></div>
                </div>
            </section>
        </div>
    </div>
</x-abandoned-carts::space>
