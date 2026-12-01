{{-- The order's money: the shipping charge (filled from the shipping method picked, and editable)
     and the coupon, then the figures they come to. The coupon box shows only while the coupons
     extension is on, since it checks codes; an order's stored discount still counts in the
     figures either way. Other totals the order already carries (store credit) are kept as they
     are and counted in the total. --}}
<section class="sheet" aria-labelledby="order-form-totals-title" data-panel="totals">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-totals-title">Totals</h2></div>
    <div class="mrows">
        <x-ui.field for="f-shipping-cost" label="Shipping">
            <div class="affix">
                @if ($storeSymbol !== '')<span class="affix__part" aria-hidden="true">{{ $storeSymbol }}</span>@endif
                <input class="input mono num" type="number" id="f-shipping-cost" name="shipping_cost" step="0.01" min="0" x-model.number="shippingCost" autocomplete="off">
            </div>
        </x-ui.field>
        @if ($hasCoupons)
            <div class="field ocoupon">
                <span class="label"><label for="f-coupon">Coupon</label></span>
                <input type="hidden" name="coupon_code" :value="couponCode">
                <input type="hidden" name="coupon_discount" :value="couponDiscount">
                <div class="ocoupon__row" x-show="!couponCode">
                    <input class="input mono" type="text" id="f-coupon" x-model="couponInput" placeholder="Code" autocomplete="off"
                        @keydown.enter.prevent="applyCoupon()">
                    <x-ui.button x-on:click="applyCoupon()" x-bind:disabled="couponLoading || !couponInput.trim()" x-bind:aria-busy="couponLoading ? 'true' : null">Apply</x-ui.button>
                </div>
                <div class="ocoupon__row" x-show="couponCode" x-cloak>
                    <span class="mono ocoupon__code" x-text="couponCode"></span>
                    <x-ui.button variant="ghost" size="row" x-on:click="removeCoupon()">Remove</x-ui.button>
                </div>
                <template x-if="couponError"><p class="field__error" x-text="couponError"></p></template>
            </div>
        @endif
    </div>
    <dl class="figs figs--list ofigs-preview" data-preview>
        <div data-total="sub_total"><dt>Sub-total</dt><dd class="mono" x-text="money(subtotal)"></dd></div>
        <div data-total="shipping"><dt>Shipping</dt><dd class="mono" x-text="money(shippingCost || 0)"></dd></div>
        <div data-total="coupon" x-show="couponDiscount > 0"><dt>Coupon <span x-text="couponCode ? '(' + couponCode + ')' : ''"></span></dt><dd class="mono" x-text="'-' + money(couponDiscount)"></dd></div>
        @foreach ($keptLines as $line)
            <div data-total-kept><dt>{{ $line['label'] }}</dt><dd class="mono">{{ $line['amount'] < 0 ? '-' : '' }}{{ store_money(abs($line['amount'])) }}</dd></div>
        @endforeach
        <div data-total="total"><dt>Total</dt><dd class="mono" x-text="money(orderTotal)"></dd></div>
    </dl>
</section>
