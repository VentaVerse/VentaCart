{{-- The order's lines. A catalog line shows its name, Variation and SKU, and posts them as hidden
     fields; a custom line takes its own name and SKU. Price is what this order charges and stays
     editable; Current price is what the customer's group pays today, the sale price struck
     against the regular one. Lines are added from the lookup once a customer is picked or a new
     one started, since the customer's group prices them. --}}
<section class="sheet sheet--flush" aria-labelledby="order-form-lines-title" data-panel="lines">
    <div class="sheet__head">
        <h2 class="sheet__title" id="order-form-lines-title">Products</h2>
        <span class="note sheet__tools" id="order-line-count" x-text="countText"></span>
    </div>
    <p class="note oform__none" x-show="items.length === 0">No products on this order yet. Search the catalog below to add one.</p>
    <div class="tscroll">
        <table class="table otable">
            <caption class="sr-only">Products</caption>
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="num">Quantity</th>
                    <th class="num">Price</th>
                    <th class="num">Current price</th>
                    <th class="num">Total</th>
                    <th class="ocell-remove"><span class="sr-only">Remove</span></th>
                </tr>
            </thead>
            <tbody data-lines>
                <template x-for="(item, iIndex) in items" :key="iIndex">
                    <tr :data-line="iIndex">
                        <td>
                            <template x-if="item.is_custom">
                                <span class="ocustom">
                                    <input class="input input--row" type="text" x-model="item.name" :name="'items['+iIndex+'][name]'" placeholder="Product name" aria-label="Product name">
                                    <input class="input input--row mono" type="text" x-model="item.sku" :name="'items['+iIndex+'][sku]'" placeholder="SKU" aria-label="SKU">
                                </span>
                            </template>
                            <template x-if="!item.is_custom">
                                <span>
                                    <span class="oname" x-text="item.name"></span>
                                    <span class="osub">
                                        <span class="note" x-show="item.variant_label" x-text="item.variant_label"></span>
                                        <span class="note mono" x-text="item.sku || 'No SKU'"></span>
                                    </span>
                                    <input type="hidden" :name="'items['+iIndex+'][name]'" :value="item.name">
                                    <input type="hidden" :name="'items['+iIndex+'][sku]'" :value="item.sku">
                                </span>
                            </template>
                            <input type="hidden" :name="'items['+iIndex+'][product_id]'" :value="item.product_id || ''">
                            <input type="hidden" :name="'items['+iIndex+'][product_variant_id]'" :value="item.product_variant_id || ''">
                            <input type="hidden" :name="'items['+iIndex+'][variant_label]'" :value="item.variant_label || ''">
                            <input type="hidden" :name="'items['+iIndex+'][is_custom]'" :value="item.is_custom ? '1' : '0'">
                        </td>
                        <td class="num" data-label="Quantity">
                            <input class="input input--row mono num w-qty" type="number" min="1" x-model.number="item.quantity" :name="'items['+iIndex+'][quantity]'"
                                :aria-label="'Quantity of ' + (item.name || 'this line')" :aria-invalid="overStock(item) ? 'true' : null" @input.debounce.500ms="refreshMethods()">
                            <template x-if="overStock(item)">
                                <p class="field__error" x-text="'Only ' + item.stock + ' in stock'"></p>
                            </template>
                        </td>
                        <td class="num" data-label="Price">
                            <div class="affix affix--row">
                                @if ($storeSymbol !== '')<span class="affix__part" aria-hidden="true">{{ $storeSymbol }}</span>@endif
                                <input class="input input--row mono num w-price" type="number" step="0.01" min="0" x-model="item.price" :name="'items['+iIndex+'][price]'"
                                    :aria-label="'Price of ' + (item.name || 'this line')" @input.debounce.500ms="refreshMethods()">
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
                        <td class="num" data-label="Total"><span class="mono" x-text="money(lineTotal(item))"></span></td>
                        <td class="ocell-remove" data-label="">
                            <button type="button" class="btn btn--ghost btn--row btn--icon" :aria-label="'Remove ' + (item.name || 'this line')" @click="removeLine(iIndex)"><x-ui.icon name="x" /></button>
                        </td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>

    <div class="lookup" x-show="customerId || isNewCustomer" @click.outside="productDropdownOpen = false">
        <label class="label" for="order-line-search">Add a product</label>
        <div class="olookup">
            <input class="input" type="search" id="order-line-search" autocomplete="off" placeholder="Name or SKU, two letters or more"
                role="combobox" aria-autocomplete="list" aria-controls="order-line-results" :aria-expanded="productDropdownOpen && productSearched ? 'true' : 'false'"
                x-model="productSearch" @input.debounce.300ms="searchProducts()" @focus="productDropdownOpen = true"
                @keydown.enter.prevent @keydown.escape="productDropdownOpen = false">
            <x-ui.button icon="plus" x-on:click="addCustomItem()">Custom line</x-ui.button>
        </div>
        <ul class="lookup__results" id="order-line-results" role="listbox" aria-label="Products" x-show="productDropdownOpen && productSearched" x-cloak>
            <template x-for="(p, pIndex) in productResults" :key="(p.product_id || '') + '-' + (p.product_variant_id || '')">
                <li role="presentation">
                    <button type="button" class="lookup__item" role="option" @click="addProduct(p)">
                        <span class="oname" x-text="p.name"></span>
                        <span class="osub">
                            <span class="note" x-show="p.variant_label" x-text="p.variant_label"></span>
                            <span class="note mono" x-text="p.sku || 'No SKU'"></span>
                            <span class="note mono" x-text="money(p.price)"></span>
                            <span class="note mono" x-text="(p.stock ?? 0) + ' in stock'"></span>
                        </span>
                    </button>
                </li>
            </template>
            <template x-if="productResults.length === 0">
                <li class="lookup__none" role="presentation">Nothing matches that.</li>
            </template>
        </ul>
        <p class="note oform__msg" role="status" aria-live="polite" x-text="lookupMessage"></p>
    </div>
    <p class="note olines__wait" x-show="!customerId && !isNewCustomer">Pick a customer or start a new one first: the customer's group sets the prices.</p>
</section>
