{{-- The order's lines. A catalog line shows its photo, name, Variation and SKU, and posts them as
     hidden fields; a custom line takes its own name and SKU. Price is what this order charges and
     stays editable; Current price is what the customer's group pays today, the sale price struck
     against the regular one. Lines are added from the lookup once a customer is picked or a new
     one started, since the customer's group prices them. --}}
<section class="sheet sheet--flush" aria-labelledby="order-form-lines-title" data-panel="lines">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-lines-title">Lines</h2></div>
    <div class="tscroll">
        <table class="table otable">
            <caption class="sr-only">Lines</caption>
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="num">Price</th>
                    <th class="num">Current price</th>
                    <th class="num">Quantity</th>
                    <th class="num">Total</th>
                    <th class="ocell-remove"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody data-lines>
                <template x-for="(item, iIndex) in items" :key="iIndex">
                    <tr :data-line="iIndex">
                        <td>
                            <div class="oitem">
                                <template x-if="item.image">
                                    <img class="thumb" :src="item.image" alt="" loading="lazy" decoding="async" width="36" height="36">
                                </template>
                                <template x-if="!item.image">
                                    <span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span>
                                </template>
                                <span class="oitem__text">
                                    <template x-if="item.is_custom">
                                        <span class="oitem__custom">
                                            <input class="input input--row" type="text" x-model="item.name" :name="'items['+iIndex+'][name]'" placeholder="Product name" aria-label="Product name">
                                            <input class="input input--row mono" type="text" x-model="item.sku" :name="'items['+iIndex+'][sku]'" placeholder="SKU" aria-label="SKU">
                                        </span>
                                    </template>
                                    <template x-if="!item.is_custom">
                                        <span>
                                            <span class="oname" x-text="item.name"></span>
                                            <span class="osub">
                                                <span class="note" x-show="item.variant_label" x-text="item.variant_label"></span>
                                                <span class="note mono" x-show="item.sku" x-text="item.sku"></span>
                                            </span>
                                            <input type="hidden" :name="'items['+iIndex+'][name]'" :value="item.name">
                                            <input type="hidden" :name="'items['+iIndex+'][sku]'" :value="item.sku">
                                        </span>
                                    </template>
                                    <input type="hidden" :name="'items['+iIndex+'][product_id]'" :value="item.product_id || ''">
                                    <input type="hidden" :name="'items['+iIndex+'][product_variant_id]'" :value="item.product_variant_id || ''">
                                    <input type="hidden" :name="'items['+iIndex+'][variant_label]'" :value="item.variant_label || ''">
                                    <input type="hidden" :name="'items['+iIndex+'][is_custom]'" :value="item.is_custom ? '1' : '0'">
                                </span>
                            </div>
                        </td>
                        <td class="num" data-label="Price">
                            <div class="affix affix--row">
                                @if ($storeSymbol !== '')<span class="affix__part" aria-hidden="true">{{ $storeSymbol }}</span>@endif
                                <input class="input input--row mono num w-price" type="number" step="0.01" min="0" x-model="item.price" :name="'items['+iIndex+'][price]'"
                                    :aria-label="(item.name || 'Line') + ' price'" @input.debounce.500ms="refreshMethods()">
                            </div>
                        </td>
                        <td class="num" data-label="Current price">
                            <template x-if="item.group_price_mode === 'sale'">
                                <span class="mono"><s class="note" x-text="money(item.base_price)"></s> <span class="oprice--sale" x-text="money(item.group_price)"></span></span>
                            </template>
                            <template x-if="item.group_price_mode !== 'sale'">
                                <span class="mono" x-text="item.is_custom ? '-' : money(item.group_price || item.base_price)"></span>
                            </template>
                        </td>
                        <td class="num" data-label="Quantity">
                            <input class="input input--row mono num w-qty" type="number" min="1" x-model.number="item.quantity" :name="'items['+iIndex+'][quantity]'"
                                :aria-label="(item.name || 'Line') + ' quantity'" :aria-invalid="overStock(item) ? 'true' : null" @input.debounce.500ms="refreshMethods()">
                            <template x-if="overStock(item)">
                                <p class="field__error" x-text="'Only ' + item.stock + ' in stock'"></p>
                            </template>
                        </td>
                        <td class="num" data-label="Total"><span class="mono" x-text="money(lineTotal(item))"></span></td>
                        <td class="ocell-remove" data-label="">
                            <x-ui.button variant="danger" size="row" x-on:click="removeLine(iIndex)">Remove</x-ui.button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
    <p class="note olines__none" x-show="items.length === 0">No lines yet.</p>

    <div class="lookup" x-show="customerId || isNewCustomer" @click.outside="productDropdownOpen = false">
        <label class="label" for="order-line-search">Add line</label>
        <div class="olookup">
            <input class="input" type="search" id="order-line-search" autocomplete="off" placeholder="Name or SKU" aria-controls="order-line-results"
                x-model="productSearch" @input.debounce.300ms="searchProducts()" @focus="productDropdownOpen = true"
                @keydown.enter.prevent @keydown.escape="productDropdownOpen = false">
            <x-ui.button icon="plus" x-on:click="addCustomItem()">Custom line</x-ui.button>
        </div>
        <ul class="lookup__results" id="order-line-results" role="listbox" aria-label="Products" x-show="productDropdownOpen && productResults.length > 0" x-cloak>
            <template x-for="p in productResults" :key="(p.product_id || '') + '-' + (p.product_variant_id || '')">
                {{-- The photo leads, because a row is often a colorway: four cable lengths read as
                     four near identical lines, and the picture tells them apart. --}}
                <li role="option">
                    <button type="button" class="lookup__item olookup__item" @click="addProduct(p)">
                        <template x-if="p.image"><img class="thumb" :src="p.image" alt="" loading="lazy" decoding="async" width="36" height="36"></template>
                        <template x-if="!p.image"><span class="thumb thumb--none" aria-hidden="true"><x-ui.icon name="image" /></span></template>
                        <span class="oitem__text">
                            <span class="oname" x-text="p.name + (p.variant_label ? ' (' + p.variant_label + ')' : '')"></span>
                            <span class="osub">
                                <span class="note mono" x-show="p.sku" x-text="p.sku"></span>
                                <span class="note mono" x-text="money(p.price)"></span>
                                <span class="note" x-text="'Stock ' + (p.stock ?? 0)"></span>
                                <template x-if="p.stock <= 0"><span class="badge badge--bad">Out of stock</span></template>
                                <template x-if="p.stock > 0 && p.stock <= 5"><span class="badge badge--warn" x-text="p.stock + ' left'"></span></template>
                            </span>
                        </span>
                    </button>
                </li>
            </template>
        </ul>
    </div>
    <p class="note olines__wait" x-show="!customerId && !isNewCustomer">Pick a customer or start a new one first: the customer's group sets the prices.</p>
</section>
