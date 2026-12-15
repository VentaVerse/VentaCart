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
            <div class="cart" x-data="cartPage({{ Js::from($vItems) }}, {{ (float) $subtotal }}, {{ Js::from($outOfStockIds) }}, {{ Js::from($unavailableIds) }})">
                <div class="cart-lines">
                    @if ($hasUnavailable)
                        <p class="notice notice-error"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> Some items are no longer available. Please remove them before checking out.</p>
                    @endif
                    @if ($hasOutOfStock)
                        <p class="notice notice-error"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> Some items are sold out or have fewer left than you asked for. Please change or remove them before checking out.</p>
                    @endif
                    <p class="notice notice-error" x-cloak x-show="stockWarning" x-text="stockWarning" role="alert"></p>

                    <ul class="cart-list">
                        <template x-for="item in items" :key="item.id">
                            <li class="cart-line" x-show="!item._removed">
                                <a class="cart-thumb" :href="item.product ? '/product/' + item.product.slug : '#'" tabindex="-1" aria-hidden="true">
                                    <template x-if="item.thumb"><img :src="item.thumb" alt="" loading="lazy"></template>
                                    <template x-if="!item.thumb"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></template>
                                </a>
                                <div class="cart-info">
                                    <a class="cart-name" :href="item.product ? '/product/' + item.product.slug : '#'" x-text="item.name"></a>
                                    <p class="cart-variant" x-show="item.variant_label" x-text="item.variant_label"></p>
                                    <p class="cart-unit"><span x-text="money(parseFloat(item.price))"></span> each</p>
                                    <p class="cart-flag" x-show="outOfStockIds.includes(item.id)">Sold out or not enough left</p>
                                    <p class="cart-flag" x-show="unavailableIds.includes(item.id)">No longer available</p>
                                </div>
                                <div class="qty qty-sm">
                                    <button type="button" @click="decrement(item)" aria-label="Decrease quantity"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
                                    <input type="number" min="1" inputmode="numeric" :value="item.quantity" @change="setQty(item, $event.target.value)" :aria-label="'Quantity of ' + item.name">
                                    <button type="button" @click="increment(item)" aria-label="Increase quantity"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
                                </div>
                                <p class="cart-total" x-text="money(item.price * item.quantity)"></p>
                                <button class="cart-remove" type="button" @click="removeItem(item)" :aria-label="'Remove ' + item.name"><svg class="i" aria-hidden="true"><use href="#i-trash"/></svg></button>
                            </li>
                        </template>
                    </ul>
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
