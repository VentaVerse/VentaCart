{{-- One discount row, drawn for each entry of discounts on the Specials & Discounts tab: the
     customer group (or every group), the minimum quantity and the price. One root element, as an
     Alpine loop needs. --}}
<tr data-price-row>
    <td data-label="Customer group">
        <div class="field">
            <select class="select select--row" x-model="discount.customer_group_id" :name="'discounts[' + dIndex + '][customer_group_id]'" aria-label="Customer group">
                <option value="">Every group</option>
                @foreach ($priceGroups as $group)
                    <option value="{{ $group['id'] }}">{{ $group['name'] }}</option>
                @endforeach
            </select>
        </div>
    </td>
    <td data-label="Minimum quantity" class="num pqty">
        <div class="field">
            <input class="input input--row mono num" type="number" min="1" step="1" x-model="discount.quantity"
                :name="'discounts[' + dIndex + '][quantity]'" aria-label="Minimum quantity">
        </div>
    </td>
    <td data-label="Price" class="pcell-price">
        <div class="pprice">
            <div class="field">
                <select class="select select--row" x-model="discount.price_type" :name="'discounts[' + dIndex + '][price_type]'" aria-label="Price type">
                    <option value="percent">% off</option>
                    <option value="fixed">Fixed price</option>
                </select>
            </div>
            <div class="field">
                <div class="affix affix--row">
                    <input class="input input--row mono num" type="number" min="0" step="0.01" x-model="discount.value"
                        :name="'discounts[' + dIndex + '][value]'" aria-label="Amount">
                    <span class="affix__part" aria-hidden="true" x-text="discount.price_type === 'percent' ? '%' : storeSymbol"></span>
                </div>
            </div>
        </div>
        <p class="stock-warn" x-show="notBelowRegular(discount)" x-cloak>Not below the regular price, so buyers will not see it.</p>
    </td>
    <td class="col-menu" data-label="">
        <x-ui.button variant="ghost" size="row" icon="x" class="rm prm" aria-label="Remove this discount" x-on:click="discounts.splice(dIndex, 1); touch()"><span class="prm__text">Remove</span></x-ui.button>
    </td>
</tr>
