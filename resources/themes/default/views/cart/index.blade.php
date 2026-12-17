<x-store-layout title="Cart">
    @php
        // Each line's picture as a sized copy from the image cache.
        $vItems = $items->map(fn ($item) => array_merge($item->toArray(), [
            'thumb' => \App\Support\Images\ImageCache::url($item->image, 'cart'),
        ]))->values();
        $vBlocked = count($outOfStockIds) + count($unavailableIds) > 0;
    @endphp

    @include('partials.crumbs', ['vCrumbs' => [['Cart', null]]])

    <section class="cat-hero">
        <div class="wrap"><h1>Your cart</h1></div>
    </section>

    <div class="wrap">
        @if ($items->isEmpty())
            <div class="empty cart-empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-bag"/></svg></span>
                <h2>Your cart is empty</h2>
                <p>Find something you like and add it here.</p>
                <a class="btn btn-primary" href="{{ route('home') }}">Start shopping <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
            </div>
        @else
            <div class="cart" x-data="cartPage({{ Js::from($vItems) }}, {{ (float) $subtotal }}, {{ Js::from($outOfStockIds) }}, {{ Js::from($unavailableIds) }}@if ($cartGroups), {{ Js::from($cartGroups) }}@endif)">
                <div class="cart-lines">
                    @if ($hasUnavailable)
                        <p class="notice notice-error"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> Some items are no longer available. Please remove them before checking out.</p>
                    @endif
                    @if ($hasOutOfStock)
                        <p class="notice notice-error"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> Some items are sold out or have fewer left than you asked for. Please change or remove them before checking out.</p>
                    @endif
                    <p class="notice notice-error" x-cloak x-show="stockWarning" x-text="stockWarning" role="alert"></p>

                    @if ($cartGroups)
                        {{-- Lines grouped by an extension, each group under its own header. --}}
                        <template x-for="group in shownGroups()" :key="group.key">
                            <section class="cart-group" :aria-label="groupTitle(group) || 'Items'">
                                <h2 class="cart-group-title" x-show="groupTitle(group)">
                                    <template x-if="group.url"><a :href="group.url" x-text="groupTitle(group)"></a></template>
                                    <template x-if="!group.url"><span x-text="groupTitle(group)"></span></template>
                                </h2>
                                <ul class="cart-list">
                                    <template x-for="item in linesOf(group)" :key="item.id">
                                        @include('cart.partials.line')
                                    </template>
                                </ul>
                                <template x-if="group.shipping">
                                    <div class="cart-group-ship">
                                        <p><span x-text="group.shipping.label || 'Shipping'"></span> <b x-show="group.shipping.amount !== null" x-text="money(group.shipping.amount || 0)"></b></p>
                                        <p class="cart-group-note" x-show="group.shipping.note" x-text="group.shipping.note"></p>
                                    </div>
                                </template>
                            </section>
                        </template>
                    @else
                        <ul class="cart-list">
                            <template x-for="item in items" :key="item.id">
                                @include('cart.partials.line')
                            </template>
                        </ul>
                    @endif
                    <a class="more cart-continue" href="{{ route('home') }}"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg> Continue shopping</a>
                </div>

                <aside class="cart-summary" aria-label="Order summary">
                    <h2>Order summary</h2>
                    <dl>
                        <div><dt>Subtotal</dt><dd x-text="money(subtotal)">{{ money($subtotal) }}</dd></div>
                        <div><dt>Shipping</dt><dd>Worked out at checkout</dd></div>
                        <div class="cart-sum-total"><dt>Total</dt><dd x-text="money(subtotal)">{{ money($subtotal) }}</dd></div>
                    </dl>
                    <template x-if="outOfStockIds.length + unavailableIds.length > 0">
                        <button class="btn btn-primary btn-block" type="button" disabled>Checkout</button>
                    </template>
                    <template x-if="outOfStockIds.length + unavailableIds.length === 0">
                        <a class="btn btn-primary btn-block" href="{{ auth('customer')->check() ? route('checkout.index') : route('customer.login', ['redirect' => 'checkout']) }}">
                            Checkout <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg>
                        </a>
                    </template>
                    @guest('customer')
                        <p class="cart-note">You will sign in or create an account before paying.</p>
                    @endguest
                </aside>
            </div>
        @endif
    </div>
</x-store-layout>
