{{-- The order's products, then its totals as the table's foot so each amount sits in the Total
     column. A line keeps the photo, name and SKU it was sold with; a line whose product still
     exists opens that product, while a custom line or a deleted product stays the name it was
     sold as. Under the table, the fees taken from the order, when any are known, then the messages
     the customer wrote at checkout. --}}
@php
    $media = app(\App\Support\Media\MediaCache::class);
    $publicDisk = \Illuminate\Support\Facades\Storage::disk('public');
    $courierLabel = $order->courier_label;
@endphp
<section class="sheet sheet--flush" aria-labelledby="order-products-title" data-panel="lines">
    <div class="sheet__head"><h2 class="sheet__title" id="order-products-title">Products</h2></div>
    @if ($order->products->isEmpty())
        <p class="note oview__none">No products on this order.</p>
    @endif
    <div class="tscroll">
        <table class="table otable">
            <caption class="sr-only">Products</caption>
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="num">Price</th>
                    <th class="num">Quantity</th>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($order->products as $item)
                    <tr class="oline-ro" data-line="{{ (int) $item->id }}">
                        <td>
                            <div class="pname">
                                {{-- Once the photo it was sold with is deleted from the library, the blank tile stands in. --}}
                                @if ($item->image && $publicDisk->exists($item->image))
                                    <img class="thumb" src="{{ $media->url($item->image, 'thumb', true) }}" alt="" loading="lazy" decoding="async" width="36" height="36">
                                @else
                                    <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                @endif
                                <span class="pname__text">
                                    @if ($item->product)
                                        <a class="oname" href="{{ route('admin.products.edit', $item->product_id) }}">{{ $item->name }}</a>
                                    @else
                                        <span class="oname">{{ $item->name }}</span>
                                    @endif
                                    <span class="osub">
                                        @if ($item->variant_label)<span class="note">{{ $item->variant_label }}</span>@endif
                                        @if ($item->sku)<span class="note mono">{{ $item->sku }}</span>@endif
                                        @if ($item->is_custom)<x-ui.badge state="warn">Custom</x-ui.badge>@endif
                                    </span>
                                </span>
                            </div>
                        </td>
                        <td class="num" data-label="Price"><span class="mono">{{ $order->money($item->price) }}</span></td>
                        <td class="num" data-label="Quantity"><span class="mono">{{ $item->quantity }}</span></td>
                        <td class="num" data-label="Total"><span class="mono">{{ $order->money($item->price * $item->quantity) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="otot" data-panel="totals">
                <tr data-total="sub_total">
                    <th scope="row" colspan="3">Sub-total</th>
                    <td class="num"><span class="mono">{{ $order->money($order->subtotal) }}</span></td>
                </tr>
                <tr data-total="shipping">
                    <th scope="row" colspan="3">Shipping @if ($courierLabel)({{ $courierLabel }})@endif</th>
                    <td class="num"><span class="mono">{{ $order->shipping_cost > 0 ? $order->money($order->shipping_cost) : 'Free' }}</span></td>
                </tr>
                {{-- The coupon from its own columns, then whatever else the totals saved at checkout
                     (store credit, and any total an extension adds). --}}
                @foreach ($order->adjustmentLines() as $line)
                    <tr data-total="{{ $line['code'] }}">
                        <th scope="row" colspan="3">{{ $line['label'] }}</th>
                        <td class="num"><span class="mono">{{ $line['amount'] < 0 ? '-' : '' }}{{ $order->money(abs($line['amount'])) }}</span></td>
                    </tr>
                @endforeach
                <tr data-total="total">
                    <th scope="row" colspan="3">Total</th>
                    <td class="num"><span class="mono">{{ $order->money($order->total) }}</span></td>
                </tr>
            </tfoot>
        </table>
    </div>
    {{-- Fees and charges: what the payment provider and the courier took. Not a cost of sale,
         which would include the cost of the goods; lines record a unit cost only from the release
         that added it, so it is not shown here yet. They sit under
         the total and never inside it: integrations read the total as what the customer owed and
         work out margin from these separately. A missing figure means not known yet (a payment
         fee before settlement, a courier's charge before booking); zero means nothing to pay. --}}
    @php
        $hasFees = $order->payment_fee !== null || $order->shipping_cost_actual !== null;
        $knownFees = (float) ($order->payment_fee ?? 0) + (float) ($order->shipping_cost_actual ?? 0);
        $allFeesIn = $order->payment_fee !== null && $order->shipping_cost_actual !== null;
    @endphp
    @if ($hasFees)
        <dl class="ofigs" aria-label="Fees and charges" data-fees>
            <div>
                <dt>Payment fee</dt>
                <dd class="mono">@if ($order->payment_fee !== null)-{{ $order->money($order->payment_fee) }}@else<span class="note">awaiting settlement</span>@endif</dd>
            </div>
            <div>
                <dt>Shipping cost @if ($order->shipping_courier_name)({{ $order->shipping_courier_name }})@endif</dt>
                <dd class="mono">@if ($order->shipping_cost_actual !== null)-{{ $order->money($order->shipping_cost_actual) }}@else<span class="note">awaiting booking</span>@endif</dd>
            </div>
            {{-- "Net so far" while a figure is still missing: "after fees" would claim a number nobody has yet. --}}
            <div>
                <dt>{{ $allFeesIn ? 'Net after fees' : 'Net so far' }}</dt>
                <dd class="mono">{{ $order->money($order->total - $knownFees) }}</dd>
            </div>
        </dl>
    @endif
    @if ($order->comment || $order->courier_comment)
        <div class="onotes" data-part="messages">
            @if ($order->comment)
                <div><p class="label">To the store</p><p class="note prewrap">{{ $order->comment }}</p></div>
            @endif
            @if ($order->courier_comment)
                <div><p class="label">To the courier</p><p class="note prewrap">{{ $order->courier_comment }}</p></div>
            @endif
        </div>
    @endif
</section>
