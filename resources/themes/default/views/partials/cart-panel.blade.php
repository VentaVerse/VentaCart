{{-- The cart panel, from the right: drawn from cart.mini and every cart write's answer. --}}
@php
    $vPanelCheckout = auth('customer')->check() ? route('checkout.index') : route('customer.login', ['redirect' => 'checkout']);
@endphp
<div class="cart-panel-root" data-cart-panel x-data="cartPanel({{ Js::from(['count' => (int) ($cartCount ?? 0), 'checkoutUrl' => $vPanelCheckout]) }})">
    <dialog class="cart-panel" id="cart-panel" aria-labelledby="cart-panel-title" @cancel.prevent="close()" @click="backdrop($event)" @keydown.tab="trap($event)">
        <div class="cart-panel-head">
            <h2 id="cart-panel-title" tabindex="-1" data-panel-title>Your cart <span x-show="itemCount > 0" x-text="'(' + itemCount + ')'"></span></h2>
            <button class="icon-btn" type="button" aria-label="Close cart" @click="close()"><svg class="i" aria-hidden="true"><use href="#i-x"/></svg></button>
        </div>

        <div class="cart-panel-body" data-panel-body :aria-busy="loaded ? 'false' : 'true'">
            <template x-if="loaded && !lines.length">
                <div class="cart-panel-empty">
                    <span class="cart-panel-empty-ic"><svg class="i" aria-hidden="true"><use href="#i-bag"/></svg></span>
                    <p>Your cart is empty</p>
                    <button class="btn btn-dark" type="button" data-fk="shop" @click="close()">Continue shopping</button>
                </div>
            </template>

            <template x-if="lines.length && !(groups && groups.length)">
                <ul class="cart-panel-list">
                    <template x-for="line in panelLines" :key="line.id">
                        @include('cart.partials.panel-line')
                    </template>
                </ul>
            </template>

            {{-- Lines grouped by an extension, each group under its own header. --}}
            <template x-if="lines.length && groups && groups.length">
                <div>
                    <template x-for="group in shownGroups()" :key="group.key">
                        <section class="cart-panel-group" :aria-label="groupTitle(group) || 'Items'">
                            <template x-if="groupTitle(group)">
                                <h3 class="cart-panel-group-title">
                                    <template x-if="group.image"><img class="cart-panel-group-logo" :src="group.image" alt="" x-on:error="$el.hidden = true" width="28" height="28" loading="lazy"></template>
                                    <template x-if="group.url"><a :href="group.url" x-text="groupTitle(group)"></a></template>
                                    <template x-if="!group.url"><span x-text="groupTitle(group)"></span></template>
                                </h3>
                            </template>
                            <ul class="cart-panel-list">
                                <template x-for="line in panelLinesOf(group)" :key="line.id">
                                    @include('cart.partials.panel-line')
                                </template>
                            </ul>
                        </section>
                    </template>
                </div>
            </template>
        </div>

        <div class="cart-panel-foot" x-show="lines.length" x-cloak>
            <dl class="cart-panel-sum"><dt>Subtotal</dt><dd x-text="money(subtotal)"></dd></dl>
            <div class="cart-panel-btns">
                <a class="btn btn-ghost" href="{{ route('cart.index') }}" data-busy-link>View cart</a>
                <a class="btn btn-primary" href="{{ $vPanelCheckout }}" data-fk="checkout" :aria-disabled="canCheckout ? 'false' : 'true'" @click="checkout($event)" x-text="count ? 'Checkout (' + count + ')' : 'Checkout'">Checkout</a>
            </div>
        </div>
    </dialog>
    <p class="sr" role="status" aria-live="polite" x-text="live"></p>
</div>
