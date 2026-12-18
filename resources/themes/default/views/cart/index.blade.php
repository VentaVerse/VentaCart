<x-store-layout title="Cart">
    @include('partials.crumbs', ['vCrumbs' => [['Cart', null]]])

    <section class="cat-hero">
        <div class="wrap"><h1>Your cart</h1></div>
    </section>

    <div class="wrap">
        @if (session('error'))
            <p class="notice notice-error cart-flash" role="alert"><svg class="i" aria-hidden="true"><use href="#i-alert"/></svg> {{ session('error') }}</p>
        @endif

        @if ($items->isEmpty())
            <div class="empty cart-empty">
                <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-bag"/></svg></span>
                <h2>Your cart is empty</h2>
                <p>Find something you like and add it here.</p>
                <a class="btn btn-primary" href="{{ route('home') }}">Start shopping <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
            </div>
        @else
            @php
                $vCheckoutUrl = auth('customer')->check() ? route('checkout.index') : route('customer.login', ['redirect' => 'checkout']);
            @endphp
            <div x-data="cartPage({{ Js::from(['lines' => $cartLines, 'subtotal' => $subtotal, 'groups' => $cartGroups, 'checkoutUrl' => $vCheckoutUrl]) }})">
                <div class="cart">
                    <div class="cart-lines">
                        <p class="notice notice-error" x-cloak x-show="stockWarning" x-text="stockWarning" role="alert"></p>

                        <div class="cart-head">
                            <label class="cart-all">
                                <input type="checkbox" data-fk="all" :disabled="tickable.length === 0" x-effect="$el.checked = allChecked; $el.indeterminate = allMixed" @change="toggleAll()">
                                <span>Select all</span>
                            </label>
                        </div>

                        @if ($cartGroups)
                            {{-- Lines grouped by an extension, each group under its own header; a line that cannot be bought stays in its group, at its end. --}}
                            <template x-for="group in shownGroups()" :key="group.key">
                                <section class="cart-group" :aria-label="groupTitle(group) || 'Items'">
                                    <h2 class="cart-group-title" x-show="groupTitle(group)">
                                        <template x-if="groupTickable(group).length">
                                            <label class="cart-check">
                                                <input type="checkbox" x-effect="$el.checked = groupChecked(group); $el.indeterminate = groupMixed(group)" @change="toggleGroup(group)">
                                                <span class="sr" x-text="'Select ' + groupTitle(group)"></span>
                                            </label>
                                        </template>
                                        <template x-if="group.image"><img class="cart-group-logo" :src="group.image" alt="" x-on:error="$el.hidden = true" width="32" height="32" loading="lazy"></template>
                                        <template x-if="group.url"><a :href="group.url" x-text="groupTitle(group)"></a></template>
                                        <template x-if="!group.url"><span x-text="groupTitle(group)"></span></template>
                                    </h2>
                                    <ul class="cart-list">
                                        <template x-for="line in linesOf(group)" :key="line.id">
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
                            <ul class="cart-list" x-show="activeLines.length">
                                <template x-for="line in activeLines" :key="line.id">
                                    @include('cart.partials.line')
                                </template>
                            </ul>
                            <section class="cart-group cart-off" aria-labelledby="cart-off-title" x-cloak x-show="offLines.length">
                                <h2 class="cart-group-title" id="cart-off-title">Unavailable <span x-text="'(' + offLines.length + ')'"></span></h2>
                                <ul class="cart-list">
                                    <template x-for="line in offLines" :key="line.id">
                                        @include('cart.partials.line')
                                    </template>
                                </ul>
                            </section>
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
                        <div class="cart-sum-btn">
                            <button class="btn btn-primary btn-block" type="button" data-fk="checkout" :disabled="!canCheckout" @click="checkout($event)">
                                <span x-text="count ? 'Checkout (' + count + ')' : 'Checkout'">Checkout</span> <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg>
                            </button>
                        </div>
                        @guest('customer')
                            <p class="cart-note">You will sign in or create an account before paying.</p>
                        @endguest
                    </aside>
                </div>

                {{-- On phones: Select all, the total and Checkout under the thumb. --}}
                <div class="cart-bar">
                    <div class="cart-bar-in">
                        <label class="cart-all">
                            <input type="checkbox" data-fk="all-bar" :disabled="tickable.length === 0" x-effect="$el.checked = allChecked; $el.indeterminate = allMixed" @change="toggleAll()">
                            <span>All</span>
                        </label>
                        <p class="cart-bar-total"><span>Total</span> <b x-text="money(subtotal)">{{ money($subtotal) }}</b></p>
                        <button class="btn btn-primary" type="button" data-fk="checkout-bar" :disabled="!canCheckout" @click="checkout($event)">
                            <span x-text="count ? 'Checkout (' + count + ')' : 'Checkout'">Checkout</span> <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg>
                        </button>
                    </div>
                </div>

                @include('cart.partials.variations')

                <p class="sr" role="status" aria-live="polite" x-text="live"></p>
            </div>
        @endif
    </div>
</x-store-layout>
